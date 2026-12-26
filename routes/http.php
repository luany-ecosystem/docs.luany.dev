<?php

use App\Controllers\DocsController;
use Luany\Core\Routing\Route;

Route::get('/', [DocsController::class, 'home']);
Route::get('/robots.txt', [DocsController::class, 'robots']);
Route::get('/sitemap.xml', [DocsController::class, 'sitemap']);
Route::get('/{locale}', [DocsController::class, 'landing']);
Route::get('/{locale}/docs', [DocsController::class, 'index']);
Route::get('/{locale}/docs/{slug}', [DocsController::class, 'show'])->name('docs.show');
Route::get('/{locale}/search.json', [DocsController::class, 'search']);
Route::get('/{locale}/learn', [DocsController::class, 'learn'])->name('docs.learn');
Route::get('/{locale}/glossary', [DocsController::class, 'glossary'])->name('docs.glossary');
Route::get('/{locale}/changelog', [DocsController::class, 'changelog'])->name('docs.changelog');
