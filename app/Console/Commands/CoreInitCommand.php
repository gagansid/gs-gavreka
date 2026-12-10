<?php

namespace App\Console\Commands;

use App\Services\SiteSettings;
use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Schema;

/**
 * White-label & modular feature initializer for new projects cloned from this Core System.
 *
 * Safely updates .env branding/feature flags (never overwriting an existing APP_KEY)
 * and syncs SiteSettings when the database is already migrated.
 */
class CoreInitCommand extends Command
{
    protected $signature = 'core:init
        {--name= : Application display name (e.g. "Acme Workspace")}
        {--prefix= : Short alphanumeric code prefix, 2-6 chars (e.g. "ACM")}
        {--primary-color= : Primary hex color (#RRGGBB)}
        {--sidebar-color= : Admin sidebar hex color (#RRGGBB)}
        {--cms= : Enable public CMS website module (true/false/1/0)}
        {--analytics= : Enable visitor analytics module (true/false/1/0)}
        {--payments= : Enable multi-gateway payment engine (true/false/1/0)}
        {--client-projects= : Enable B2B Client Projects & Buyer Portal (true/false/1/0)}
        {--env-file= : Target .env file path (defaults to base_path(".env"))}
        {--no-db : Skip syncing SiteSettings even when the settings table exists}';

    protected $description = 'Configure brand identity, code prefixes, and modular feature flags for a cloned project without replacing an existing APP_KEY';

    public function handle(): int
    {
        $envPath = (string) ($this->option('env-file') ?: base_path('.env'));
        if (! is_file($envPath)) {
            $examplePath = base_path('.env.example');
            if (! is_file($examplePath)) {
                $this->error("Target environment file [{$envPath}] does not exist and .env.example was not found.");

                return self::FAILURE;
            }
            $parentDir = dirname($envPath);
            if (! is_dir($parentDir)) {
                mkdir($parentDir, 0755, true);
            }
            copy($examplePath, $envPath);
        }

        $interactive = $this->input->isInteractive()
            && $this->option('name') === null
            && $this->option('prefix') === null
            && $this->option('cms') === null;

        $currentName = (string) config('app.name', 'Gavreka');
        $name = trim((string) ($this->option('name') ?? ($interactive ? $this->ask('Application display name', $currentName) : $currentName)));
        if ($name === '') {
            $this->error('Application display name cannot be empty.');

            return self::FAILURE;
        }

        $suggestedPrefix = $this->derivePrefix($name);
        $rawPrefix = (string) ($this->option('prefix') ?? ($interactive ? $this->ask('Document & reference code prefix (2-6 alphanumeric chars)', $suggestedPrefix) : $suggestedPrefix));
        $prefix = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $rawPrefix));
        if (strlen($prefix) < 2 || strlen($prefix) > 6) {
            $this->error('Code prefix must be 2 to 6 alphanumeric characters.');

            return self::FAILURE;
        }

        $defaultPrimary = (string) (app(SiteSettings::class)->get('primary_color') ?: '#2d4282');
        $primaryColor = trim((string) ($this->option('primary-color') ?? ($interactive ? $this->ask('Primary brand hex color', $defaultPrimary) : $defaultPrimary)));
        if (preg_match('/^#[0-9A-Fa-f]{6}$/', $primaryColor) !== 1) {
            $this->error('Primary color must be a valid 6-digit hex code (e.g. #2563eb).');

            return self::FAILURE;
        }

        $sidebarColor = trim((string) ($this->option('sidebar-color') ?? $primaryColor));
        if (preg_match('/^#[0-9A-Fa-f]{6}$/', $sidebarColor) !== 1) {
            $this->error('Sidebar color must be a valid 6-digit hex code (e.g. #0f172a).');

            return self::FAILURE;
        }

        $cms = $this->resolveBoolOption('cms', 'Enable public CMS website (Blog, Portfolio, Pages)?', (bool) config('platform.features.cms_website', true), $interactive);
        $analytics = $this->resolveBoolOption('analytics', 'Enable visitor analytics?', $cms && (bool) config('platform.features.visitor_analytics', true), $interactive);
        $payments = $this->resolveBoolOption('payments', 'Enable multi-gateway payment engine & invoicing?', (bool) config('platform.features.payment_engine', true), $interactive);
        $clientProjects = $this->resolveBoolOption('client-projects', 'Enable B2B Client Project Workspace & /client portal?', (bool) config('platform.features.client_projects', true), $interactive);

        $contents = (string) file_get_contents($envPath);
        $existingKey = $this->readEnvValue($contents, 'APP_KEY');

        $updates = [
            'APP_NAME' => $this->formatEnvValue($name),
            'PLATFORM_CODE_PREFIX' => $prefix,
            'FEATURE_CMS_WEBSITE' => $cms ? 'true' : 'false',
            'FEATURE_ANALYTICS' => $analytics ? 'true' : 'false',
            'FEATURE_PAYMENTS' => $payments ? 'true' : 'false',
            'FEATURE_CLIENT_PROJECTS' => $clientProjects ? 'true' : 'false',
        ];

        if ($existingKey === null || $existingKey === '') {
            $cipher = (string) config('app.cipher', 'AES-256-CBC');
            $updates['APP_KEY'] = 'base64:'.base64_encode(Encrypter::generateKey($cipher));
            $this->info('Generated fresh APP_KEY for new installation.');
        } else {
            $this->line('Existing APP_KEY retained.');
        }

        foreach ($updates as $key => $formattedValue) {
            $contents = $this->upsertEnvLine($contents, $key, $formattedValue);
        }

        file_put_contents($envPath, $contents, LOCK_EX);

        config([
            'app.name' => $name,
            'platform.code_prefix' => $prefix,
            'platform.features.cms_website' => $cms,
            'platform.features.visitor_analytics' => $analytics,
            'platform.features.payment_engine' => $payments,
            'platform.features.client_projects' => $clientProjects,
        ]);

        if (! $this->option('no-db') && Schema::hasTable('settings')) {
            $settings = app(SiteSettings::class);
            $settings->put('site_name', $name, 'general');
            $settings->put('primary_color', strtolower($primaryColor), 'appearance');
            $settings->put('sidebar_color', strtolower($sidebarColor), 'appearance');
            $settings->put('client_project_code_prefix', $prefix, 'client_projects');
            $settings->put('client_invoice_prefix', 'INV-'.$prefix, 'client_projects');
            $settings->put('client_receipt_prefix', 'RCP-'.$prefix, 'client_projects');
            $this->info('Synchronized SiteSettings in database.');
        }

        $this->info("Core System initialized for [{$name}] (prefix: {$prefix}).");

        return self::SUCCESS;
    }

    private function resolveBoolOption(string $option, string $question, bool $default, bool $interactive): bool
    {
        $raw = $this->option($option);
        if ($raw !== null) {
            return in_array(strtolower(trim((string) $raw)), ['1', 'true', 'yes', 'y', 'on'], true);
        }

        return $interactive ? $this->confirm($question, $default) : $default;
    }

    private function derivePrefix(string $name): string
    {
        $words = preg_split('/[^A-Za-z0-9]+/', strtoupper($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($words) >= 2) {
            $initials = implode('', array_map(static fn (string $w): string => $w[0], $words));
            if (strlen($initials) >= 2) {
                return substr($initials, 0, 6);
            }
        }

        $clean = (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($name));

        return str_pad(substr($clean !== '' ? $clean : 'COR', 0, 3), 3, 'X');
    }

    private function readEnvValue(string $contents, string $key): ?string
    {
        $pattern = '/^'.preg_quote($key, '/').'=(.*)$/m';
        if (preg_match($pattern, $contents, $matches) !== 1) {
            return null;
        }

        return trim($matches[1], " \t\n\r\0\x0B\"'");
    }

    private function formatEnvValue(string $value): string
    {
        if ($value === '' || preg_match('/[\s#"\\\\]/', $value) === 1) {
            return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
        }

        return $value;
    }

    private function upsertEnvLine(string $contents, string $key, string $formattedValue): string
    {
        $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
        $line = $key.'='.$formattedValue;

        if (preg_match($pattern, $contents) === 1) {
            return (string) preg_replace($pattern, addcslashes($line, '\\$'), $contents, 1);
        }

        return rtrim($contents, "\r\n")."\n".$line."\n";
    }
}
