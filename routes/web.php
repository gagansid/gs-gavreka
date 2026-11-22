<?php

use App\Http\Controllers\Website\DiscoveryController;
use App\Http\Controllers\Website\PreviewController;
use App\Http\Controllers\Website\SiteController;
use Illuminate\Support\Facades\Route;

Route::get('/{locale}/preview/{kind}/{translation}', PreviewController::class)->where(['locale' => 'id|en', 'kind' => 'blog|projects'])->name('editor.preview');

Route::get('/robots.txt', [DiscoveryController::class, 'robots']);
Route::get('/sitemap.xml', [DiscoveryController::class, 'sitemap']);
Route::redirect('/', '/id');
Route::prefix('{locale}')->where(['locale' => 'id|en'])->name('site.')->group(function () {
    Route::get('/', [SiteController::class, 'home'])->name('home');
    Route::get('/contact', [SiteController::class, 'contact'])->name('contact');
    Route::post('/contact', [SiteController::class, 'send'])->middleware('throttle:contact')->name('contact.send');
    Route::get('/authors/{user}', [SiteController::class, 'author'])->name('author');
    Route::get('/tags/{tag:slug}', [SiteController::class, 'tag'])->name('tag');
    Route::get('/{code}', [SiteController::class, 'page'])->where('code', 'about|privacy')->name('page');
    Route::get('/{kind}', [SiteController::class, 'index'])->where('kind', 'blog|projects')->name('index');
    Route::get('/{kind}/{slug}', [SiteController::class, 'show'])->where('kind', 'blog|projects')->name('show');
});
