<?php

namespace Tests\Feature;

use App\Models\PaymentGateway;
use App\Models\Post;
use App\Models\PublicationStatus;
use App\Models\Setting;
use App\Models\User;
use App\Services\AccountRecoveryCodes;
use App\Services\LocalBackup;
use App\Services\OperationalHealth;
use App\Services\SiteSettings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationsTest extends TestCase
{
    private string $temporary;

    private string $originalStorage;

    protected function setUp(): void
    {
        parent::setUp();
        // No transaction wrapper: SQLite VACUUM snapshots require no active transaction.
        $this->artisan('migrate', ['--force' => true]);
        $this->seed();
        $this->originalStorage = storage_path();
        $this->temporary = sys_get_temp_dir().'/gavreka-ops-'.bin2hex(random_bytes(8));
        mkdir($this->temporary.'/media', 0700, true);
        mkdir($this->temporary.'/client-private/deliverables', 0700, true);
        $this->app->useStoragePath($this->temporary);
        config(['filesystems.disks.public.root' => $this->temporary.'/media']);
        config(['filesystems.disks.client_private.root' => $this->temporary.'/client-private']);
        file_put_contents($this->temporary.'/media/example.txt', 'media fixture');
        file_put_contents($this->temporary.'/client-private/deliverables/proof.txt', 'private client fixture');
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->originalStorage);
        File::deleteDirectory($this->temporary);
        parent::tearDown();
    }

    public function test_backup_restores_into_memory_and_verifies_encrypted_data_and_media(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Owner');
        $recoveryCodes = app(AccountRecoveryCodes::class)->generate($owner);
        Setting::create(['key' => 'test_secret', 'value' => 'do-not-print', 'is_secret' => true, 'group' => 'security']);
        PaymentGateway::create([
            'code' => 'midtrans-backup-check',
            'driver' => PaymentGateway::DRIVER_MIDTRANS,
            'name' => ['id' => 'Midtrans', 'en' => 'Midtrans'],
            'mode' => PaymentGateway::MODE_SANDBOX,
            'is_active' => false,
            'supported_currencies' => ['IDR'],
            'sandbox_merchant_id' => 'M-BACKUP',
            'sandbox_client_key' => 'SB-Client-Key',
            'sandbox_server_key' => 'SB-TOP-SECRET-SERVER-KEY',
            'production_server_key' => 'PROD-TOP-SECRET-SERVER-KEY',
            'production_webhook_secret' => 'PROD-WEBHOOK-SECRET',
        ]);
        $backup = app(LocalBackup::class);
        $path = $backup->create();
        $result = $backup->verify($path);
        $this->assertSame(':memory:', $result['restored_to']);
        $this->assertSame(1, $result['counts']['users']);
        $this->assertGreaterThan(3, $result['encrypted_values_checked']);
        $this->assertSame('media fixture', file_get_contents($path.'/media/example.txt'));
        $this->assertSame('private client fixture', file_get_contents($path.'/client-private/deliverables/proof.txt'));
        $this->assertSame(0600, fileperms($path.'/recovery.json') & 0777);
        $this->assertSame(0700, fileperms($path) & 0777);
        $this->assertSame(1, User::count());
        $this->assertStringNotContainsString('do-not-print', json_encode($result));
        $this->assertStringNotContainsString('SB-TOP-SECRET-SERVER-KEY', json_encode($result));
        $this->assertStringNotContainsString('PROD-TOP-SECRET-SERVER-KEY', json_encode($result));
        $this->assertStringNotContainsString($recoveryCodes[0], json_encode($result));
        $this->assertFileDoesNotExist($path.'/.env');
    }

    public function test_corrupt_backup_is_rejected_without_changing_live_data(): void
    {
        User::factory()->create();
        $path = app(LocalBackup::class)->create();
        file_put_contents($path.'/media/example.txt', 'corrupt');
        $this->artisan('gavreka:backup', ['--verify' => $path])->assertFailed();
        $this->assertFileDoesNotExist($path.'/verification.json');
        $this->assertSame(1, User::count());
    }

    public function test_health_detects_missing_mfa_and_stale_scheduler_without_leaking_accounts(): void
    {
        $owner = User::factory()->create(['email' => 'private@example.test']);
        $owner->assignRole('Owner');
        $report = app(OperationalHealth::class)->report();
        $this->assertSame('ok', $report['checks']['owner_access']['status']);
        $this->assertSame('warn', $report['checks']['account_mfa']['status']);
        $this->assertSame('warn', $report['checks']['scheduler']['status']);
        $this->assertStringNotContainsString('private@example.test', json_encode($report));
        $this->artisan('gavreka:heartbeat')->assertSuccessful();
        $this->assertSame('ok', app(OperationalHealth::class)->report()['checks']['scheduler']['status']);
        touch(storage_path('app/operations/scheduler-heartbeat.json'), time() - 600);
        clearstatcache();
        $this->assertSame('warn', app(OperationalHealth::class)->report()['checks']['scheduler']['status']);
        $this->artisan('gavreka:health', ['--strict' => true])->assertFailed();
    }

    public function test_mfa_enforcement_refuses_unenrolled_owner_then_accepts_ready_accounts(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Owner');
        $this->artisan('gavreka:secure-accounts', ['--enforce' => true])->assertFailed();
        $this->assertFalse((bool) app(SiteSettings::class)->get('require_2fa', false));
        $owner->saveAppAuthenticationSecret('TEST-ONLY-SECRET');
        $owner->saveAppAuthenticationRecoveryCodes(['TEST-ONLY-CODE']);
        $this->artisan('gavreka:secure-accounts', ['--enforce' => true])->assertSuccessful();
        $this->assertTrue((bool) app(SiteSettings::class)->get('require_2fa'));
    }

    public function test_automatic_tick_creates_verified_backup_once_and_does_not_publish(): void
    {
        $this->artisan('gavreka:local-operations')->run();
        $this->assertCount(1, glob(storage_path('backups/*/verification.json')));
        $this->assertFileExists(storage_path('app/operations/health.json'));
        $this->assertFileExists(storage_path('app/operations/automatic-backup.json'));
        $this->artisan('gavreka:local-operations')->run();
        $this->assertCount(1, glob(storage_path('backups/*/verification.json')));
    }

    public function test_failed_backup_remains_failed_during_backoff_and_recovers_after_retry(): void
    {
        $this->mock(LocalBackup::class, function ($mock) {
            $mock->shouldReceive('create')->once()->andThrow(new \RuntimeException('Permission denied'));
        });
        $this->artisan('gavreka:local-operations')->assertFailed();
        $this->artisan('gavreka:local-operations')->assertFailed();
        $report = json_decode(file_get_contents(storage_path('app/operations/local-run.json')), true);
        $this->assertSame(1, $report['backup_exit']);
        $this->assertFileDoesNotExist(storage_path('app/operations/automatic-backup.json'));
        $this->app->forgetInstance(LocalBackup::class);
        touch(storage_path('app/operations/backup-attempt'), time() - 3601);
        clearstatcache();
        $this->artisan('gavreka:local-operations')->run();
        $this->assertFileExists(storage_path('app/operations/automatic-backup.json'));
        $this->assertCount(1, glob(storage_path('backups/*/verification.json')));
    }

    public function test_overlapping_tick_skips_without_creating_backup(): void
    {
        mkdir(storage_path('app/operations'), 0700, true);
        $handle = fopen(storage_path('app/operations/local-operations.lock'), 'c');
        flock($handle, LOCK_EX);
        try {
            $this->artisan('gavreka:local-operations')->assertSuccessful();
            $this->assertCount(0, glob(storage_path('backups/*/verification.json')));
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function test_replica_is_automatic_verified_idempotent_and_failure_is_reported(): void
    {
        mkdir(storage_path('app/operations'), 0700, true);
        $destination = storage_path('replica');
        file_put_contents(storage_path('app/operations/replica-destination.json'), json_encode(['path' => $destination]));
        $this->artisan('gavreka:local-operations')->run();
        $this->assertCount(1, glob($destination.'/*/verification.json'));
        $report = json_decode(file_get_contents(storage_path('app/operations/replica.json')), true);
        $this->assertSame(':memory:', $report['restored_to']);
        $this->artisan('gavreka:local-operations')->run();
        $this->assertCount(1, glob($destination.'/*/verification.json'));
        file_put_contents(storage_path('blocked'), 'not a directory');
        file_put_contents(storage_path('app/operations/replica-destination.json'), json_encode(['path' => storage_path('blocked/replica')]));
        $this->artisan('gavreka:local-operations')->assertFailed();
        $run = json_decode(file_get_contents(storage_path('app/operations/local-run.json')), true);
        $this->assertSame(1, $run['replica_exit']);
    }

    public function test_scheduler_locks_expire_quickly_and_overdue_schedule_is_reported(): void
    {
        $expiry = collect(app(Schedule::class)->events())
            ->mapWithKeys(fn ($event) => [trim(Str::after($event->command, 'artisan'), " '\"") => $event->expiresAt]);
        $this->assertSame(5, $expiry->first(fn ($v, $k) => str_contains($k, 'publish-scheduled')));
        $this->assertSame(5, $expiry->first(fn ($v, $k) => str_contains($k, 'heartbeat')));
        $this->assertSame(10, $expiry->first(fn ($v, $k) => str_contains($k, 'health')));
        $this->assertSame(120, $expiry->first(fn ($v, $k) => str_contains($k, 'backup')));

        $this->assertSame('ok', app(OperationalHealth::class)->report()['checks']['scheduled_publishing']['status']);
        $owner = User::factory()->create();
        $owner->assignRole('Owner');
        $post = Post::create(['author_id' => $owner->id]);
        $translation = $post->translations()->create(['locale' => 'id', 'title' => 'Terjadwal', 'slug' => 'terjadwal', 'body' => 'Isi', 'publication_status_id' => PublicationStatus::where('code', 'scheduled')->value('id'), 'scheduled_at' => now()->addMinute()]);
        DB::table('post_translations')->where('id', $translation->id)->update(['scheduled_at' => now()->subMinutes(30)]);
        $check = app(OperationalHealth::class)->report()['checks']['scheduled_publishing'];
        $this->assertSame('warn', $check['status']);
        $this->assertSame(1, $check['details']['overdue']);
        $this->assertGreaterThanOrEqual(29, $check['details']['oldest_overdue_minutes']);
        $this->assertStringNotContainsString('Terjadwal', json_encode($check));
    }
}
