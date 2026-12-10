<?php

namespace App\Console\Commands;

use App\Models\PublicationStatus;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CheckInstallation extends Command
{
    protected $signature = 'gavreka:check';

    protected $aliases = ['core:check'];

    protected $description = 'Check application readiness without exposing secrets';

    public function handle(): int
    {
        $checks = ['Application key' => filled(config('app.key')), 'Database' => false, 'Master statuses' => false, 'Built assets' => file_exists(public_path('build/manifest.json')), 'Public storage link' => is_link(public_path('storage')), 'Writable storage' => is_writable(storage_path()), 'Owner account' => false];
        try {
            DB::connection()->getPdo();
            $checks['Database'] = true;
            $checks['Master statuses'] = PublicationStatus::where('is_system', true)->count() === 6;
            $checks['Owner account'] = User::role('Owner')->where('is_active', true)->exists();
        } catch (\Throwable) {
        }
        foreach ($checks as $name => $ok) {
            $this->line(($ok ? '[OK] ' : '[MISSING] ').$name);
        }

        return in_array(false, $checks, true) ? self::FAILURE : self::SUCCESS;
    }
}
