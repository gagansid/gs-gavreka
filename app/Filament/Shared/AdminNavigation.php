<?php

namespace App\Filament\Shared;

use App\Filament\Pages\Operations;
use App\Filament\Pages\PermissionMatrix;
use App\Filament\Pages\ScheduledContent;
use App\Filament\Pages\SiteSettings;
use App\Filament\Resources\ActivityResource;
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
use App\Filament\Resources\MailSenderAccountResource;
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
use App\Filament\Resources\QueueChannelResource;
use App\Filament\Resources\QueueJobRunResource;
use App\Filament\Resources\RoleResource;
use App\Filament\Resources\SystemErrorLogResource;
use App\Filament\Resources\TagResource;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\WebsiteVisitResource;

/**
 * Satu sumber untuk grup dan urutan sidebar admin, supaya penempatan menu tidak tersebar di tiap resource/page.
 * Grup memakai kunci terjemahan sebagai label; urutan di dalam grup berjarak 10 agar mudah disisipi menu baru.
 */
final class AdminNavigation
{
    public const CONTENT = 'admin.content';

    public const TAXONOMY = 'ui.taxonomy';

    public const CLIENT_PROJECTS = 'admin.client_projects';

    public const ENGAGEMENT = 'admin.nav_engagement';

    public const ACCESS = 'admin.nav_access';

    public const MASTER = 'admin.master';

    public const SYSTEM = 'ui.system';

    /** Urutan grup di sidebar: pekerjaan harian di atas, konfigurasi dan teknis di bawah. */
    public const GROUPS = [self::CONTENT, self::TAXONOMY, self::CLIENT_PROJECTS, self::ENGAGEMENT, self::ACCESS, self::MASTER, self::SYSTEM];

    /** @var array<class-string, array{0: string, 1: int}> */
    private const ITEMS = [
        // Konten: karya yang diterbitkan, jadwalnya, lalu aset dan struktur situs.
        PostResource::class => [self::CONTENT, 10],
        PostTranslationResource::class => [self::CONTENT, 11],
        ProjectResource::class => [self::CONTENT, 20],
        ProjectTranslationResource::class => [self::CONTENT, 21],
        PageResource::class => [self::CONTENT, 30],
        PageTranslationResource::class => [self::CONTENT, 31],
        ScheduledContent::class => [self::CONTENT, 40],
        MediaResource::class => [self::CONTENT, 50],
        NavigationItemResource::class => [self::CONTENT, 60],

        CategoryResource::class => [self::TAXONOMY, 10],
        TagResource::class => [self::TAXONOMY, 20],

        // Proyek klien mengikuti alur kerja: proyek → buyer → undangan → tagihan → review.
        ClientProjectResource::class => [self::CLIENT_PROJECTS, 10],
        BuyerProfileResource::class => [self::CLIENT_PROJECTS, 20],
        ClientInvitationResource::class => [self::CLIENT_PROJECTS, 30],
        ClientPaymentTermResource::class => [self::CLIENT_PROJECTS, 40],
        ClientProjectReviewResource::class => [self::CLIENT_PROJECTS, 50],

        ContactMessageResource::class => [self::ENGAGEMENT, 10],
        WebsiteVisitResource::class => [self::ENGAGEMENT, 20],

        UserResource::class => [self::ACCESS, 10],
        RoleResource::class => [self::ACCESS, 20],
        PermissionMatrix::class => [self::ACCESS, 30],

        // Master status dikelompokkan per domain; transisi tepat setelah status yang diaturnya.
        PublicationStatusResource::class => [self::MASTER, 10],
        PublicationStatusTransitionResource::class => [self::MASTER, 20],
        ProjectStatusResource::class => [self::MASTER, 30],
        ContactStatusResource::class => [self::MASTER, 40],
        ClientProjectStatusResource::class => [self::MASTER, 50],
        ClientProjectStatusTransitionResource::class => [self::MASTER, 60],
        ClientPaymentStatusResource::class => [self::MASTER, 70],
        QueueChannelResource::class => [self::MASTER, 80],

        // Sistem: konfigurasi lebih dulu, lalu pemantauan dan jejak audit.
        SiteSettings::class => [self::SYSTEM, 10],
        MailSenderAccountResource::class => [self::SYSTEM, 15],
        PaymentGatewayResource::class => [self::SYSTEM, 20],
        Operations::class => [self::SYSTEM, 30],
        QueueJobRunResource::class => [self::SYSTEM, 35],
        SystemErrorLogResource::class => [self::SYSTEM, 40],
        ActivityResource::class => [self::SYSTEM, 50],
    ];

    public static function has(string $class): bool
    {
        return isset(self::ITEMS[$class])
            || (method_exists($class, 'adminNavigationGroupKey') && $class::adminNavigationGroupKey() !== null);
    }

    public static function group(string $class): string
    {
        $custom = method_exists($class, 'adminNavigationGroupKey') ? $class::adminNavigationGroupKey() : null;

        return __($custom ?? self::ITEMS[$class][0] ?? self::SYSTEM);
    }

    public static function sort(string $class): int
    {
        $custom = method_exists($class, 'adminNavigationSort') ? $class::adminNavigationSort() : null;

        return $custom ?? self::ITEMS[$class][1] ?? 999;
    }
}
