<?php

namespace App\Services;

use App\Support\ModelRegistry;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use SQLite3;
use Symfony\Component\Process\Process;

class LocalBackup
{
    public const ENCRYPTED_COLUMNS = [
        'settings' => ['value'],
        'users' => ['app_authentication_secret', 'app_authentication_recovery_codes', 'account_recovery_codes'],
        'website_visits' => ['ip_address'],
        'editor_drafts' => ['payload'],
        'content_revisions' => ['snapshot'],
        'payment_gateways' => ['sandbox_server_key', 'sandbox_webhook_secret', 'production_server_key', 'production_webhook_secret', 'sandbox_extra_config', 'production_extra_config'],
        'system_error_logs' => ['ip_address'],
        'system_error_occurrences' => ['ip_address'],
        'queue_job_runs' => ['retry_spec'],
        'mail_sender_accounts' => ['smtp_password'],
    ];

    /** High-volume log tables sampled during restore drills to prevent PHP OOM on large databases. */
    private const SAMPLED_TABLES = ['website_visits', 'system_error_occurrences'];

    /**
     * @param  (callable(int, string): void)|null  $onProgress
     */
    public function create(?callable $onProgress = null): string
    {
        $notify = static function (int $percent, string $step) use ($onProgress): void {
            if ($onProgress !== null) {
                $onProgress($percent, $step);
            }
        };

        $driver = DB::connection()->getDriverName();
        if (! in_array($driver, ['sqlite', 'mysql', 'mariadb'], true)) {
            throw new RuntimeException("Unsupported database driver [{$driver}] for local backup. Supported: sqlite, mysql, mariadb.");
        }
        if ($driver === 'sqlite' && ! class_exists(SQLite3::class)) {
            throw new RuntimeException('SQLite with the sqlite3 extension is required.');
        }

        $root = storage_path('backups');
        if (is_link($root)) {
            throw new RuntimeException('Backup root must not be a symlink.');
        }
        if (! is_dir($root)) {
            mkdir($root, 0700, true);
        }
        chmod($root, 0700);
        $dir = $root.'/'.now()->utc()->format('Ymd-His').'-'.Str::lower(Str::random(8));
        mkdir($dir, 0700);

        $notify(15, __('queues.backup_steps.snapshot'));
        $databaseFile = $driver === 'sqlite' ? 'database.sqlite' : 'database.sql.gz';
        if ($driver === 'sqlite') {
            // A consistent SQLite snapshot includes committed WAL content.
            DB::connection()->getPdo()->exec('VACUUM INTO '.DB::connection()->getPdo()->quote($dir.'/'.$databaseFile));
            chmod($dir.'/'.$databaseFile, 0600);
        } else {
            $this->createMysqlDump($dir.'/'.$databaseFile);
        }

        $media = config('filesystems.disks.public.root');
        if (config('filesystems.disks.public.driver') !== 'local' || ! is_dir($media)) {
            throw new RuntimeException('A local public media disk is required.');
        }
        $notify(40, __('queues.backup_steps.media'));
        mkdir($dir.'/media', 0700);
        $files = [];
        $this->copyTree($media, $dir.'/media', 'media', $files, 'Media');

        $notify(60, __('queues.backup_steps.client_private'));
        $clientPrivate = config('filesystems.disks.client_private.root');
        if (config('filesystems.disks.client_private.driver') === 'local' && is_string($clientPrivate) && $clientPrivate !== '') {
            if (is_link($clientPrivate)) {
                throw new RuntimeException('Client private storage must not be a symlink.');
            }
            if (is_dir($clientPrivate)) {
                mkdir($dir.'/client-private', 0700);
                $this->copyTree($clientPrivate, $dir.'/client-private', 'client-private', $files, 'Client private');
            }
        }

        // Keep the effective key, not just .env: encrypted settings and MFA depend on it.
        $notify(75, __('queues.backup_steps.manifest'));
        $key = config('app.key');
        $cipher = config('app.cipher');
        $encrypter = new Encrypter($this->decodeKey($key), $cipher);
        $this->write($dir.'/recovery.json', json_encode(['key' => $key, 'cipher' => $cipher, 'previous_keys' => config('app.previous_keys', [])], JSON_THROW_ON_ERROR));
        if (! app()->environment('testing') && is_file(base_path('.env'))) {
            copy(base_path('.env'), $dir.'/.env');
            chmod($dir.'/.env', 0600);
            $files['.env'] = hash_file('sha256', $dir.'/.env');
        }
        foreach ([$databaseFile, 'recovery.json'] as $name) {
            $files[$name] = hash_file('sha256', $dir.'/'.$name);
        }
        $this->write($dir.'/manifest.json', json_encode([
            'version' => 1,
            'driver' => $driver,
            'database_file' => $databaseFile,
            'created_at' => now()->toIso8601String(),
            'files' => $files,
            'canary' => $encrypter->encryptString('gavreka-backup-v1'),
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

        $notify(90, __('queues.backup_steps.verify'));
        $this->verify($dir);
        $this->rotateBackups($root, null, $dir);
        $notify(100, __('queues.backup_steps.done'));

        return $dir;
    }

    public function verify(string $dir, ?string $replicaRoot = null): array
    {
        $root = realpath($replicaRoot ?? storage_path('backups'));
        $dir = realpath($dir);
        if (! $root || ! $dir || ! str_starts_with($dir, $root.DIRECTORY_SEPARATOR) || is_link($dir)) {
            throw new RuntimeException('Select a backup inside storage/backups.');
        }
        if (is_file($dir.'/verification.json')) {
            unlink($dir.'/verification.json');
        }
        $manifest = json_decode(file_get_contents($dir.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        $databaseFile = (string) ($manifest['database_file'] ?? 'database.sqlite');
        $driver = (string) ($manifest['driver'] ?? ($databaseFile === 'database.sqlite' ? 'sqlite' : 'mysql'));

        if (($manifest['version'] ?? null) !== 1 || ! isset($manifest['files'][$databaseFile], $manifest['files']['recovery.json'])) {
            throw new RuntimeException('Incomplete manifest.');
        }
        foreach ($manifest['files'] as $path => $hash) {
            $resolved = realpath($dir.'/'.$path);
            if (! $resolved || ! str_starts_with($resolved, $dir.'/') || is_link($dir.'/'.$path) || ! hash_equals($hash, hash_file('sha256', $resolved))) {
                throw new RuntimeException('Backup integrity check failed.');
            }
        }
        $recovery = json_decode(file_get_contents($dir.'/recovery.json'), true, 512, JSON_THROW_ON_ERROR);
        $encrypter = new Encrypter($this->decodeKey($recovery['key']), $recovery['cipher']);
        $encrypter->previousKeys(array_map(fn ($key) => $this->decodeKey($key), $recovery['previous_keys'] ?? []));
        if ($encrypter->decryptString($manifest['canary']) !== 'gavreka-backup-v1') {
            throw new RuntimeException('Recovery key verification failed.');
        }

        if ($driver === 'sqlite') {
            [$decrypted, $counts, $restoredTo] = $this->verifySqliteSnapshot($dir.'/'.$databaseFile, $encrypter);
        } else {
            [$decrypted, $counts, $restoredTo] = $this->verifyMysqlDump($dir.'/'.$databaseFile, $encrypter);
        }

        $result = [
            'verified_at' => now()->toIso8601String(),
            'driver' => $driver,
            'restored_to' => $restoredTo,
            'backup_created_at' => $manifest['created_at'],
            'encrypted_values_checked' => $decrypted,
            'files_checked' => count($manifest['files']),
            'counts' => $counts,
        ];
        $this->write($dir.'/verification.json', json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

        return $result;
    }

    /**
     * Rotates old local backup directories, keeping the newest N backups (and never removing $preserveDir).
     */
    public function rotateBackups(?string $root = null, ?int $keep = null, ?string $preserveDir = null): int
    {
        $rootPath = realpath($root ?? storage_path('backups'));
        if (! $rootPath || ! is_dir($rootPath) || is_link($rootPath)) {
            return 0;
        }

        $keepCount = max(1, $keep ?? (int) config('gavreka.backup.keep_count', 14));
        $preserve = $preserveDir !== null ? realpath($preserveDir) : null;

        $entries = [];
        foreach (scandir($rootPath) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $full = $rootPath.DIRECTORY_SEPARATOR.$name;
            if (! is_dir($full) || is_link($full)) {
                continue;
            }
            if (! is_file($full.'/manifest.json')) {
                continue;
            }
            $entries[$name] = $full;
        }

        if (count($entries) <= $keepCount) {
            return 0;
        }

        // Backup directories are prefixed with UTC YYYYMMDD-His-..., so reverse lexicographical sort puts newest first.
        krsort($entries, SORT_STRING);
        $toRemove = array_slice(array_values($entries), $keepCount);
        $removed = 0;

        foreach ($toRemove as $dirPath) {
            $resolved = realpath($dirPath);
            if (! $resolved || ! str_starts_with($resolved, $rootPath.DIRECTORY_SEPARATOR)) {
                continue;
            }
            if ($preserve !== null && $resolved === $preserve) {
                continue;
            }
            $this->deleteDirectory($resolved);
            $removed++;
        }

        return $removed;
    }

    /**
     * Build a safe mysqldump invocation using an ephemeral 0600 defaults-extra-file so passwords
     * never appear on the process command line.
     *
     * @param  array<string, mixed>  $connectionConfig
     * @return list<string>
     */
    public function buildMysqlDumpArguments(array $connectionConfig, string $defaultsExtraFile): array
    {
        $binary = trim((string) config('gavreka.backup.mysqldump_binary', 'mysqldump')) ?: 'mysqldump';
        $database = (string) ($connectionConfig['database'] ?? '');
        if ($database === '') {
            throw new RuntimeException('Database name is required for MySQL backup.');
        }

        $args = [
            $binary,
            '--defaults-extra-file='.$defaultsExtraFile,
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--hex-blob',
            '--default-character-set=utf8mb4',
        ];

        if ((bool) config('gavreka.backup.mysql_no_tablespaces', true)) {
            $args[] = '--no-tablespaces';
        }

        $socket = trim((string) ($connectionConfig['unix_socket'] ?? ''));
        if ($socket !== '') {
            $args[] = '--socket='.$socket;
        }

        $args[] = $database;

        return $args;
    }

    /**
     * Option-file lines for mysqldump. Like Laravel's MySQL connector, a configured socket wins over host/port:
     * passing both makes the client connect over TCP, possibly to a different server.
     *
     * @param  array<string, mixed>  $connectionConfig
     * @return list<string>
     */
    public function mysqlClientOptions(array $connectionConfig): array
    {
        $escape = static fn (string $v): string => '"'.str_replace(['\\', '"', "\n", "\r"], ['\\\\', '\\"', '', ''], $v).'"';
        $endpoint = trim((string) ($connectionConfig['unix_socket'] ?? '')) !== ''
            ? []
            : [
                'host='.$escape((string) ($connectionConfig['host'] ?? '127.0.0.1')),
                'port='.(int) ($connectionConfig['port'] ?? 3306),
            ];

        return [
            '[client]',
            ...$endpoint,
            'user='.$escape((string) ($connectionConfig['username'] ?? '')),
            'password='.$escape((string) ($connectionConfig['password'] ?? '')),
        ];
    }

    private function createMysqlDump(string $targetGzPath): void
    {
        $connectionName = DB::getDefaultConnection();
        $connConfig = (array) config("database.connections.{$connectionName}", []);

        $cnfFile = tempnam(sys_get_temp_dir(), 'gavreka-mycnf-');
        if ($cnfFile === false) {
            throw new RuntimeException('Unable to create temporary MySQL credentials file.');
        }

        $lines = $this->mysqlClientOptions($connConfig);

        try {
            chmod($cnfFile, 0600);
            file_put_contents($cnfFile, implode("\n", $lines)."\n", LOCK_EX);

            $args = $this->buildMysqlDumpArguments($connConfig, $cnfFile);
            $gz = gzopen($targetGzPath, 'wb9');
            if ($gz === false) {
                throw new RuntimeException('Unable to open gzip output file for MySQL backup.');
            }

            $stderr = '';
            $process = new Process($args, null, null, null, 600);
            try {
                $process->run(function (string $type, string $buffer) use ($gz, &$stderr): void {
                    if ($type === Process::OUT) {
                        gzwrite($gz, $buffer);
                    } else {
                        $stderr .= $buffer;
                    }
                });
            } finally {
                gzclose($gz);
            }

            if (! $process->isSuccessful()) {
                @unlink($targetGzPath);
                // Drop client warnings so the actual failure is not truncated away.
                $reason = trim((string) preg_replace('/^(?:mysqldump: )?\[?Warning\b.*$/mi', '', $stderr));
                throw new RuntimeException('mysqldump failed (exit '.$process->getExitCode().'): '.Str::limit($reason !== '' ? $reason : trim($stderr), 200));
            }

            chmod($targetGzPath, 0600);
        } finally {
            @unlink($cnfFile);
        }
    }

    /** @return array{0: int, 1: array<string, int>, 2: string} */
    private function verifySqliteSnapshot(string $sqlitePath, Encrypter $encrypter): array
    {
        $source = new SQLite3($sqlitePath, SQLITE3_OPEN_READONLY);
        $restored = new SQLite3(':memory:');
        if (! $source->backup($restored) || $restored->querySingle('PRAGMA integrity_check') !== 'ok') {
            throw new RuntimeException('In-memory restore failed.');
        }
        if ($restored->query('PRAGMA foreign_key_check')->fetchArray()) {
            throw new RuntimeException('Restored foreign keys are invalid.');
        }

        $sampleLimit = max(50, (int) config('gavreka.backup.verify_sample_limit', 500));
        $decrypted = 0;

        foreach ($this->encryptedColumnsMap() as $table => $columns) {
            $existing = [];
            $info = $restored->query('PRAGMA table_info("'.$table.'")');
            while ($info && ($col = $info->fetchArray(SQLITE3_ASSOC))) {
                $existing[] = $col['name'];
            }
            $limitClause = in_array($table, self::SAMPLED_TABLES, true)
                ? ' ORDER BY rowid DESC LIMIT '.$sampleLimit
                : '';

            foreach ($columns as $column) {
                if (! in_array($column, $existing, true)) {
                    continue;
                }
                $rows = $restored->query('SELECT "'.$column.'" FROM "'.$table.'" WHERE "'.$column.'" IS NOT NULL'.$limitClause);
                while ($row = $rows->fetchArray(SQLITE3_NUM)) {
                    $encrypter->decryptString($row[0]);
                    $decrypted++;
                }
            }
        }

        $counts = [];
        foreach (['users', 'posts', 'projects', 'contact_messages', 'media'] as $table) {
            $counts[$table] = (int) $restored->querySingle('SELECT COUNT(*) FROM "'.$table.'"');
        }
        $restored->close();
        $source->close();

        return [$decrypted, $counts, ':memory:'];
    }

    /** @return array{0: int, 1: array<string, int>, 2: string} */
    private function verifyMysqlDump(string $gzPath, Encrypter $encrypter): array
    {
        $gz = @gzopen($gzPath, 'rb');
        if ($gz === false) {
            throw new RuntimeException('Unable to open MySQL dump archive for verification.');
        }

        $bytes = 0;
        $hasSqlStructure = false;
        $tail = '';
        try {
            while (! gzeof($gz)) {
                $chunk = gzread($gz, 65536);
                if ($chunk === false) {
                    throw new RuntimeException('Corrupted gzip stream in MySQL backup.');
                }
                $bytes += strlen($chunk);
                if (! $hasSqlStructure && (str_contains($chunk, 'CREATE TABLE') || str_contains($chunk, 'INSERT INTO'))) {
                    $hasSqlStructure = true;
                }
                $tail = substr($tail.$chunk, -2048);
            }
        } finally {
            gzclose($gz);
        }

        if ($bytes < 64 || ! $hasSqlStructure || ! str_contains($tail, 'Dump completed')) {
            throw new RuntimeException('MySQL dump stream appears incomplete or truncated.');
        }

        $decrypted = 0;
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $sampleLimit = max(50, (int) config('gavreka.backup.verify_sample_limit', 500));
            foreach ($this->encryptedColumnsMap() as $table => $columns) {
                if (! Schema::hasTable($table)) {
                    continue;
                }
                foreach ($columns as $column) {
                    if (! Schema::hasColumn($table, $column)) {
                        continue;
                    }
                    $query = DB::table($table)->whereNotNull($column);
                    if (in_array($table, self::SAMPLED_TABLES, true)) {
                        $query->limit($sampleLimit);
                    }
                    foreach ($query->pluck($column) as $cipherText) {
                        if (is_string($cipherText) && $cipherText !== '') {
                            $encrypter->decryptString($cipherText);
                            $decrypted++;
                        }
                    }
                }
            }
        }

        return [$decrypted, ['dump_bytes' => $bytes], 'dump-stream-verified'];
    }

    /** @return array<string, list<string>> */
    public function encryptedColumnsMap(): array
    {
        return ModelRegistry::encryptedColumns();
    }

    /** @param  array<string, string>  $files */
    private function copyTree(string $sourceRoot, string $targetDir, string $manifestPrefix, array &$files, string $label): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sourceRoot, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($iterator as $file) {
            if ($file->isLink()) {
                throw new RuntimeException($label.' symlinks are not supported.');
            }
            if (! $file->isFile()) {
                continue;
            }
            $relative = substr($file->getPathname(), strlen(rtrim($sourceRoot, '/')) + 1);
            $target = $targetDir.'/'.$relative;
            if (! is_dir(dirname($target))) {
                mkdir(dirname($target), 0700, true);
            }
            $before = hash_file('sha256', $file->getPathname());
            if (! copy($file->getPathname(), $target) || $before !== hash_file('sha256', $target) || $before !== hash_file('sha256', $file->getPathname())) {
                throw new RuntimeException('Unable to copy '.strtolower($label).' files.');
            }
            chmod($target, 0600);
            $files[$manifestPrefix.'/'.$relative] = hash_file('sha256', $target);
        }
    }

    private function deleteDirectory(string $dir): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $item) {
            if ($item->isDir() && ! $item->isLink()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }

    private function decodeKey(string $key): string
    {
        return str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
    }

    private function write(string $path, string $data): void
    {
        if (file_put_contents($path, $data, LOCK_EX) === false) {
            throw new RuntimeException('Backup write failed.');
        }
        chmod($path, 0600);
    }
}
