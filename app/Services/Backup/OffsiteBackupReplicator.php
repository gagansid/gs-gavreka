<?php

namespace App\Services\Backup;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use ZipArchive;

/**
 * Zero-dependency encrypted off-site backup replicator for S3-compatible object storage
 * (Cloudflare R2, AWS S3, Wasabi, MinIO, DigitalOcean Spaces, Backblaze B2).
 *
 * Security controls:
 * - Only replicates local backup directories that already passed `verification.json` restore drills.
 * - Excludes `recovery.json` and `.env` by default so decryption keys never sit in the remote bucket.
 * - Encrypts the ZIP archive client-side using chunked AEAD `AES-256-GCM` + HKDF-SHA256 (truncation-proof AAD).
 * - Signs requests with AWS Signature Version 4 (`AWS4-HMAC-SHA256`) and blocks SSRF/non-HTTPS endpoints.
 */
class OffsiteBackupReplicator
{
    private const MAGIC_HEADER = 'GVRBK1';

    private const DEFAULT_CHUNK_BYTES = 4194304; // 4 MB

    public function isEnabled(): bool
    {
        return (bool) config('gavreka.backup.offsite.enabled', false);
    }

    /**
     * Packages, encrypts, uploads a verified local backup directory to S3/R2, and rotates old remote archives.
     *
     * @return array{
     *   object_key: string,
     *   encrypted_bytes: int,
     *   sha256: string,
     *   remote_pruned: int,
     *   synced_at: string
     * }
     */
    public function syncVerifiedBackup(string $backupDir): array
    {
        $realDir = realpath($backupDir);
        $backupsRoot = realpath(storage_path('backups'));

        if (! $realDir || ! $backupsRoot || ! str_starts_with($realDir, $backupsRoot.DIRECTORY_SEPARATOR) || is_link($backupDir)) {
            throw new RuntimeException('Backup directory must reside inside storage/backups.');
        }

        if (! is_file($realDir.'/manifest.json') || ! is_file($realDir.'/verification.json')) {
            throw new RuntimeException('Refusing to replicate an unverified backup directory.');
        }

        $cfg = $this->validatedConfig();
        $backupName = basename($realDir);
        $tempZip = tempnam(sys_get_temp_dir(), 'core-bkzip-');
        $tempEnc = tempnam(sys_get_temp_dir(), 'core-bkenc-');

        if ($tempZip === false || $tempEnc === false) {
            throw new RuntimeException('Unable to allocate temporary files for off-site backup packaging.');
        }

        try {
            chmod($tempZip, 0600);
            chmod($tempEnc, 0600);

            $this->buildZipArchive($realDir, $tempZip, (bool) $cfg['include_recovery_key']);
            $this->encryptFile($tempZip, $tempEnc, $cfg['encryption_key']);
            @unlink($tempZip);

            $sha256 = (string) hash_file('sha256', $tempEnc);
            $bytes = (int) filesize($tempEnc);
            $objectKey = ($cfg['prefix'] !== '' ? $cfg['prefix'].'/' : '').$backupName.'.zip.enc';

            $this->putObject($cfg, $objectKey, $tempEnc, $sha256, $bytes);
            $pruned = $this->rotateRemoteObjects($cfg, $objectKey);

            $summary = [
                'object_key' => $objectKey,
                'encrypted_bytes' => $bytes,
                'sha256' => $sha256,
                'remote_pruned' => $pruned,
                'synced_at' => now('UTC')->toIso8601String(),
            ];

            file_put_contents($realDir.'/offsite-sync.json', json_encode($summary, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX);
            chmod($realDir.'/offsite-sync.json', 0600);

            $opsDir = storage_path('app/operations');
            if (! is_dir($opsDir)) {
                mkdir($opsDir, 0700, true);
            }
            file_put_contents($opsDir.'/offsite-backup.json', json_encode($summary, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX);
            chmod($opsDir.'/offsite-backup.json', 0600);

            return $summary;
        } finally {
            @unlink($tempZip);
            @unlink($tempEnc);
        }
    }

    /**
     * Downloads (or reads a local) `.zip.enc` archive, decrypts it, and unpacks it into a private directory with
     * every file checked against the manifest. Never touches the live database, media, or `.env`.
     *
     * @return array{directory: string, files_checked: int, skipped: list<string>}
     */
    public function restoreArchive(string $source): array
    {
        $isLocal = is_file($source);
        $name = basename($source, '.zip.enc');
        if (! str_ends_with($source, '.zip.enc') || preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $name) !== 1) {
            throw new RuntimeException('Off-site archive must be a .zip.enc object key or local file.');
        }

        $cfg = $isLocal ? null : $this->validatedConfig();
        $passphrase = config('gavreka.backup.offsite.encryption_key');
        $root = storage_path('app/private/offsite-restores');
        if (is_link($root)) {
            throw new RuntimeException('Off-site restore root must not be a symlink.');
        }
        if (! is_dir($root)) {
            mkdir($root, 0700, true);
        }
        $target = $root.'/'.$name.'-'.bin2hex(random_bytes(4));
        mkdir($target, 0700);

        $work = $target.'/.work';
        mkdir($work, 0700);
        $succeeded = false;

        try {
            $encrypted = $source;
            if ($cfg !== null) {
                $encrypted = $work.'/archive.zip.enc';
                $this->getObject($cfg, $source, $encrypted);
            }
            $this->decryptFile($encrypted, $work.'/archive.zip', is_string($passphrase) ? $passphrase : null);
            [$checked, $skipped] = $this->extractVerified($work.'/archive.zip', $target);
            $succeeded = true;

            return ['directory' => $target, 'files_checked' => $checked, 'skipped' => $skipped];
        } finally {
            File::deleteDirectory($succeeded ? $work : $target);
        }
    }

    /**
     * Encrypts any local file into a truncation-proof chunked AES-256-GCM bundle.
     */
    public function encryptFile(
        string $plainPath,
        string $encryptedPath,
        ?string $secretPassphrase = null,
        int $chunkSize = self::DEFAULT_CHUNK_BYTES,
    ): void {
        $masterKey = $this->resolveMasterKey($secretPassphrase);
        $safeChunkSize = max(4096, min(16777216, $chunkSize));
        $salt = random_bytes(16);
        $derivedKey = hash_hkdf('sha256', $masterKey, 32, 'core-offsite-backup-aes256gcm-v1', $salt);

        $in = fopen($plainPath, 'rb');
        $out = fopen($encryptedPath, 'wb');
        if ($in === false || $out === false) {
            throw new RuntimeException('Unable to open file streams for off-site backup encryption.');
        }

        try {
            fwrite($out, self::MAGIC_HEADER.pack('N', $safeChunkSize).$salt);

            $index = 0;
            $nextChunk = fread($in, $safeChunkSize);
            if ($nextChunk === false) {
                throw new RuntimeException('Failed reading backup archive during encryption.');
            }

            while (true) {
                $current = $nextChunk;
                $peek = fread($in, $safeChunkSize);
                if ($peek === false) {
                    throw new RuntimeException('Failed reading backup archive stream.');
                }

                $isFinal = ($peek === '');
                $nonce = substr($salt, 0, 8).pack('N', $index);
                $aad = 'chunk:'.$index.':final:'.($isFinal ? '1' : '0');
                $tag = '';
                $cipher = openssl_encrypt(
                    $current,
                    'aes-256-gcm',
                    $derivedKey,
                    OPENSSL_RAW_DATA,
                    $nonce,
                    $tag,
                    $aad,
                    16,
                );

                if ($cipher === false || strlen($tag) !== 16) {
                    throw new RuntimeException('AES-256-GCM encryption failed.');
                }

                fwrite($out, pack('N', strlen($cipher)).$tag.$cipher);
                $index++;

                if ($isFinal) {
                    break;
                }
                $nextChunk = $peek;
            }
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    /**
     * Decrypts and authenticates a chunked AES-256-GCM `.zip.enc` archive back into a local `.zip` file.
     */
    public function decryptFile(
        string $encryptedPath,
        string $targetZipPath,
        ?string $secretPassphrase = null,
    ): void {
        $masterKey = $this->resolveMasterKey($secretPassphrase);

        $in = fopen($encryptedPath, 'rb');
        $out = fopen($targetZipPath, 'wb');
        if ($in === false || $out === false) {
            throw new RuntimeException('Unable to open file streams for off-site backup decryption.');
        }

        $succeeded = false;
        try {
            $header = fread($in, 26); // 6 magic + 4 chunkSize + 16 salt
            if (! is_string($header) || strlen($header) !== 26 || substr($header, 0, 6) !== self::MAGIC_HEADER) {
                throw new RuntimeException('Invalid encrypted backup header.');
            }

            $salt = substr($header, 10, 16);
            $derivedKey = hash_hkdf('sha256', $masterKey, 32, 'core-offsite-backup-aes256gcm-v1', $salt);

            $index = 0;
            $sawFinal = false;

            while (! feof($in)) {
                $lenBytes = fread($in, 4);
                if ($lenBytes === '' || $lenBytes === false) {
                    break;
                }
                if (strlen($lenBytes) !== 4) {
                    throw new RuntimeException('Corrupted encrypted chunk length header.');
                }

                $unpacked = unpack('Nlen', $lenBytes);
                $cipherLen = (int) ($unpacked['len'] ?? -1);
                if ($cipherLen < 0 || $cipherLen > 33554432) {
                    throw new RuntimeException('Encrypted chunk length out of bounds.');
                }

                $tag = fread($in, 16);
                if (! is_string($tag) || strlen($tag) !== 16) {
                    throw new RuntimeException('Corrupted authentication tag in encrypted backup.');
                }

                $cipher = $cipherLen > 0 ? fread($in, $cipherLen) : '';
                if (! is_string($cipher) || strlen($cipher) !== $cipherLen) {
                    throw new RuntimeException('Truncated ciphertext in encrypted backup.');
                }

                // Peek 1 byte to check if more chunks follow.
                $probe = fread($in, 1);
                $isAtStreamEnd = ($probe === '' || $probe === false);
                if (! $isAtStreamEnd) {
                    fseek($in, -1, SEEK_CUR);
                }

                $nonce = substr($salt, 0, 8).pack('N', $index);
                $aad = 'chunk:'.$index.':final:'.($isAtStreamEnd ? '1' : '0');
                $plain = openssl_decrypt(
                    $cipher,
                    'aes-256-gcm',
                    $derivedKey,
                    OPENSSL_RAW_DATA,
                    $nonce,
                    $tag,
                    $aad,
                );

                if ($plain === false) {
                    throw new RuntimeException('Backup decryption authentication failed (wrong key or tampered/truncated file).');
                }

                if ($plain !== '') {
                    fwrite($out, $plain);
                }

                if ($isAtStreamEnd) {
                    $sawFinal = true;
                }
                $index++;
            }

            if (! $sawFinal) {
                throw new RuntimeException('Encrypted backup stream ended without authenticated final chunk.');
            }

            $succeeded = true;
        } finally {
            fclose($in);
            fclose($out);
            if (! $succeeded) {
                @unlink($targetZipPath);
            }
        }
    }

    public static function isValidS3Endpoint(string $endpoint): bool
    {
        $trimmed = trim($endpoint);
        if ($trimmed === '') {
            return false;
        }

        $parts = parse_url($trimmed);
        if (! is_array($parts) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return false;
        }

        if (strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return false;
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($host === '' || in_array($host, ['localhost', 'metadata.google.internal', 'metadata'], true)) {
            return false;
        }

        if (! app()->environment('testing')) {
            if (filter_var($host, FILTER_VALIDATE_IP)) {
                if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                    return false;
                }
            }
        }

        return true;
    }

    private function buildZipArchive(string $backupDir, string $zipPath, bool $includeRecoveryKey): void
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create ZIP archive for off-site backup.');
        }

        $excludedBasenames = $includeRecoveryKey ? ['.env'] : ['recovery.json', '.env'];

        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($backupDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST,
            );

            foreach ($iterator as $item) {
                if ($item->isLink()) {
                    throw new RuntimeException('Symlinks are not permitted inside backup directories.');
                }
                if (! $item->isFile()) {
                    continue;
                }

                $relative = substr($item->getPathname(), strlen(rtrim($backupDir, DIRECTORY_SEPARATOR)) + 1);
                $relativeNormalized = str_replace('\\', '/', $relative);
                if (in_array($relativeNormalized, $excludedBasenames, true)) {
                    continue;
                }

                if (! $zip->addFile($item->getPathname(), $relativeNormalized)) {
                    throw new RuntimeException("Failed adding [{$relativeNormalized}] to off-site backup archive.");
                }
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Unpacks only files listed in the manifest and rejects missing, altered, or path-escaping entries.
     *
     * @return array{0: int, 1: list<string>}
     */
    private function extractVerified(string $zipPath, string $target): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Decrypted off-site archive is not a valid ZIP.');
        }

        try {
            $manifestJson = $zip->getFromName('manifest.json');
            $manifest = is_string($manifestJson) ? json_decode($manifestJson, true) : null;
            if (! is_array($manifest) || ! is_array($manifest['files'] ?? null) || $manifest['files'] === []) {
                throw new RuntimeException('Off-site archive has no valid manifest.');
            }

            $checked = 0;
            $skipped = [];
            foreach ($manifest['files'] as $path => $hash) {
                $path = (string) $path;
                if ($path === '' || str_starts_with($path, '/') || str_contains($path, '\\') || in_array('..', explode('/', $path), true)) {
                    throw new RuntimeException('Off-site archive contains an unsafe path.');
                }
                // Keys stay out of the bucket by design, so their absence is expected.
                if (in_array($path, ['recovery.json', '.env'], true) && $zip->locateName($path) === false) {
                    $skipped[] = $path;

                    continue;
                }

                $in = $zip->getStream($path);
                if ($in === false) {
                    throw new RuntimeException("Off-site archive is missing [{$path}].");
                }
                $destination = $target.'/'.$path;
                if (! is_dir(dirname($destination))) {
                    mkdir(dirname($destination), 0700, true);
                }
                $out = fopen($destination, 'xb');
                if ($out === false) {
                    fclose($in);
                    throw new RuntimeException("Unable to write [{$path}].");
                }
                stream_copy_to_stream($in, $out);
                fclose($in);
                fclose($out);
                chmod($destination, 0600);
                if (! hash_equals((string) $hash, (string) hash_file('sha256', $destination))) {
                    throw new RuntimeException("Off-site archive integrity check failed for [{$path}].");
                }
                $checked++;
            }

            file_put_contents($target.'/manifest.json', $manifestJson);
            chmod($target.'/manifest.json', 0600);

            return [$checked, $skipped];
        } finally {
            $zip->close();
        }
    }

    /**
     * @param  array<string, mixed>  $cfg
     */
    private function getObject(array $cfg, string $objectKey, string $targetPath): void
    {
        [$url, $hostHeader, $canonicalUri] = $this->buildObjectEndpoint($cfg, $objectKey);
        $headers = $this->signS3Request(
            method: 'GET',
            canonicalUri: $canonicalUri,
            canonicalQuery: '',
            hostHeader: $hostHeader,
            payloadSha256: hash('sha256', ''),
            accessKeyId: (string) $cfg['access_key_id'],
            secretAccessKey: (string) $cfg['secret_access_key'],
            region: (string) $cfg['region'],
        );

        $response = Http::withoutRedirecting()->timeout(600)->withHeaders($headers)->sink($targetPath)->get($url);
        if (! $response->successful()) {
            throw new RuntimeException('Off-site S3/R2 GET failed with HTTP '.$response->status().'.');
        }
    }

    /**
     * @param  array<string, mixed>  $cfg
     */
    private function putObject(array $cfg, string $objectKey, string $filePath, string $payloadSha256, int $bytes): void
    {
        [$url, $hostHeader, $canonicalUri] = $this->buildObjectEndpoint($cfg, $objectKey);

        $headers = $this->signS3Request(
            method: 'PUT',
            canonicalUri: $canonicalUri,
            canonicalQuery: '',
            hostHeader: $hostHeader,
            payloadSha256: $payloadSha256,
            accessKeyId: (string) $cfg['access_key_id'],
            secretAccessKey: (string) $cfg['secret_access_key'],
            region: (string) $cfg['region'],
            extraHeaders: [
                'content-length' => (string) $bytes,
                'content-type' => 'application/octet-stream',
            ],
        );

        $bodyContent = (string) file_get_contents($filePath);

        $response = Http::withoutRedirecting()
            ->timeout(120)
            ->withHeaders($headers)
            ->withBody($bodyContent, 'application/octet-stream')
            ->put($url);

        if (! $response->successful()) {
            throw new RuntimeException('Off-site S3/R2 PUT failed with HTTP '.$response->status().'.');
        }
    }

    /**
     * @param  array<string, mixed>  $cfg
     */
    private function rotateRemoteObjects(array $cfg, string $preserveKey): int
    {
        $keepCount = max(1, (int) $cfg['keep_count']);
        $prefix = $cfg['prefix'] !== '' ? $cfg['prefix'].'/' : '';

        [$bucketUrl, $hostHeader, $canonicalUri] = $this->buildBucketEndpoint($cfg);
        $queryParams = [
            'list-type' => '2',
            'prefix' => $prefix,
        ];
        ksort($queryParams);
        $canonicalQuery = http_build_query($queryParams, '', '&', PHP_QUERY_RFC3986);

        $emptySha = hash('sha256', '');
        $headers = $this->signS3Request(
            method: 'GET',
            canonicalUri: $canonicalUri,
            canonicalQuery: $canonicalQuery,
            hostHeader: $hostHeader,
            payloadSha256: $emptySha,
            accessKeyId: (string) $cfg['access_key_id'],
            secretAccessKey: (string) $cfg['secret_access_key'],
            region: (string) $cfg['region'],
        );

        $response = Http::withoutRedirecting()
            ->timeout(30)
            ->withHeaders($headers)
            ->get($bucketUrl.'?'.$canonicalQuery);

        if (! $response->successful()) {
            return 0;
        }

        $xmlBody = trim($response->body());
        if ($xmlBody === '') {
            return 0;
        }

        $prevUseErrors = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($xmlBody, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);
        }

        if ($xml === false) {
            return 0;
        }

        $keys = [];
        foreach ($xml->Contents ?? [] as $contentNode) {
            $key = trim((string) ($contentNode->Key ?? ''));
            if ($key !== '' && str_ends_with($key, '.zip.enc')) {
                $keys[] = $key;
            }
        }

        if (count($keys) <= $keepCount) {
            return 0;
        }

        // Keys follow UTC YYYYMMDD-His-<rand>.zip.enc so reverse lexicographical sort keeps newest first.
        rsort($keys, SORT_STRING);
        $toDelete = array_slice($keys, $keepCount);
        $deleted = 0;

        foreach ($toDelete as $oldKey) {
            if ($oldKey === $preserveKey) {
                continue;
            }
            if ($this->deleteObject($cfg, $oldKey)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * @param  array<string, mixed>  $cfg
     */
    private function deleteObject(array $cfg, string $objectKey): bool
    {
        [$url, $hostHeader, $canonicalUri] = $this->buildObjectEndpoint($cfg, $objectKey);
        $emptySha = hash('sha256', '');

        $headers = $this->signS3Request(
            method: 'DELETE',
            canonicalUri: $canonicalUri,
            canonicalQuery: '',
            hostHeader: $hostHeader,
            payloadSha256: $emptySha,
            accessKeyId: (string) $cfg['access_key_id'],
            secretAccessKey: (string) $cfg['secret_access_key'],
            region: (string) $cfg['region'],
        );

        $response = Http::withoutRedirecting()
            ->timeout(30)
            ->withHeaders($headers)
            ->delete($url);

        return $response->successful() || $response->status() === 204;
    }

    /**
     * Computes AWS Signature Version 4 headers (`AWS4-HMAC-SHA256`).
     *
     * @param  array<string, string>  $extraHeaders
     * @return array<string, string>
     */
    public function signS3Request(
        string $method,
        string $canonicalUri,
        string $canonicalQuery,
        string $hostHeader,
        string $payloadSha256,
        string $accessKeyId,
        string $secretAccessKey,
        string $region,
        array $extraHeaders = [],
        ?\DateTimeInterface $now = null,
    ): array {
        $moment = $now ? CarbonImmutable::instance($now)->utc() : now('UTC')->toImmutable();
        $amzDate = $moment->format('Ymd\THis\Z');
        $dateStamp = $moment->format('Ymd');

        $headersToSign = [
            'host' => $hostHeader,
            'x-amz-content-sha256' => $payloadSha256,
            'x-amz-date' => $amzDate,
        ];
        foreach ($extraHeaders as $k => $v) {
            $headersToSign[strtolower($k)] = trim($v);
        }
        ksort($headersToSign);

        $canonicalHeaders = '';
        foreach ($headersToSign as $k => $v) {
            $canonicalHeaders .= $k.':'.$v."\n";
        }
        $signedHeadersList = implode(';', array_keys($headersToSign));

        $canonicalRequest = implode("\n", [
            strtoupper($method),
            $canonicalUri,
            $canonicalQuery,
            $canonicalHeaders,
            $signedHeadersList,
            $payloadSha256,
        ]);

        $credentialScope = "{$dateStamp}/{$region}/s3/aws4_request";
        $stringToSign = implode("\n", [
            'AWS4-HMAC-SHA256',
            $amzDate,
            $credentialScope,
            hash('sha256', $canonicalRequest),
        ]);

        $kDate = hash_hmac('sha256', $dateStamp, 'AWS4'.$secretAccessKey, true);
        $kRegion = hash_hmac('sha256', $region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);

        $outbound = [
            'Authorization' => "AWS4-HMAC-SHA256 Credential={$accessKeyId}/{$credentialScope}, SignedHeaders={$signedHeadersList}, Signature={$signature}",
            'x-amz-content-sha256' => $payloadSha256,
            'x-amz-date' => $amzDate,
        ];
        foreach ($extraHeaders as $k => $v) {
            $outbound[$k] = $v;
        }

        return $outbound;
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @return array{0: string, 1: string, 2: string}
     */
    private function buildObjectEndpoint(array $cfg, string $objectKey): array
    {
        [$bucketUrl, $hostHeader, $bucketUri] = $this->buildBucketEndpoint($cfg);
        $encodedSegments = array_map(
            static fn (string $seg): string => rawurlencode($seg),
            array_values(array_filter(explode('/', $objectKey), static fn (string $s): bool => $s !== '')),
        );
        $encodedKey = implode('/', $encodedSegments);

        $url = rtrim($bucketUrl, '/').'/'.$encodedKey;
        $canonicalUri = rtrim($bucketUri, '/').'/'.$encodedKey;

        return [$url, $hostHeader, $canonicalUri];
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @return array{0: string, 1: string, 2: string}
     */
    private function buildBucketEndpoint(array $cfg): array
    {
        $endpoint = rtrim((string) $cfg['endpoint'], '/');
        $bucket = rawurlencode((string) $cfg['bucket']);
        $parts = parse_url($endpoint);
        $scheme = (string) ($parts['scheme'] ?? 'https');
        $host = (string) ($parts['host'] ?? '');
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $basePath = rtrim((string) ($parts['path'] ?? ''), '/');

        if ((bool) $cfg['path_style']) {
            $hostHeader = $host.$port;
            $canonicalUri = ($basePath !== '' ? $basePath : '').'/'.$bucket;
            $url = "{$scheme}://{$hostHeader}{$canonicalUri}";

            return [$url, $hostHeader, $canonicalUri];
        }

        $hostHeader = ((string) $cfg['bucket']).'.'.$host.$port;
        $canonicalUri = $basePath !== '' ? $basePath : '/';
        $url = "{$scheme}://{$hostHeader}".($canonicalUri === '/' ? '' : $canonicalUri);

        return [$url, $hostHeader, $canonicalUri];
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedConfig(): array
    {
        $raw = (array) config('gavreka.backup.offsite', []);
        $endpoint = trim((string) ($raw['endpoint'] ?? ''));
        $bucket = trim((string) ($raw['bucket'] ?? ''));
        $accessKey = trim((string) ($raw['access_key_id'] ?? ''));
        $secretKey = trim((string) ($raw['secret_access_key'] ?? ''));
        $region = trim((string) ($raw['region'] ?? 'auto')) ?: 'auto';
        $prefix = trim((string) ($raw['prefix'] ?? 'backups'), '/ ');

        if (! self::isValidS3Endpoint($endpoint)) {
            throw new RuntimeException('Off-site backup endpoint must be a valid public HTTPS URL.');
        }

        if ($bucket === '' || preg_match('/^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]$/i', $bucket) !== 1) {
            throw new RuntimeException('Off-site backup bucket name is missing or invalid.');
        }

        if ($accessKey === '' || $secretKey === '') {
            throw new RuntimeException('Off-site backup S3/R2 access key credentials are incomplete.');
        }

        return [
            'endpoint' => $endpoint,
            'bucket' => $bucket,
            'region' => $region,
            'prefix' => $prefix,
            'access_key_id' => $accessKey,
            'secret_access_key' => $secretKey,
            'path_style' => (bool) ($raw['path_style'] ?? true),
            'keep_count' => max(1, (int) ($raw['keep_count'] ?? 14)),
            'include_recovery_key' => (bool) ($raw['include_recovery_key'] ?? false),
            'encryption_key' => is_string($raw['encryption_key'] ?? null) ? $raw['encryption_key'] : null,
        ];
    }

    private function resolveMasterKey(?string $secretPassphrase): string
    {
        $raw = $secretPassphrase !== null && trim($secretPassphrase) !== ''
            ? trim($secretPassphrase)
            : (string) config('app.key', '');

        if ($raw === '') {
            throw new RuntimeException('Encryption key is required for off-site backup packaging.');
        }

        if (str_starts_with($raw, 'base64:')) {
            $decoded = base64_decode(substr($raw, 7), true);
            if (is_string($decoded) && strlen($decoded) >= 16) {
                return $decoded;
            }
        }

        return hash('sha256', $raw, true);
    }
}
