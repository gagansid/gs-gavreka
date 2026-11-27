<?php

namespace Tests\Feature;

use App\Filament\Pages\SiteSettings as SiteSettingsPage;
use App\Filament\Resources\SystemErrorLogHandlers\ListRecords as ErrorLogList;
use App\Filament\Resources\SystemErrorLogHandlers\ViewRecord as ErrorLogView;
use App\Filament\Resources\SystemErrorLogResource;
use App\Mail\SystemErrorAlertMail;
use App\Models\Activity;
use App\Models\ErrorSeverity;
use App\Models\ErrorStatus;
use App\Models\Role;
use App\Models\SystemErrorLog;
use App\Models\SystemErrorOccurrence;
use App\Models\User;
use App\Services\AuditPresentation;
use App\Services\DashboardMetrics;
use App\Services\ErrorTracking\ErrorAdvisor;
use App\Services\ErrorTracking\ErrorRecorder;
use App\Services\ErrorTracking\ErrorSanitizer;
use App\Services\ErrorTracking\ErrorWorkflowService;
use App\Services\OperationalHealth;
use App\Services\SiteSettings;
use App\Services\UserReferences;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\ViteManifestNotFoundException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Tests\TestCase;

class SystemErrorLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        ErrorRecorder::resetGuards();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function actingAsRole(string $role = 'Owner'): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    /** Create exceptions originating from the same source file & line to mirror real production call sites. */
    private function runtimeError(string $message): \RuntimeException
    {
        return new \RuntimeException($message);
    }

    public function test_capture_deduplicates_recurring_errors_and_avoids_activity_log_spam(): void
    {
        $recorder = app(ErrorRecorder::class);
        $auditBefore = Activity::count();

        $first = $recorder->captureThrowable($this->runtimeError('Failed loading invoice 11111111-1111-4111-8111-111111111111 at 2026-11-27T10:00:00Z'));
        $second = $recorder->captureThrowable($this->runtimeError('Failed loading invoice 22222222-2222-4222-8222-222222222222 at 2026-11-27T10:05:00Z'));

        $this->assertNotNull($first);
        $this->assertNotNull($second);
        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, SystemErrorLog::count());
        $this->assertSame(2, $first->fresh()->occurrence_count);
        $this->assertSame(2, SystemErrorOccurrence::where('system_error_log_id', $first->id)->count());
        $this->assertStringStartsWith('ERR-', $first->reference_code);
        $this->assertSame(ErrorStatus::CODE_OPEN, $first->status->code);
        $this->assertSame($auditBefore, Activity::count(), 'Automatic error capture must not spam activity_log');
    }

    public function test_reportable_and_message_logged_do_not_double_record_same_exception(): void
    {
        $exception = new \RuntimeException('Single unhandled runtime failure');

        report($exception);

        $this->assertSame(1, SystemErrorLog::count());
        $this->assertSame(1, SystemErrorLog::first()->occurrence_count);

        Log::warning('Standalone operational warning without exception');
        $this->assertSame(2, SystemErrorLog::count());
        $warnLog = SystemErrorLog::where('exception_class', 'Log:Warning')->firstOrFail();
        $this->assertSame(ErrorSeverity::CODE_WARNING, $warnLog->severity->code);
    }

    public function test_error_thrown_out_of_rolled_back_transaction_is_still_recorded(): void
    {
        try {
            DB::transaction(function (): void {
                throw new \RuntimeException('Transaction aborted failure');
            });
        } catch (\RuntimeException $e) {
            report($e);
        }

        $this->assertDatabaseHas('system_error_logs', [
            'exception_class' => \RuntimeException::class,
        ]);
        $this->assertStringContainsString('Transaction aborted failure', SystemErrorLog::firstOrFail()->message);
    }

    public function test_recorder_is_failsafe_when_database_tables_unavailable_and_public_error_stays_safe(): void
    {
        Schema::drop('system_error_occurrences');
        Schema::drop('system_error_logs');

        $result = app(ErrorRecorder::class)->captureThrowable(new \RuntimeException('Secret DB failure password=supersecret'));
        $this->assertNull($result);

        $response = $this->get('/id/halaman-tidak-ada-uji-failsafe');
        $response->assertNotFound();
        $response->assertDontSee('supersecret');
        $response->assertDontSee('Stack trace');
    }

    public function test_sanitizer_redacts_secrets_across_message_url_headers_payload_and_encrypts_ip(): void
    {
        $request = Request::create(
            '/admin/payment-gateways?token=RAW_QUERY_TOKEN&signature=SIG999&page=2',
            'POST',
            [
                'password' => 'UltraSecretPass123!',
                'turnstile_secret_key' => 'CF-SECRET-XYZ',
                'production_server_key' => 'MID-PROD-SECRET-999',
                'smtp_password' => 'SMTP-PASS-777',
                'safe_field' => 'VisibleValue',
            ],
            [],
            [],
            [
                'REMOTE_ADDR' => '203.0.113.42',
                'HTTP_AUTHORIZATION' => 'Bearer VERY_SECRET_BEARER_TOKEN',
                'HTTP_COOKIE' => 'gavreka_session=SECRET_COOKIE_VAL',
                'HTTP_USER_AGENT' => 'Mozilla/5.0 TestBrowser',
            ]
        );

        $exception = new \RuntimeException(
            'Failed connecting mysql://admin:DB_PASS_123@db.internal:3306 with Authorization: Bearer INLINE_TOKEN_ABC and smtp_password=MAIL_SECRET'
        );

        $log = app(ErrorRecorder::class)->captureThrowable($exception, ['api_key' => 'RAW_API_KEY'], 'admin', true, $request);
        $this->assertNotNull($log);

        $rawDbRow = DB::table('system_error_logs')->where('id', $log->id)->first();
        $rawSerialized = json_encode($rawDbRow);

        foreach ([
            'RAW_QUERY_TOKEN',
            'SIG999',
            'UltraSecretPass123!',
            'CF-SECRET-XYZ',
            'MID-PROD-SECRET-999',
            'SMTP-PASS-777',
            'VERY_SECRET_BEARER_TOKEN',
            'SECRET_COOKIE_VAL',
            'DB_PASS_123',
            'INLINE_TOKEN_ABC',
            'MAIL_SECRET',
            'RAW_API_KEY',
            '203.0.113.42',
        ] as $secret) {
            $this->assertStringNotContainsString($secret, $rawSerialized, "Secret leaked into DB row: {$secret}");
        }

        $this->assertStringContainsString(ErrorSanitizer::REDACTED, $log->message);
        $this->assertStringContainsString('VisibleValue', json_encode($log->context));
        $this->assertSame('203.0.113.42', $log->fresh()->ip_address);
        $this->assertSame(ErrorSanitizer::hashIp('203.0.113.42'), $log->ip_hash);
    }

    public function test_core_error_severities_and_statuses_are_protected_from_mutation_and_deletion(): void
    {
        $open = ErrorStatus::where('code', ErrorStatus::CODE_OPEN)->firstOrFail();
        $critical = ErrorSeverity::where('code', ErrorSeverity::CODE_CRITICAL)->firstOrFail();

        try {
            $open->update(['code' => 'changed_open']);
            $this->fail('Core error status code change should fail');
        } catch (ValidationException) {
            $this->assertSame(ErrorStatus::CODE_OPEN, $open->fresh()->code);
        }

        try {
            $open->update(['is_active' => false]);
            $this->fail('Core error status deactivation should fail');
        } catch (ValidationException) {
            $this->assertTrue($open->fresh()->is_active);
        }

        try {
            $open->delete();
            $this->fail('Core error status deletion should fail');
        } catch (ValidationException) {
            $this->assertNotSoftDeleted($open);
        }

        try {
            $critical->update(['code' => 'renamed_crit']);
            $this->fail('Core error severity code change should fail');
        } catch (ValidationException) {
            $this->assertSame(ErrorSeverity::CODE_CRITICAL, $critical->fresh()->code);
        }

        try {
            $critical->delete();
            $this->fail('Core error severity deletion should fail');
        } catch (ValidationException) {
            $this->assertNotSoftDeleted($critical);
        }
    }

    public function test_workflow_transitions_audit_and_auto_reopen_on_regression(): void
    {
        $owner = $this->actingAsRole('Owner');
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        $recorder = app(ErrorRecorder::class);
        $workflow = app(ErrorWorkflowService::class);

        $log = $recorder->captureThrowable($this->runtimeError('Checkout callback timeout on gateway'), [], 'payment', true);
        $this->assertNotNull($log);
        $this->assertSame(ErrorStatus::CODE_OPEN, $log->status->code);
        $this->assertSame(ErrorSeverity::CODE_CRITICAL, $log->severity->code);

        // Investigate & assign PIC.
        $log = $workflow->investigate($log, $owner, $admin->id, 'Checking Midtrans timeout');
        $this->assertSame(ErrorStatus::CODE_INVESTIGATING, $log->status->code);
        $this->assertSame($admin->id, $log->assigned_to);

        // Resolve.
        $log = $workflow->resolve($log, $owner, 'Increased HTTP timeout and fixed retry logic.');
        $this->assertSame(ErrorStatus::CODE_RESOLVED, $log->status->code);
        $this->assertSame($owner->id, $log->resolved_by);
        $this->assertNotNull($log->resolved_at);
        $this->assertFalse($log->is_regressed);

        // Audit presentation maps status and user IDs cleanly.
        $auditEntry = Activity::where('subject_id', $log->id)->where('event', 'updated')->latest('created_at')->firstOrFail();
        $presented = AuditPresentation::present($auditEntry);
        $rows = collect($presented['rows'])->keyBy('key');
        $this->assertSame('reference', $rows['error_status_id']['after']['kind']);

        // Regression: same error happens again after resolution → automatically reopens!
        $regressed = $recorder->captureThrowable($this->runtimeError('Checkout callback timeout on gateway'), [], 'payment', true);
        $this->assertSame($log->id, $regressed->id);
        $regressed->refresh();
        $this->assertSame(ErrorStatus::CODE_OPEN, $regressed->status->code);
        $this->assertTrue($regressed->is_regressed);
        $this->assertSame(1, $regressed->reopened_count);
        $this->assertNotNull($regressed->reopened_at);
        $this->assertNull($regressed->resolved_at);
        $this->assertDatabaseHas('activity_log', [
            'subject_id' => $log->id,
            'event' => 'error_reopened_on_recurrence',
        ]);
    }

    public function test_rbac_enforcement_across_owner_admin_view_only_and_unauthorized_roles(): void
    {
        $log = app(ErrorRecorder::class)->captureThrowable(new \RuntimeException('RBAC test error'), [], 'admin', true);
        $this->assertNotNull($log);

        // Buyer / Editor / Project Developer have no access.
        foreach (['Editor', 'Project Developer', 'Buyer'] as $roleName) {
            $user = $this->actingAsRole($roleName);
            $this->assertFalse($user->can('viewAny', SystemErrorLog::class), "{$roleName} must not view error logs");
            if ($roleName !== 'Buyer') {
                $this->get(SystemErrorLogResource::getUrl('index'))->assertForbidden();
                $this->get(SystemErrorLogResource::getUrl('view', ['record' => $log]))->assertForbidden();
            }
        }

        // View-only user can view, but server blocks update/resolve/delete.
        $viewerRole = Role::create(['name' => 'Error Viewer', 'guard_name' => 'web']);
        $viewerRole->syncPermissions(['dashboard.access', 'error_logs.view']);
        $viewer = User::factory()->create();
        $viewer->assignRole($viewerRole);
        $this->actingAs($viewer);

        $this->get(SystemErrorLogResource::getUrl('index'))->assertOk();
        $this->get(SystemErrorLogResource::getUrl('view', ['record' => $log]))->assertOk();

        try {
            app(ErrorWorkflowService::class)->resolve($log, $viewer, 'Unauthorized resolve');
            $this->fail('View-only user must not resolve error log');
        } catch (AuthorizationException) {
            $this->assertSame(ErrorStatus::CODE_OPEN, $log->fresh()->status->code);
        }

        // Admin can update, resolve, soft-delete, restore, but NOT force_delete.
        $admin = $this->actingAsRole('Admin');
        $this->assertTrue($admin->can('resolve', $log));
        $this->assertTrue($admin->can('delete', $log));
        $log->delete();
        $this->assertTrue($admin->can('restore', $log));
        $this->assertFalse($admin->can('forceDelete', $log));

        // Owner CAN force_delete trashed error logs (via permission, not bypass).
        $owner = $this->actingAsRole('Owner');
        $this->assertTrue($owner->can('forceDelete', $log));
    }

    public function test_error_advisor_diagnoses_all_major_rules_bilingually(): void
    {
        $advisor = app(ErrorAdvisor::class);

        $cases = [
            'db.table_missing' => [
                'exception_class' => QueryException::class,
                'message' => 'SQLSTATE[HY000]: General error: 1 no such table: demo_items',
                'category' => 'database',
            ],
            'db.locked' => [
                'exception_class' => QueryException::class,
                'message' => 'SQLSTATE[HY000]: General error: 5 database is locked',
                'category' => 'database',
            ],
            'db.constraint_unique' => [
                'exception_class' => QueryException::class,
                'message' => 'SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: post_translations.slug',
                'category' => 'database',
            ],
            'db.constraint_foreign' => [
                'exception_class' => QueryException::class,
                'message' => 'SQLSTATE[23000]: Integrity constraint violation: 19 FOREIGN KEY constraint failed',
                'category' => 'database',
            ],
            'db.connection_failed' => [
                'exception_class' => \PDOException::class,
                'message' => 'SQLSTATE[HY000] [14] unable to open database file',
                'category' => 'database',
            ],
            'security.decrypt_or_key' => [
                'exception_class' => DecryptException::class,
                'message' => 'The MAC is invalid.',
                'category' => 'auth',
            ],
            'assets.vite_manifest' => [
                'exception_class' => ViteManifestNotFoundException::class,
                'message' => 'Vite manifest not found at: public/build/manifest.json',
                'category' => 'view',
            ],
            'mail.smtp_transport' => [
                'exception_class' => TransportException::class,
                'message' => 'Failed to authenticate on SMTP server with username',
                'category' => 'mail',
            ],
            'payment.gateway_or_webhook' => [
                'exception_class' => \RuntimeException::class,
                'message' => 'Midtrans webhook signature verification failed',
                'source' => 'webhook',
                'category' => 'payment',
            ],
            'storage.permission_or_missing' => [
                'exception_class' => \ErrorException::class,
                'message' => 'file_put_contents(storage/app/private/client-projects/a.pdf): Permission denied',
                'category' => 'storage',
            ],
            'http.csrf_mismatch' => [
                'exception_class' => TokenMismatchException::class,
                'message' => 'CSRF token mismatch.',
                'http_status' => 419,
                'category' => 'auth',
            ],
            'http.forbidden' => [
                'exception_class' => AuthorizationException::class,
                'message' => 'This action is unauthorized.',
                'http_status' => 403,
                'category' => 'auth',
            ],
            'http.rate_limited' => [
                'exception_class' => ThrottleRequestsException::class,
                'message' => 'Too Many Attempts.',
                'http_status' => 429,
                'category' => 'http',
            ],
            'http.route_or_method' => [
                'exception_class' => RouteNotFoundException::class,
                'message' => 'Route [missing.route] not defined.',
                'category' => 'http',
            ],
            'external.http_timeout' => [
                'exception_class' => ConnectionException::class,
                'message' => 'cURL error 28: Operation timed out after 10000 milliseconds',
                'category' => 'external',
            ],
            'php.runtime_or_memory' => [
                'exception_class' => \TypeError::class,
                'message' => 'Argument #1 must be of type string, null given',
                'category' => 'runtime',
            ],
            'generic.triage' => [
                'exception_class' => \RuntimeException::class,
                'message' => 'Unexpected business state xyz',
                'category' => 'unknown',
            ],
        ];

        $owner = $this->actingAsRole('Owner');

        foreach ($cases as $expectedRule => $facts) {
            $diagnosed = $advisor->diagnose($facts);
            $this->assertSame($expectedRule, $diagnosed['rule'], "Failed matching rule {$expectedRule}");

            $log = new SystemErrorLog([
                'exception_class' => $facts['exception_class'],
                'message' => $facts['message'],
                'http_status' => $facts['http_status'] ?? null,
                'source' => $facts['source'] ?? 'system',
                'category' => $facts['category'] ?? 'unknown',
                'file_path' => 'app/Services/Example.php',
                'file_line' => 42,
                'suggestion_rule' => $diagnosed['rule'],
                'suggestion_confidence' => $diagnosed['confidence'],
                'suggestion_params' => $diagnosed['params'],
            ]);

            foreach (['id', 'en'] as $locale) {
                $suggestion = $advisor->present($log, $locale);
                $this->assertSame($expectedRule, $suggestion->ruleCode);
                $this->assertNotEmpty($suggestion->title, "Empty title for {$expectedRule} ({$locale})");
                $this->assertNotEmpty($suggestion->probableCause, "Empty cause for {$expectedRule} ({$locale})");
                $this->assertNotEmpty($suggestion->steps, "Empty steps for {$expectedRule} ({$locale})");
                $this->assertNotEmpty($suggestion->verification, "Empty verification for {$expectedRule} ({$locale})");
            }
        }
    }

    public function test_filament_list_view_navigation_badge_and_modal_actions_work(): void
    {
        $owner = $this->actingAsRole('Owner');

        $this->assertNull(SystemErrorLogResource::getNavigationBadge());

        $warnLog = app(ErrorRecorder::class)->captureLog('warning', 'Warning level issue');
        $this->assertSame('1', SystemErrorLogResource::getNavigationBadge());
        $this->assertSame('warning', SystemErrorLogResource::getNavigationBadgeColor());

        $criticalLog = app(ErrorRecorder::class)->captureThrowable(
            new \RuntimeException('SQLSTATE[HY000]: General error: 5 database is locked'),
            [],
            'admin',
            true
        );

        $this->assertSame('2', SystemErrorLogResource::getNavigationBadge());
        $this->assertSame('danger', SystemErrorLogResource::getNavigationBadgeColor());

        // List page renders standard breadcrumb header (hiding redundant desktop H1), KPIs, search, and records.
        $this->get(SystemErrorLogResource::getUrl('index'))
            ->assertOk()
            ->assertSee('fi-header-has-breadcrumbs', false);

        Livewire::test(ErrorLogList::class)
            ->assertCanSeeTableRecords([$warnLog, $criticalLog])
            ->mountAction(TestAction::make('resolveError')->table($warnLog))
            ->assertSeeHtml('fi-color-primary')
            ->assertDontSeeHtml('type="submit" class="fi-color fi-color-success')
            ->unmountAction()
            ->searchTable($criticalLog->reference_code)
            ->assertCanSeeTableRecords([$criticalLog])
            ->assertCanNotSeeTableRecords([$warnLog]);

        // Detail page renders suggested fix, message, and occurrences, with compact header actions and workflow modals.
        $viewHtml = $this->get(SystemErrorLogResource::getUrl('view', ['record' => $criticalLog]))
            ->assertOk()
            ->assertSee($criticalLog->reference_code)
            ->assertSee(__('error_logs.suggestion_heading'))
            ->assertSee('db.locked')
            ->assertSee(__('error_logs.actions.more'))
            ->assertDontSee(__('error_logs.actions.back_to_list'))
            ->getContent();
        $this->assertStringContainsString('gv-err-advisor', $viewHtml);
        $this->assertStringContainsString('gv-err-header-actions', $viewHtml);

        Livewire::test(ErrorLogView::class, ['record' => $criticalLog->getRouteKey()])
            ->callAction(TestAction::make('assignPic'), ['assigned_to' => $owner->id])
            ->assertHasNoActionErrors()
            ->callAction(TestAction::make('investigateError'), ['assigned_to' => $owner->id, 'resolution_notes' => 'Checking SQLite lock'])
            ->assertHasNoActionErrors()
            ->callAction(TestAction::make('resolveError'), ['resolution_notes' => 'Resolved via WAL busy_timeout'])
            ->assertHasNoActionErrors();

        $criticalLog->refresh();
        $this->assertSame(ErrorStatus::CODE_RESOLVED, $criticalLog->status->code);
        $this->assertSame($owner->id, $criticalLog->assigned_to);
        $this->assertSame($owner->id, $criticalLog->resolved_by);
        $this->assertSame('Resolved via WAL busy_timeout', $criticalLog->resolution_notes);
        $this->assertSame('1', SystemErrorLogResource::getNavigationBadge());
        $this->assertSame('warning', SystemErrorLogResource::getNavigationBadgeColor());
    }

    public function test_critical_error_notifies_admins_with_cooldown_and_optional_email_alert(): void
    {
        Mail::fake();
        $owner = User::factory()->create(['locale' => 'id']);
        $owner->assignRole('Owner');
        $editor = User::factory()->create(['locale' => 'id']);
        $editor->assignRole('Editor');

        // Configure SMTP + enable optional email alert.
        app(SiteSettings::class)->put('smtp_host', 'smtp.example.test', 'email');
        app(SiteSettings::class)->put('smtp_port', 587, 'email');
        app(SiteSettings::class)->put('error_log_email_alert', true, 'general');

        $recorder = app(ErrorRecorder::class);
        $log = $recorder->captureThrowable($this->runtimeError('Fatal payment outage secret=DO_NOT_MAIL'), [], 'payment', true);
        $this->assertNotNull($log);

        $this->assertSame(1, $owner->fresh()->notifications()->count());
        $this->assertSame(0, $editor->fresh()->notifications()->count());

        Mail::assertSent(SystemErrorAlertMail::class, function (SystemErrorAlertMail $mail) use ($owner): bool {
            $html = $mail->render();

            return $mail->hasTo($owner->email)
                && ! str_contains($html, 'DO_NOT_MAIL')
                && ! str_contains($html, 'Stack trace');
        });

        // Second occurrence within cooldown window should not spam notifications.
        $recorder->captureThrowable($this->runtimeError('Fatal payment outage secret=DO_NOT_MAIL'), [], 'payment', true);
        $this->assertSame(1, $owner->fresh()->notifications()->count());
    }

    public function test_operational_health_dashboard_metrics_user_references_and_retention_cli(): void
    {
        $owner = $this->actingAsRole('Owner');
        $pic = User::factory()->create();
        $pic->assignRole('Admin');
        $affectedUser = User::factory()->create();

        // Health is OK with zero unresolved errors.
        $cleanHealth = app(OperationalHealth::class)->report();
        $this->assertSame('ok', $cleanHealth['checks']['error_logs']['status']);

        // Capture a warning → health becomes warn.
        $warn = app(ErrorRecorder::class)->captureLog('warning', 'Slow query warning');
        $this->assertSame('warn', app(OperationalHealth::class)->report()['checks']['error_logs']['status']);

        // Capture an emergency → health becomes fail.
        $emergency = app(ErrorRecorder::class)->captureThrowable(
            new \RuntimeException('Allowed memory size of 134217728 bytes exhausted'),
            [],
            'admin',
            true
        );
        $this->assertSame('fail', app(OperationalHealth::class)->report()['checks']['error_logs']['status']);

        // Dashboard metrics scoped by error_logs.view.
        $metrics = DashboardMetrics::make(30)->errorLogs();
        $this->assertNotNull($metrics);
        $this->assertSame(2, $metrics['unresolved']);
        $this->assertSame(1, $metrics['high_impact']);

        // UserReferences protects PIC (assigned_to/resolved_by), NOT merely affected user_id.
        $warn->forceFill(['user_id' => $affectedUser->id])->saveQuietly();
        $this->assertNotContains('error_log_assignments', UserReferences::for($affectedUser));

        app(ErrorWorkflowService::class)->assign($warn, $owner, $pic->id);
        $this->assertContains('error_log_assignments', UserReferences::for($pic));

        // Retention CLI: dry-run preview vs --force (protects open logs unless --include-open).
        app(SiteSettings::class)->put('error_log_retention_days', 30, 'general');
        app(ErrorWorkflowService::class)->resolve($warn, $owner, 'Fixed');
        $warn->forceFill(['last_occurred_at' => now('UTC')->subDays(45)])->saveQuietly();
        $emergency->forceFill(['last_occurred_at' => now('UTC')->subDays(45)])->saveQuietly();

        // Dry run keeps both records.
        $this->artisan('gavreka:prune-error-logs')->assertSuccessful();
        $this->assertSame(2, SystemErrorLog::withTrashed()->count());

        // --force deletes only resolved old log, keeps open emergency log.
        $this->artisan('gavreka:prune-error-logs', ['--force' => true])->assertSuccessful();
        $this->assertNull(SystemErrorLog::withTrashed()->find($warn->id));
        $this->assertNotNull(SystemErrorLog::withTrashed()->find($emergency->id));
        $this->assertDatabaseHas('activity_log', ['event' => 'error_logs_pruned']);

        // --force --include-open deletes the old open log too.
        $this->artisan('gavreka:prune-error-logs', ['--force' => true, '--include-open' => true])->assertSuccessful();
        $this->assertSame(0, SystemErrorLog::withTrashed()->count());
    }

    public function test_404_capture_setting_and_validation_noise_filtering(): void
    {
        $owner = $this->actingAsRole('Owner');
        $recorder = app(ErrorRecorder::class);

        // ValidationException and 404 are ignored by default (K1).
        $this->assertNull($recorder->captureThrowable(ValidationException::withMessages(['email' => 'Invalid'])));
        $this->assertNull($recorder->captureThrowable(new NotFoundHttpException('Not Found')));
        $this->assertSame(0, SystemErrorLog::count());

        // Enabling error_log_capture_404 via SiteSettings starts capturing 404 as Notice.
        Livewire::test(SiteSettingsPage::class)
            ->fillForm([
                'site_name' => 'Gavreka',
                'error_log_retention_days' => 60,
                'error_log_capture_404' => true,
                'error_log_email_alert' => false,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(60, (int) app(SiteSettings::class)->get('error_log_retention_days'));
        $this->assertTrue((bool) app(SiteSettings::class)->get('error_log_capture_404'));

        $notFoundLog = $recorder->captureThrowable(new NotFoundHttpException('Missing page /id/broken'));
        $this->assertNotNull($notFoundLog);
        $this->assertSame(ErrorSeverity::CODE_NOTICE, $notFoundLog->severity->code);
    }
}
