<?php

namespace App\Services;

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use SQLite3;

class LocalBackup
{
    public function create(): string
    {
        if (DB::connection()->getDriverName() !== 'sqlite' || ! class_exists(SQLite3::class)) {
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
        // A consistent SQLite snapshot includes committed WAL content.
        DB::connection()->getPdo()->exec('VACUUM INTO '.DB::connection()->getPdo()->quote($dir.'/database.sqlite'));
        chmod($dir.'/database.sqlite', 0600);
        $media = config('filesystems.disks.public.root');
        if (config('filesystems.disks.public.driver') !== 'local' || ! is_dir($media)) {
            throw new RuntimeException('A local public media disk is required.');
        }
        mkdir($dir.'/media', 0700);
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($media, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isLink()) {
                throw new RuntimeException('Media symlinks are not supported.');
            }
            if (! $file->isFile()) {
                continue;
            }
            $relative = substr($file->getPathname(), strlen(rtrim($media, '/')) + 1);
            $target = $dir.'/media/'.$relative;
            if (! is_dir(dirname($target))) {
                mkdir(dirname($target), 0700, true);
            }
            $before = hash_file('sha256', $file->getPathname());
            if (! copy($file->getPathname(), $target) || $before !== hash_file('sha256', $target) || $before !== hash_file('sha256', $file->getPathname())) {
                throw new RuntimeException('Unable to copy media.');
            }
            chmod($target, 0600);
            $files['media/'.$relative] = hash_file('sha256', $target);
        }
        // Keep the effective key, not just .env: encrypted settings and MFA depend on it.
        $key = config('app.key');
        $cipher = config('app.cipher');
        $encrypter = new Encrypter($this->decodeKey($key), $cipher);
        $this->write($dir.'/recovery.json', json_encode(['key' => $key, 'cipher' => $cipher, 'previous_keys' => config('app.previous_keys', [])], JSON_THROW_ON_ERROR));
        if (! app()->environment('testing') && is_file(base_path('.env'))) {
            copy(base_path('.env'), $dir.'/.env');
            chmod($dir.'/.env', 0600);
            $files['.env'] = hash_file('sha256', $dir.'/.env');
        }
        foreach (['database.sqlite', 'recovery.json'] as $name) {
            $files[$name] = hash_file('sha256', $dir.'/'.$name);
        }
        $this->write($dir.'/manifest.json', json_encode(['version' => 1, 'created_at' => now()->toIso8601String(), 'files' => $files, 'canary' => $encrypter->encryptString('gavreka-backup-v1')], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
        $this->verify($dir);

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
        if (($manifest['version'] ?? null) !== 1 || ! isset($manifest['files']['database.sqlite'], $manifest['files']['recovery.json'])) {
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
        $source = new SQLite3($dir.'/database.sqlite', SQLITE3_OPEN_READONLY);
        $restored = new SQLite3(':memory:');
        if (! $source->backup($restored) || $restored->querySingle('PRAGMA integrity_check') !== 'ok') {
            throw new RuntimeException('In-memory restore failed.');
        }
        if ($restored->query('PRAGMA foreign_key_check')->fetchArray()) {
            throw new RuntimeException('Restored foreign keys are invalid.');
        }
        $decrypted = 0;
        foreach (['settings' => ['value'], 'users' => ['app_authentication_secret', 'app_authentication_recovery_codes', 'account_recovery_codes'], 'website_visits' => ['ip_address'], 'editor_drafts' => ['payload'], 'content_revisions' => ['snapshot']] as $table => $columns) {
            $existing = [];
            $info = $restored->query('PRAGMA table_info("'.$table.'")');
            while ($info && ($col = $info->fetchArray(SQLITE3_ASSOC))) {
                $existing[] = $col['name'];
            }
            foreach ($columns as $column) {
                if (! in_array($column, $existing, true)) {
                    continue;
                }
                $rows = $restored->query('SELECT "'.$column.'" FROM "'.$table.'" WHERE "'.$column.'" IS NOT NULL');
                while ($row = $rows->fetchArray(SQLITE3_NUM)) {
                    $encrypter->decryptString($row[0]);
                    $decrypted++;
                }
            }
        }
        $counts = [];
        foreach (['users', 'posts', 'projects', 'contact_messages', 'media'] as $table) {
            $counts[$table] = $restored->querySingle('SELECT COUNT(*) FROM "'.$table.'"');
        }
        $restored->close();
        $source->close();
        $result = ['verified_at' => now()->toIso8601String(), 'restored_to' => ':memory:', 'backup_created_at' => $manifest['created_at'], 'encrypted_values_checked' => $decrypted, 'files_checked' => count($manifest['files']), 'counts' => $counts];
        $this->write($dir.'/verification.json', json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

        return $result;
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
