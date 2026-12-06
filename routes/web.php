<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\BulkPostController;
use App\Http\Controllers\DraftController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AccountController::class, 'home'])->name('home');
Route::get('/akun', [AccountController::class, 'index'])->name('akun.index');
Route::get('/akun/export', [AccountController::class, 'exportCsv'])->name('akun.export');
Route::get('/api/accounts', [AccountController::class, 'apiIndex'])->name('api.accounts');
Route::post('/api/tebar-config', [AccountController::class, 'saveConfig'])->name('api.tebar-config');

Route::get('/posts', [PostController::class, 'index'])->name('posts.index');
Route::get('/posts/create', [PostController::class, 'create'])->name('posts.create');
Route::get('/posts/bulk', [BulkPostController::class, 'index'])->name('posts.bulk');
Route::get('/posts/export', [PostController::class, 'exportCsv'])->name('posts.export');
Route::get('/api/posts', [PostController::class, 'apiIndex'])->name('api.posts');
Route::post('/api/posts', [PostController::class, 'store'])->name('api.posts.store');
Route::post('/api/bulk-posts/ai-config', [BulkPostController::class, 'saveAiConfig'])->name('api.bulk.ai-config');
Route::post('/api/bulk-posts/parse-excel', [BulkPostController::class, 'parseExcel'])->name('api.bulk.parse-excel');
Route::post('/api/bulk-posts/upload-assets', [BulkPostController::class, 'uploadAssets'])->name('api.bulk.upload-assets');
Route::post('/api/bulk-posts/upload-manual-images', [BulkPostController::class, 'uploadManualImages'])->name('api.bulk.upload-manual-images');
Route::post('/api/bulk-posts/use-gallery-images', [BulkPostController::class, 'useGalleryImages'])->name('api.bulk.use-gallery-images');
Route::post('/api/bulk-posts/generate-item', [BulkPostController::class, 'generateItem'])->name('api.bulk.generate-item');
Route::get('/api/bulk-posts/preview/{assetId}/{file}', [BulkPostController::class, 'previewImage'])->name('api.bulk.preview');
Route::post('/api/bulk-posts/publish-item', [BulkPostController::class, 'publishItem'])->name('api.bulk.publish-item');
Route::get('/api/accounts/{accountId}/pinterest-boards', [PostController::class, 'pinterestBoards'])->name('api.accounts.pinterest-boards');
Route::post('/api/media/upload', [PostController::class, 'uploadMedia'])->name('api.media.upload');
Route::post('/api/media/upload-from-gallery', [PostController::class, 'uploadFromGallery'])->name('api.media.upload-from-gallery');
Route::patch('/api/posts/{id}', [PostController::class, 'update'])->name('api.posts.update');
Route::post('/api/posts/duplicate', [PostController::class, 'duplicate'])->name('api.posts.duplicate');

Route::get('/api/drafts', [DraftController::class, 'index'])->name('api.drafts.index');
Route::post('/api/drafts', [DraftController::class, 'store'])->name('api.drafts.store');
Route::get('/api/drafts/{draft}', [DraftController::class, 'show'])->name('api.drafts.show');
Route::delete('/api/drafts/{draft}', [DraftController::class, 'destroy'])->name('api.drafts.destroy');

Route::get('/workspace', [WorkspaceController::class, 'index'])->name('workspace.index');
Route::post('/workspace', [WorkspaceController::class, 'store'])->name('workspace.store');
Route::post('/workspace/switch', [WorkspaceController::class, 'switchWorkspace'])->name('workspace.switch');
Route::patch('/workspace/{id}', [WorkspaceController::class, 'update'])->name('workspace.update');
Route::delete('/workspace/{id}', [WorkspaceController::class, 'destroy'])->name('workspace.destroy');
Route::post('/workspace/move-account/{accountId}', [WorkspaceController::class, 'moveAccount'])->name('workspace.move-account');

Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');

Route::get('/gallery', [GalleryController::class, 'index'])->name('gallery.index');
Route::get('/api/gallery', [GalleryController::class, 'apiIndex'])->name('api.gallery.index');
Route::get('/api/gallery/{mediaAsset}/preview', [GalleryController::class, 'preview'])->name('gallery.preview');
Route::delete('/gallery/{mediaAsset}', [GalleryController::class, 'destroy'])->name('gallery.destroy');
