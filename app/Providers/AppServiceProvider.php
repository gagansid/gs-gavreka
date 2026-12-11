<?php

namespace App\Providers;

use App\Filament\Shared\AdminDefaults;
use App\Filament\Shared\Icons;
use App\Listeners\AuthSecuritySubscriber;
use App\Models\BusinessModel;
use App\Models\BuyerProfile;
use App\Models\ClientInvitation;
use App\Models\ClientPaymentTerm;
use App\Models\ClientProject;
use App\Models\ClientProjectReview;
use App\Models\ContactMessage;
use App\Models\MailSenderAccount;
use App\Models\PageTranslation;
use App\Models\PaymentGateway;
use App\Models\PostTranslation;
use App\Models\ProjectTranslation;
use App\Models\QueueChannel;
use App\Models\QueueJobRun;
use App\Models\SystemErrorLog;
use App\Models\WebsiteVisit;
use App\Observers\ContactMessageObserver;
use App\Observers\PublishingObserver;
use App\Policies\BuyerProfilePolicy;
use App\Policies\ClientInvitationPolicy;
use App\Policies\ClientPaymentTermPolicy;
use App\Policies\ClientProjectPolicy;
use App\Policies\ClientProjectReviewPolicy;
use App\Policies\MailSenderAccountPolicy;
use App\Policies\PaymentGatewayPolicy;
use App\Policies\QueueChannelPolicy;
use App\Policies\QueueJobRunPolicy;
use App\Policies\RecordPolicy;
use App\Policies\SystemErrorLogPolicy;
use App\Policies\WebsiteVisitPolicy;
use App\Services\Analytics\VisitRecorder;
use App\Services\ErrorTracking\ErrorAdvisor;
use App\Services\ErrorTracking\ErrorRecorder;
use App\Services\MailRuntimeConfig;
use App\Services\NavigationMenu;
use App\Services\Queue\QueueTracker;
use App\Services\SiteSettings;
use Filament\Support\Facades\FilamentIcon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One settings service per application/request so table and value lookups are memoized.
        $this->app->scoped(SiteSettings::class);
        $this->app->scoped(NavigationMenu::class);
        $this->app->singleton(ErrorAdvisor::class);
    }

    public function boot(): void
    {
        $trustedProxies = config('gavreka.trusted_proxies');
        if ($trustedProxies !== null && $trustedProxies !== []) {
            TrustProxies::at($trustedProxies);
        }

        if (! $this->app->runningUnitTests() && ($this->app->isProduction() || str_starts_with((string) config('app.url'), 'https://'))) {
            URL::forceScheme('https');
        }

        Password::defaults(fn (): Password => Password::min(12)->letters()->numbers());

        // Lazily apply DB SMTP runtime configuration only when a request actually resolves MailManager.
        $this->app->beforeResolving('mail.manager', function (): void {
            if (MailRuntimeConfig::isCustomOverride()) {
                return;
            }
            try {
                MailRuntimeConfig::apply();
            } catch (\Throwable) {
                // Keep bootstrap resilient before migrations or during outages.
            }
        });

        FilamentIcon::register(Icons::aliases());
        AdminDefaults::apply();
        RateLimiter::for('search', fn (Request $request) => Limit::perMinute(30)->by('search:'.VisitRecorder::hash((string) $request->ip())));
        RateLimiter::for('contact', fn (Request $request) => [
            Limit::perMinute(5)->by('minute:'.VisitRecorder::hash((string) $request->ip())),
            Limit::perDay(20)->by('day:'.VisitRecorder::hash((string) $request->ip())),
        ]);
        RateLimiter::for('client-login', fn (Request $request) => Limit::perMinute(5)->by('client-login:'.VisitRecorder::hash((string) $request->ip())));
        RateLimiter::for('client-invite', fn (Request $request) => Limit::perMinute(20)->by('client-invite:'.VisitRecorder::hash((string) $request->ip())));
        RateLimiter::for('payment-webhook', fn (Request $request) => Limit::perMinute(120)->by('payment-webhook:'.VisitRecorder::hash((string) $request->ip()).':'.(string) $request->route('gateway')));
        ContactMessage::observe(ContactMessageObserver::class);
        Gate::policy(WebsiteVisit::class, WebsiteVisitPolicy::class);
        Gate::policy(SystemErrorLog::class, SystemErrorLogPolicy::class);
        Gate::policy(QueueJobRun::class, QueueJobRunPolicy::class);
        Gate::policy(QueueChannel::class, QueueChannelPolicy::class);
        Gate::policy(MailSenderAccount::class, MailSenderAccountPolicy::class);
        Gate::policy(BuyerProfile::class, BuyerProfilePolicy::class);
        Gate::policy(ClientInvitation::class, ClientInvitationPolicy::class);
        Gate::policy(ClientProject::class, ClientProjectPolicy::class);
        Gate::policy(ClientProjectReview::class, ClientProjectReviewPolicy::class);
        Gate::policy(PaymentGateway::class, PaymentGatewayPolicy::class);
        Gate::policy(ClientPaymentTerm::class, ClientPaymentTermPolicy::class);
        PostTranslation::observe(PublishingObserver::class);
        ProjectTranslation::observe(PublishingObserver::class);
        PageTranslation::observe(PublishingObserver::class);

        Event::listen(JobQueued::class, fn (JobQueued $event) => app(QueueTracker::class)->handleJobQueued($event));
        Event::listen(JobProcessing::class, fn (JobProcessing $event) => app(QueueTracker::class)->handleJobProcessing($event));
        Event::listen(JobProcessed::class, fn (JobProcessed $event) => app(QueueTracker::class)->handleJobProcessed($event));
        Event::listen(JobExceptionOccurred::class, fn (JobExceptionOccurred $event) => app(QueueTracker::class)->handleJobExceptionOccurred($event));
        Event::listen(JobFailed::class, fn (JobFailed $event) => app(QueueTracker::class)->handleJobFailed($event));
        Event::subscribe(AuthSecuritySubscriber::class);

        Event::listen(MessageLogged::class, function (MessageLogged $event): void {
            if (ErrorRecorder::isRecording()) {
                return;
            }
            if (! in_array(strtolower($event->level), ['warning', 'error', 'critical', 'alert', 'emergency'], true)) {
                return;
            }
            if (in_array($event->message, [
                'Audit retention applied',
                'Trash retention applied',
                'Error log retention applied',
                'Queue retention applied',
                'Technical log retention applied',
                'Operational checks require attention',
                'System error recorder fallback triggered',
                'Queue tracker fallback triggered',
            ], true)) {
                return;
            }
            app(ErrorRecorder::class)->captureLog($event->level, $event->message, $event->context);
        });

        foreach (['User', 'Post', 'PostTranslation', 'Project', 'ProjectTranslation', 'Category', 'Tag', 'PublicationStatus', 'ProjectStatus', 'ContactStatus', 'ErrorSeverity', 'ErrorStatus', 'QueueStatus', 'ClientInvitationStatus', 'ClientProjectStatus', 'ClientProjectStatusTransition', 'ClientMilestoneStatus', 'ClientPaymentStatus', 'NavigationItem', 'ContactReply', 'PublicationStatusTransition', 'Page', 'PageTranslation', 'Media', 'ContactMessage', 'Role', 'Permission', 'Setting', 'Activity'] as $model) {
            Gate::policy('App\\Models\\'.$model, RecordPolicy::class);
        }
        Gate::policy(BusinessModel::class, RecordPolicy::class);
    }
}
