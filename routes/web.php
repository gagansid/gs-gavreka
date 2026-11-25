<?php

use App\Http\Controllers\Admin\VerifyEmailLinkController;
use App\Http\Controllers\Website\DiscoveryController;
use App\Http\Controllers\Website\PreviewController;
use App\Http\Controllers\Website\SiteController;
use App\Support\Locales;
use Illuminate\Support\Facades\Route;

Route::get('/admin/verify-email/{token}', VerifyEmailLinkController::class)
    ->middleware('throttle:20,1')
    ->name('admin.verify-email-link');

Route::get('/{locale}/preview/{kind}/{translation}', PreviewController::class)->where(['locale' => Locales::pattern(), 'kind' => 'blog|projects|pages'])->name('editor.preview');

Route::get('/robots.txt', [DiscoveryController::class, 'robots']);
Route::get('/sitemap.xml', [DiscoveryController::class, 'sitemap']);
Route::redirect('/', '/'.Locales::default());
Route::prefix('{locale}')->where(['locale' => Locales::pattern()])->name('site.')->group(function () {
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
