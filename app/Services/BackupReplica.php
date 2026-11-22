<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use RuntimeException;

class BackupReplica
{
    public function sync(): ?array
    {
        $config = storage_path('app/operations/replica-destination.json');
        if (! is_file($config)) {
            return null;
        }
        $destination = json_decode(file_get_contents($config), true, 512, JSON_THROW_ON_ERROR)['path'];
        if (! str_starts_with($destination, '/') || is_link($destination)) {
            throw new RuntimeException('Invalid replica destination');
        }
        if (! is_dir($destination) && ! mkdir($destination, 0700, true)) {
            throw new RuntimeException('Replica destination unavailable');
        }
        chmod($destination, 0700);
        $sources = glob(storage_path('backups/*/verification.json'));
        usort($sources, fn ($a, $b) => strcmp($b, $a));
        if (! $sources) {
            throw new RuntimeException('No verified backup');
        }
        $source = dirname($sources[0]);
        $target = $destination.'/'.basename($source);
        $manifest = hash_file('sha256', $source.'/manifest.json');
        $marker = storage_path('app/operations/replica.json');
        $prior = is_file($marker) ? json_decode(file_get_contents($marker), true) : null;
        if (($prior['manifest'] ?? null) === $manifest && ($prior['destination'] ?? null) === $target && is_file($target.'/verification.json') && time() - strtotime($prior['verified_at']) < 3600) {
            return $prior;
        }
        if (! is_dir($target)) {
            $stage = $destination.'/.partial-'.bin2hex(random_bytes(8));
            mkdir($stage, 0700);
            try {
                if (! File::copyDirectory($source, $stage)) {
                    throw new RuntimeException('Replica copy failed');
                }
                foreach (File::allFiles($stage, true) as $file) {
                    if ($file->isLink()) {
                        throw new RuntimeException('Replica symlink rejected');
                    }
                    chmod($file->getPathname(), 0600);
                }
                foreach (File::allDirectories($stage) as $dir) {
                    chmod($dir, 0700);
                }
                app(LocalBackup::class)->verify($stage, $destination);
                if (! rename($stage, $target)) {
                    throw new RuntimeException('Replica finalization failed');
                }
            } finally {
                if (is_dir($stage)) {
                    File::deleteDirectory($stage);
                }
            }
        }
        $verified = app(LocalBackup::class)->verify($target, $destination);
        $report = ['destination' => $target, 'manifest' => $manifest, 'verified_at' => $verified['verified_at'], 'files_checked' => $verified['files_checked'], 'restored_to' => ':memory:'];
        file_put_contents($marker, json_encode($report, JSON_PRETTY_PRINT), LOCK_EX);
        chmod($marker, 0600);

        return $report;
    }
}
