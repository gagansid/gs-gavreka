<?php

use App\Http\Controllers\Admin\VerifyEmailLinkController;
use App\Http\Controllers\Client\ClientInvitationController;
use App\Http\Controllers\ClientAttachmentController;
use App\Http\Controllers\DocumentVerificationController;
use App\Http\Controllers\PaymentDocumentController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\Website\DiscoveryController;
use App\Http\Controllers\Website\PreviewController;
use App\Http\Controllers\Website\SiteController;
use App\Http\Middleware\RequireConfiguredMfa;
use App\Http\Middleware\RequireVerifiedChannels;
use App\Support\Locales;
use App\Support\PlatformFeatures;
use App\Support\SurfaceDomains;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;

$publicDomain = SurfaceDomains::publicDomain();
$adminDomain = SurfaceDomains::adminDomain();
$clientDomain = SurfaceDomains::clientDomain();
$adminAuthSecurityMiddleware = [AuthenticateSession::class, RequireConfiguredMfa::class, RequireVerifiedChannels::class];

$registerAdminRoutes = function () use ($adminDomain, $adminAuthSecurityMiddleware): void {
    Route::get($adminDomain !== null ? '/verify-email/{token}' : '/admin/verify-email/{token}', VerifyEmailLinkController::class)
        ->middleware('throttle:20,1')
        ->name('admin.verify-email-link');

    Route::get($adminDomain !== null ? '/client-attachments/{attachment}' : '/admin/client-attachments/{attachment}', [ClientAttachmentController::class, 'show'])
        ->middleware($adminAuthSecurityMiddleware)
        ->name('admin.client-attachments.show');

    Route::get($adminDomain !== null ? '/client-payments/{term}/invoice' : '/admin/client-payments/{term}/invoice', [PaymentDocumentController::class, 'invoice'])
        ->middleware($adminAuthSecurityMiddleware)
        ->name('admin.client-payments.invoice');

    Route::get($adminDomain !== null ? '/client-payments/{term}/receipt' : '/admin/client-payments/{term}/receipt', [PaymentDocumentController::class, 'receipt'])
        ->middleware($adminAuthSecurityMiddleware)
        ->name('admin.client-payments.receipt');

    Route::get('/{locale}/preview/{kind}/{translation}', PreviewController::class)
        ->where(['locale' => Locales::pattern(), 'kind' => 'blog|projects|pages'])
        ->middleware($adminAuthSecurityMiddleware)
        ->name('editor.preview');

    if ($adminDomain !== null) {
        Route::get('/robots.txt', [DiscoveryController::class, 'disallowRobots']);
    }
};

if ($adminDomain !== null) {
    Route::domain($adminDomain)->group($registerAdminRoutes);
} else {
    $registerAdminRoutes();
}

$registerClientRoutes = function () use ($clientDomain): void {
    $invitePrefix = $clientDomain !== null ? '/invite/{token}' : '/client/invite/{token}';

    Route::get($invitePrefix, [ClientInvitationController::class, 'show'])
        ->middleware('throttle:client-invite')
        ->name('client.invite.show');

    Route::post($invitePrefix, [ClientInvitationController::class, 'accept'])
        ->middleware('throttle:client-invite')
        ->name('client.invite.accept');

    Route::post($invitePrefix.'/switch', [ClientInvitationController::class, 'switchAccount'])
        ->middleware('throttle:client-invite')
        ->name('client.invite.switch');

    Route::get($clientDomain !== null ? '/attachments/{attachment}' : '/client/attachments/{attachment}', [ClientAttachmentController::class, 'show'])
        ->middleware(AuthenticateSession::class)
        ->name('client.attachments.show');

    Route::get($clientDomain !== null ? '/payments/{term}/invoice' : '/client/payments/{term}/invoice', [PaymentDocumentController::class, 'invoice'])
        ->middleware(AuthenticateSession::class)
        ->name('client.payments.invoice');

    Route::get($clientDomain !== null ? '/payments/{term}/receipt' : '/client/payments/{term}/receipt', [PaymentDocumentController::class, 'receipt'])
        ->middleware(AuthenticateSession::class)
        ->name('client.payments.receipt');

    Route::get('/payments/return/{transaction}', [PaymentWebhookController::class, 'return'])
        ->middleware(AuthenticateSession::class)
        ->name('payments.return');

    Route::post('/webhooks/payments/{gateway:code}', [PaymentWebhookController::class, 'handle'])
        ->middleware('throttle:payment-webhook')
        ->name('payments.webhook');

    if ($clientDomain !== null) {
        Route::get('/robots.txt', [DiscoveryController::class, 'disallowRobots']);
    }
};

if ($clientDomain !== null) {
    Route::domain($clientDomain)->group($registerClientRoutes);
} else {
    $registerClientRoutes();
}

$registerPublicRoutes = function (): void {
    Route::get('/verify/document', DocumentVerificationController::class)
        ->middleware('throttle:30,1')
        ->name('documents.verify');
    Route::get('/robots.txt', [DiscoveryController::class, 'robots']);
    Route::get('/sitemap.xml', [DiscoveryController::class, 'sitemap'])->name('site.sitemap');
    Route::get('/', fn () => redirect(PlatformFeatures::cmsWebsite() ? '/'.Locales::default() : '/admin'));
    Route::prefix('{locale}')->where(['locale' => Locales::pattern()])->name('site.')->group(function (): void {
        Route::get('/', [SiteController::class, 'home'])->name('home');
        Route::get('/contact', [SiteController::class, 'contact'])->name('contact');
        Route::post('/contact', [SiteController::class, 'send'])->middleware('throttle:contact')->name('contact.send');
        Route::get('/feed.xml', [DiscoveryController::class, 'feed'])->name('feed');
        Route::get('/search', [SiteController::class, 'search'])->middleware('throttle:search')->name('search');
        Route::get('/authors/{user}', [SiteController::class, 'author'])->name('author');
        Route::get('/tags/{tag:slug}', [SiteController::class, 'tag'])->name('tag');
        Route::get('/{kind}', [SiteController::class, 'index'])->where('kind', 'blog|projects')->name('index');
        Route::get('/{kind}/{slug}', [SiteController::class, 'show'])->where('kind', 'blog|projects')->name('show');
        // Registered last: custom pages by slug (reserved slugs are rejected by PageTranslation).
        Route::get('/{page}', [SiteController::class, 'page'])->where('page', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('page');
    });
};

if ($publicDomain !== null) {
    Route::domain($publicDomain)->group($registerPublicRoutes);
} else {
    $registerPublicRoutes();
}
