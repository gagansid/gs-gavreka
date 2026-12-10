<?php

namespace App\Support;

use App\Filament\Pages\ScheduledContent;
use App\Filament\Resources\BuyerProfileResource;
use App\Filament\Resources\CategoryResource;
use App\Filament\Resources\ClientInvitationResource;
use App\Filament\Resources\ClientPaymentStatusResource;
use App\Filament\Resources\ClientPaymentTermResource;
use App\Filament\Resources\ClientProjectResource;
use App\Filament\Resources\ClientProjectReviewResource;
use App\Filament\Resources\ClientProjectStatusResource;
use App\Filament\Resources\ClientProjectStatusTransitionResource;
use App\Filament\Resources\ContactMessageResource;
use App\Filament\Resources\ContactStatusResource;
use App\Filament\Resources\MediaResource;
use App\Filament\Resources\NavigationItemResource;
use App\Filament\Resources\PageResource;
use App\Filament\Resources\PageTranslationResource;
use App\Filament\Resources\PaymentGatewayResource;
use App\Filament\Resources\PostResource;
use App\Filament\Resources\PostTranslationResource;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectStatusResource;
use App\Filament\Resources\ProjectTranslationResource;
use App\Filament\Resources\PublicationStatusResource;
use App\Filament\Resources\PublicationStatusTransitionResource;
use App\Filament\Resources\TagResource;
use App\Filament\Resources\WebsiteVisitResource;

/**
 * Evaluates modular domain feature flags (`config/platform.php`) so projects cloned
 * from this Core System can disable unused domain modules (CMS Website, Visitor Analytics,
 * Payment Engine, or Agency Client Projects) cleanly via environment variables.
 */
final class PlatformFeatures
{
    private const CMS_CLASSES = [
        PostResource::class,
        PostTranslationResource::class,
        ProjectResource::class,
        ProjectTranslationResource::class,
        PageResource::class,
        PageTranslationResource::class,
        ScheduledContent::class,
        MediaResource::class,
        NavigationItemResource::class,
        CategoryResource::class,
        TagResource::class,
        ContactMessageResource::class,
        ContactStatusResource::class,
        PublicationStatusResource::class,
        PublicationStatusTransitionResource::class,
        ProjectStatusResource::class,
    ];

    private const ANALYTICS_CLASSES = [
        WebsiteVisitResource::class,
    ];

    private const PAYMENT_CLASSES = [
        PaymentGatewayResource::class,
        ClientPaymentStatusResource::class,
    ];

    private const CLIENT_PROJECT_CLASSES = [
        ClientProjectResource::class,
        BuyerProfileResource::class,
        ClientInvitationResource::class,
        ClientPaymentTermResource::class,
        ClientProjectReviewResource::class,
        ClientProjectStatusResource::class,
        ClientProjectStatusTransitionResource::class,
    ];

    private const MODULE_MAP = [
        'posts' => 'cms_website',
        'projects' => 'cms_website',
        'pages' => 'cms_website',
        'publication' => 'cms_website',
        'media' => 'cms_website',
        'taxonomy' => 'cms_website',
        'messages' => 'cms_website',
        'analytics' => 'visitor_analytics',
        'client_portal' => 'client_projects',
        'client_projects' => 'client_projects',
        'client_progress' => 'client_projects',
        'buyers' => 'client_projects',
        'client_invitations' => 'client_projects',
        'client_payments' => 'client_projects',
        'client_reviews' => 'client_projects',
    ];

    public static function enabled(string $feature): bool
    {
        return (bool) config('platform.features.'.$feature, true);
    }

    public static function cmsWebsite(): bool
    {
        return self::enabled('cms_website');
    }

    public static function visitorAnalytics(): bool
    {
        return self::cmsWebsite() && self::enabled('visitor_analytics') && (bool) config('analytics.enabled', true);
    }

    public static function paymentEngine(): bool
    {
        return self::enabled('payment_engine');
    }

    public static function clientProjects(): bool
    {
        return self::enabled('client_projects');
    }

    public static function isAdminItemEnabled(string $class): bool
    {
        if (in_array($class, self::ANALYTICS_CLASSES, true)) {
            return self::visitorAnalytics();
        }
        if (in_array($class, self::CMS_CLASSES, true)) {
            return self::cmsWebsite();
        }
        if (in_array($class, self::CLIENT_PROJECT_CLASSES, true)) {
            if ($class === ClientPaymentTermResource::class && ! self::paymentEngine()) {
                return false;
            }

            return self::clientProjects();
        }
        if (in_array($class, self::PAYMENT_CLASSES, true)) {
            return self::paymentEngine();
        }

        return true;
    }

    public static function isPermissionModuleEnabled(string $module): bool
    {
        $feature = self::MODULE_MAP[$module] ?? null;
        if ($feature === null) {
            return true;
        }
        if ($module === 'client_payments') {
            return self::clientProjects() && self::paymentEngine();
        }
        if ($feature === 'visitor_analytics') {
            return self::visitorAnalytics();
        }

        return self::enabled($feature);
    }
}
