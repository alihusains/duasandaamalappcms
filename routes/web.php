<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\Cms\CategoryController;
use App\Http\Controllers\Cms\EventController;
use App\Http\Controllers\Cms\ExportController;
use App\Http\Controllers\Cms\HistoryController;
use App\Http\Controllers\Cms\ItemController;
use App\Http\Controllers\Cms\LanguageController;
use App\Http\Controllers\Cms\LegacyBookmarkController;
use App\Http\Controllers\Cms\MajmuoController;
use App\Http\Controllers\Cms\MediaController;
use App\Http\Controllers\Cms\MetadataController;
use App\Http\Controllers\Cms\PlaylistController;
use App\Http\Controllers\Cms\QuranController;
use App\Http\Controllers\Cms\QuranMenuController;
use App\Http\Controllers\Cms\RecordingController;
use App\Http\Controllers\Cms\ReviewController;
use App\Http\Controllers\Cms\SlugController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\McpTokenController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('admin.dashboard'));

// Admin authentication
Route::get('/admin/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/admin/login', [AuthController::class, 'login'])->name('login.post');

Route::prefix('admin')->name('admin.')->middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/', [DashboardController::class, 'index']);
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Users
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    Route::post('/users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggle');

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications', [NotificationController::class, 'store'])->name('notifications.store');
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
    Route::get('/notifications/{notification}/receivers', [NotificationController::class, 'receivers'])->name('notifications.receivers');

    // App settings
    Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');

    // MCP access (AI agents)
    Route::get('/mcp', [McpTokenController::class, 'index'])->name('mcp.index');
    Route::post('/mcp-tokens', [McpTokenController::class, 'store'])->name('mcp.tokens.store');
    Route::delete('/mcp-tokens/{token}', [McpTokenController::class, 'destroy'])->name('mcp.tokens.destroy');

    // CMS for dna_gu_final.sqlite
    Route::prefix('cms')->name('cms.')->group(function () {
        Route::redirect('/', '/admin/cms/categories');

        // Categories
        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::post('/categories/reorder', [CategoryController::class, 'reorder'])->name('categories.reorder');
        Route::get('/categories/{category}', [CategoryController::class, 'show'])->name('categories.show');
        Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
        Route::post('/categories/{category}/move', [CategoryController::class, 'move'])->name('categories.move');

        // Items
        Route::post('/categories/{category}/items', [ItemController::class, 'store'])->name('items.store');
        Route::post('/categories/{category}/items/bulk', [ItemController::class, 'bulkStore'])->name('items.bulk');
        Route::post('/categories/{category}/items/batch-save', [ItemController::class, 'batchSave'])->name('items.batch');
        Route::post('/categories/{category}/items/reorder', [ItemController::class, 'reorder'])->name('items.reorder');
        Route::put('/items/{item}', [ItemController::class, 'update'])->name('items.update');
        Route::delete('/items/{item}', [ItemController::class, 'destroy'])->name('items.destroy');
        Route::post('/items/{item}/move', [ItemController::class, 'move'])->name('items.move');
        Route::post('/items/{item}/toggle-visible', [ItemController::class, 'toggleVisible'])->name('items.toggle');
        Route::post('/items/{item}/insert', [ItemController::class, 'insert'])->name('items.insert');

        // Events
        Route::get('/events', [EventController::class, 'index'])->name('events.index');
        Route::post('/events', [EventController::class, 'store'])->name('events.store');
        Route::put('/events/{event}', [EventController::class, 'update'])->name('events.update');
        Route::delete('/events/{event}', [EventController::class, 'destroy'])->name('events.destroy');

        // Languages
        Route::get('/languages', [LanguageController::class, 'index'])->name('languages.index');
        Route::post('/languages', [LanguageController::class, 'store'])->name('languages.store');
        Route::put('/languages/{language}', [LanguageController::class, 'update'])->name('languages.update');
        Route::delete('/languages/{language}', [LanguageController::class, 'destroy'])->name('languages.destroy');

        // Quran
        Route::get('/quran', [QuranController::class, 'index'])->name('quran.index');
        Route::get('/quran/juz', [QuranController::class, 'juzIndex'])->name('quran.juz.index');
        Route::get('/quran/juz/{juz}', [QuranController::class, 'juzShow'])->name('quran.juz.show');
        Route::get('/quran/pages', [QuranController::class, 'pageIndex'])->name('quran.page.index');
        Route::get('/quran/pages/{page}', [QuranController::class, 'pageShow'])->name('quran.page.show');
        Route::get('/quran/ruku', [QuranController::class, 'rukuIndex'])->name('quran.ruku.index');
        Route::get('/quran/ruku/{ruku}', [QuranController::class, 'rukuShow'])->name('quran.ruku.show');
        Route::get('/quran/{sura}', [QuranController::class, 'show'])->name('quran.show');
        Route::put('/quran/ayat/{ayatId}/translation', [QuranController::class, 'updateTranslation'])->name('quran.translation');
        Route::put('/quran/{sura}/metadata', [QuranController::class, 'updateSurah'])->name('quran.metadata');
        Route::post('/quran/{sura}/ayat', [QuranController::class, 'storeAyah'])->name('quran.ayat.store');
        Route::put('/quran/ayat/{ayatId}', [QuranController::class, 'updateAyah'])->name('quran.ayat.update');
        Route::delete('/quran/ayat/{ayatId}', [QuranController::class, 'destroyAyah'])->name('quran.ayat.destroy');

        // Playlists
        Route::prefix('playlists')->name('playlists.')->group(function () {
            Route::get('/', [PlaylistController::class, 'index'])->name('index');
            Route::post('/', [PlaylistController::class, 'store'])->name('store');
            Route::post('/seed-starters', [PlaylistController::class, 'seedStarters'])->name('seed');
            Route::get('/{playlist}', [PlaylistController::class, 'show'])->name('show');
            Route::put('/{playlist}', [PlaylistController::class, 'update'])->name('update');
            Route::delete('/{playlist}', [PlaylistController::class, 'destroy'])->name('destroy');
            Route::post('/{playlist}/items', [PlaylistController::class, 'storeItem'])->name('items.store');
            Route::put('/{playlist}/items/{item}', [PlaylistController::class, 'updateItem'])->name('items.update');
            Route::delete('/{playlist}/items/{item}', [PlaylistController::class, 'destroyItem'])->name('items.destroy');
            Route::post('/{playlist}/items/{item}/move', [PlaylistController::class, 'moveItem'])->name('items.move');
        });

        // Recordings (extra reciters per zikr)
        Route::prefix('recordings')->name('recordings.')->group(function () {
            Route::get('/', [RecordingController::class, 'index'])->name('index');
            Route::post('/', [RecordingController::class, 'store'])->name('store');
            Route::put('/{recording}', [RecordingController::class, 'update'])->name('update');
            Route::delete('/{recording}', [RecordingController::class, 'destroy'])->name('destroy');
        });

        // Slugs and retired slugs
        Route::prefix('slugs')->name('slugs.')->group(function () {
            Route::get('/', [SlugController::class, 'index'])->name('index');
            Route::put('/categories/{category}', [SlugController::class, 'update'])->name('update');
            Route::post('/retired', [SlugController::class, 'startRetired'])->name('retired.store');
            Route::delete('/retired/{slug}', [SlugController::class, 'destroyRetired'])->name('retired.destroy');
        });

        // Media library
        Route::get('/media', [MediaController::class, 'index'])->name('media.index');
        Route::get('/media/collections/{collection}', [MediaController::class, 'collection'])->name('media.collection');
        Route::get('/media/assets/{asset}', [MediaController::class, 'asset'])->name('media.asset');
        Route::get('/media/packs/{pack}', [MediaController::class, 'pack'])->name('media.pack');
        Route::post('/media/assets', [MediaController::class, 'storeAsset'])->name('media.assets.store');
        Route::put('/media/assets/{asset}', [MediaController::class, 'updateAsset'])->name('media.assets.update');
        Route::delete('/media/assets/{asset}', [MediaController::class, 'destroyAsset'])->name('media.assets.destroy');

        // Quran menu and metadata
        Route::get('/quran-menu', [QuranMenuController::class, 'index'])->name('quran-menu.index');
        Route::post('/quran-menu', [QuranMenuController::class, 'store'])->name('quran-menu.store');
        Route::put('/quran-menu/{item}', [QuranMenuController::class, 'update'])->name('quran-menu.update');
        Route::delete('/quran-menu/{item}', [QuranMenuController::class, 'destroy'])->name('quran-menu.destroy');
        Route::get('/metadata', [MetadataController::class, 'index'])->name('metadata.index');
        Route::put('/metadata/{key}', [MetadataController::class, 'update'])->name('metadata.update');
        Route::get('/legacy-bookmarks', [LegacyBookmarkController::class, 'index'])->name('legacy-bookmarks.index');

        // Majmuo sync, mapping and pending review
        Route::prefix('majmuo')->name('majmuo.')->group(function () {
            Route::get('/', [MajmuoController::class, 'index'])->name('index');
            Route::post('/sync', [MajmuoController::class, 'sync'])->name('sync');
            Route::post('/events/sync', [MajmuoController::class, 'syncEvents'])->name('events.sync');
            Route::post('/events/aamal/rebuild', [MajmuoController::class, 'rebuildAamal'])->name('events.aamal');
            Route::post('/map', [MajmuoController::class, 'map'])->name('map');
            Route::get('/mappings', [MajmuoController::class, 'mappings'])->name('mappings');
            Route::post('/mappings/{dua}', [MajmuoController::class, 'updateMapping'])->name('mappings.update');
            Route::get('/duas/{dua}', [MajmuoController::class, 'showDua'])->name('duas.show');
            Route::get('/pending', [MajmuoController::class, 'pending'])->name('pending');
            Route::post('/pending/apply', [MajmuoController::class, 'applyPending'])->name('pending.apply');
            Route::post('/pending/reject', [MajmuoController::class, 'rejectPending'])->name('pending.reject');
            Route::get('/place', [MajmuoController::class, 'place'])->name('place');
            Route::post('/place/confirm', [MajmuoController::class, 'placeConfirm'])->name('place.confirm');
            Route::post('/place/folder', [MajmuoController::class, 'placeFolder'])->name('place.folder');
            Route::get('/categories', [MajmuoController::class, 'catNav'])->name('categories');
            Route::post('/categories/import', [MajmuoController::class, 'catImport'])->name('categories.import');
            Route::get('/categories/moves', [MajmuoController::class, 'catMoves'])->name('categories.moves');
            Route::post('/categories/revert', [MajmuoController::class, 'catRevert'])->name('categories.revert');
            Route::post('/categories/reorder', [MajmuoController::class, 'catReorder'])->name('categories.reorder');
            Route::get('/events', [MajmuoController::class, 'events'])->name('events');
            Route::get('/today', [MajmuoController::class, 'today'])->name('today');
            Route::get('/history', [MajmuoController::class, 'history'])->name('history');
        });

        // Dua review app (port of github.com/alihusains/duas-review)
        Route::prefix('review')->name('review.')->group(function () {
            Route::get('/', [ReviewController::class, 'app'])->name('app');
            Route::post('/sql', [ReviewController::class, 'sql'])->name('sql');
        });

        // History and backup
        Route::get('/history', [HistoryController::class, 'index'])->name('history.index');
        Route::get('/export', [ExportController::class, 'index'])->name('export');
        Route::get('/export/full', [ExportController::class, 'download'])->name('export.full');
        Route::get('/export/client-facing', [ExportController::class, 'downloadClientFacing'])->name('export.client-facing');
    });
});
