<?php

namespace Tests\Feature;

use App\Listeners\AuthSecuritySubscriber;
use App\Services\Backup\OffsiteBackupReplicator;
use App\Services\LocalBackup;
use App\Services\Queue\QueueWorkflowService;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Support\Providers\EventServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use ZipArchive;

/** Regressions that only surfaced on a clean MySQL installation. */
class DeployReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_and_foreign_key_names_fit_the_mysql_identifier_limit(): void
    {
        $tooLong = DB::table('sqlite_master')->where('type', 'index')->whereRaw('length(name) > 64')->pluck('name')->all();
        $this->assertSame([], $tooLong);

        // SQLite does not store foreign key names, so check the generated ones. Columns listed here have an explicit short name.
        $explicit = ['client_payment_webhook_logs_client_payment_transaction_id_foreign'];
        $generated = [];
        foreach (DB::table('sqlite_master')->where('type', 'table')->pluck('name') as $table) {
            foreach (DB::select('select "from" as col from pragma_foreign_key_list(?)', [$table]) as $key) {
                $generated[] = strtolower("{$table}_{$key->col}_foreign");
            }
        }
        $this->assertNotEmpty($generated);
        $this->assertSame([], array_values(array_diff(array_filter($generated, fn (string $name): bool => strlen($name) > 64), $explicit)));
    }

    public function test_auth_security_events_are_registered_exactly_once(): void
    {
        $this->assertFalse($this->app->make(EventServiceProvider::class, ['app' => $this->app])->shouldDiscoverEvents());

        foreach ([Login::class, Logout::class, Failed::class, Lockout::class] as $event) {
            $registered = array_filter(
                Event::getRawListeners()[$event] ?? [],
                fn ($listener): bool => str_contains(is_array($listener) ? (string) $listener[0] : (is_string($listener) ? $listener : ''), AuthSecuritySubscriber::class),
            );
            $this->assertCount(1, $registered, $event);
        }
    }

    public function test_queue_tick_inside_a_request_keeps_request_scoped_state(): void
    {
        $this->seed();
        config()->set('queue.default', 'database');
        $this->app->scoped('deploy-readiness.scoped', fn (): \stdClass => new \stdClass);
        $before = $this->app->make('deploy-readiness.scoped');
        dispatch(static fn (): int => 1);

        $this->assertSame(1, app(QueueWorkflowService::class)->runWorkerTick(5, 1)['processed']);
        $this->assertSame($before, $this->app->make('deploy-readiness.scoped'));
    }

    public function test_self_hosted_font_files_exist_in_the_installed_filament_release(): void
    {
        // Check the package, not public/: files left over from an older release would hide a renamed font.
        preg_match_all('#/fonts/filament/filament/inter/([^\'")]+)#', (string) file_get_contents(public_path('fonts/local-fonts.css')), $matches);

        $this->assertNotEmpty($matches[1]);
        foreach (array_unique($matches[1]) as $file) {
            $this->assertFileExists(base_path('vendor/filament/filament/dist/fonts/inter/'.$file));
        }
    }

    public function test_storage_htaccess_is_not_ignored_by_git(): void
    {
        $this->assertFileExists(base_path('storage/app/public/.htaccess'));
        $this->assertStringContainsString('!.htaccess', (string) file_get_contents(base_path('storage/app/public/.gitignore')));
    }

    public function test_mysqldump_options_use_either_socket_or_host(): void
    {
        $backup = app(LocalBackup::class);
        $config = ['host' => '127.0.0.1', 'port' => 3307, 'username' => 'app', 'password' => 'a"b\\c'];

        $tcp = $backup->mysqlClientOptions($config);
        $this->assertContains('host="127.0.0.1"', $tcp);
        $this->assertContains('port=3307', $tcp);
        $this->assertContains('password="a\\"b\\\\c"', $tcp);

        $socket = implode("\n", $backup->mysqlClientOptions($config + ['unix_socket' => '/tmp/mysql.sock']));
        $this->assertStringNotContainsString('host=', $socket);
        $this->assertStringNotContainsString('port=', $socket);
    }

    public function test_offsite_archive_restores_privately_and_rejects_wrong_key_tampering_and_unsafe_paths(): void
    {
        $work = sys_get_temp_dir().'/gavreka-offsite-'.bin2hex(random_bytes(6));
        mkdir($work, 0700);
        $restores = storage_path('app/private/offsite-restores');
        $before = is_dir($restores) ? File::directories($restores) : [];
        config(['gavreka.backup.offsite' => [
            'endpoint' => 'https://acct123.r2.cloudflarestorage.com', 'bucket' => 'core-backups', 'prefix' => 'prod',
            'access_key_id' => 'KEY', 'secret_access_key' => 'SECRET', 'encryption_key' => 'vault-passphrase',
        ]]);

        $archive = function (string $name, array $files, array $hashes) use ($work): string {
            $zip = new ZipArchive;
            $zip->open($work.'/plain.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip->addFromString('manifest.json', json_encode(['version' => 1, 'files' => $hashes]));
            foreach ($files as $path => $content) {
                $zip->addFromString($path, $content);
            }
            $zip->close();
            app(OffsiteBackupReplicator::class)->encryptFile($work.'/plain.zip', $work.'/'.$name.'.zip.enc', 'vault-passphrase');

            return $work.'/'.$name.'.zip.enc';
        };

        try {
            $files = ['database.sqlite' => 'db-content', 'media/images/a.jpg' => 'image'];
            $hashes = array_map(fn (string $c): string => hash('sha256', $c), $files) + ['recovery.json' => 'x', '.env' => 'y'];
            $good = $archive('20261228-020000-good0001', $files, $hashes);

            // Downloaded from the bucket with a signed request.
            Http::fake(fn ($request) => $request->method() === 'GET' && $request->hasHeader('Authorization')
                && str_ends_with($request->url(), '/core-backups/prod/20261228-020000-good0001.zip.enc')
                    ? Http::response(file_get_contents($good)) : Http::response('', 404));
            $result = app(OffsiteBackupReplicator::class)->restoreArchive('prod/20261228-020000-good0001.zip.enc');

            $this->assertSame(2, $result['files_checked']);
            $this->assertSame(['recovery.json', '.env'], $result['skipped']);
            $this->assertStringStartsWith($restores.'/', $result['directory']);
            $this->assertSame('db-content', file_get_contents($result['directory'].'/database.sqlite'));
            $this->assertSame('image', file_get_contents($result['directory'].'/media/images/a.jpg'));
            $this->assertSame('0700', substr(sprintf('%o', fileperms($result['directory'])), -4));
            $this->assertDirectoryDoesNotExist($result['directory'].'/.work');

            // Local file through the command.
            $this->artisan('gavreka:offsite-restore', ['source' => $good])->assertSuccessful();

            $afterGood = count(File::directories($restores));
            $altered = $archive('altered', ['database.sqlite' => 'changed'], ['database.sqlite' => $hashes['database.sqlite']]);
            $escaping = $archive('escaping', ['../evil.txt' => 'x'], ['../evil.txt' => hash('sha256', 'x')]);
            $missing = $archive('missing', [], ['database.sqlite' => 'x']);
            foreach ([$altered, $escaping, $missing, 'prod/unknown.zip.enc', $work.'/plain.zip'] as $bad) {
                $this->artisan('core:offsite-restore', ['source' => $bad])->assertFailed();
            }
            config(['gavreka.backup.offsite.encryption_key' => 'wrong']);
            $this->artisan('core:offsite-restore', ['source' => $good])->assertFailed();

            $this->assertCount($afterGood, File::directories($restores), 'Failed restores must not leave files behind.');
            $this->assertFileDoesNotExist($restores.'/evil.txt');
        } finally {
            File::deleteDirectory($work);
            foreach (array_diff(is_dir($restores) ? File::directories($restores) : [], $before) as $created) {
                File::deleteDirectory($created);
            }
        }
    }
}
