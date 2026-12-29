<?php

use App\Http\Controllers\GenUI\AssetController;
use App\Http\Controllers\GenUI\ConnectionsController;
use App\Http\Controllers\GenUI\DisplayController;
use App\Http\Controllers\GenUI\DocumentDataController;
use App\Http\Controllers\GenUI\ExportController;
use App\Http\Controllers\GenUI\LibraryController;
use App\Http\Controllers\GenUI\PlaygroundController;
use App\Http\Controllers\GenUI\SettingsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| TAKEONE GenUI — browser routes
|--------------------------------------------------------------------------
| Loaded inside the "web" middleware group (bootstrap/app.php). Everything
| requires a signed-in user with GenUI access; documents are owner-only and
| answer 404 to anyone else.
*/

Route::middleware(['auth', 'genui', 'throttle:genui-web'])->prefix('genui')->name('genui.')->group(function () {

    // Display sessions (one per open tab).
    Route::get('/displays', [DisplayController::class, 'index'])->name('displays.index');
    Route::post('/displays', [DisplayController::class, 'register'])->name('displays.register');
    Route::post('/displays/{display}/poll', [DisplayController::class, 'poll'])->name('displays.poll')
        ->withoutMiddleware('throttle:genui-web')->middleware('throttle:genui-poll');
    Route::post('/displays/{display}/ack', [DisplayController::class, 'ack'])->name('displays.ack');
    Route::patch('/displays/{display}', [DisplayController::class, 'update'])->name('displays.update');
    Route::post('/displays/{display}/close', [DisplayController::class, 'close'])->name('displays.close');

    // Rendering data.
    Route::get('/documents/{document}/render', [DocumentDataController::class, 'render'])->name('documents.render');
    Route::post('/documents/{document}/resolve', [DocumentDataController::class, 'resolve'])->name('documents.resolve');
    Route::get('/documents/{document}/bindings/{binding}/rows', [DocumentDataController::class, 'rows'])
        ->where('binding', '[A-Za-z][A-Za-z0-9_\-]{0,63}')->name('documents.rows');

    // Exports (PDF, data) — owner-only.
    Route::post('/documents/{document}/exports', [ExportController::class, 'store'])->name('exports.store');
    Route::get('/documents/{document}/exports', [ExportController::class, 'index'])->name('exports.index');
    Route::get('/exports/{export}', [ExportController::class, 'show'])->name('exports.show');
    Route::get('/exports/{export}/download', [ExportController::class, 'download'])->name('exports.download');

    // Authorised images (never remote URLs).
    Route::get('/assets/{ref}', [AssetController::class, 'show'])->where('ref', '[a-z_\-]+:\d+')->name('assets.show');
});

/*
| "AI reports" pages: the library of what an assistant made, connections
| (MCP tokens + browser displays), and admin settings. Settings sit outside
| the "genui" gate so an admin can switch the feature on.
*/
Route::middleware(['auth', 'genui'])->prefix('ai-reports')->name('genui.')->where(['document' => '[0-9a-z]{26}'])->group(function () {
    Route::get('/', [LibraryController::class, 'index'])->name('library.index');
    Route::get('/connections', [ConnectionsController::class, 'index'])->name('connections.index');
    Route::post('/connections', [ConnectionsController::class, 'store'])->name('connections.store');
    // POST, not DELETE: every role must be able to cut off its own key (the app blocks DELETE for non-admins).
    Route::post('/connections/{token}/revoke', [ConnectionsController::class, 'revoke'])->whereNumber('token')->name('connections.revoke');
    // Apps connected by sign-in (OAuth). POST for the same reason as a key's revoke.
    Route::post('/connections/apps/{client}/revoke', [ConnectionsController::class, 'revokeApp'])->where('client', '[0-9a-zA-Z\-]{1,64}')->name('connections.apps.revoke');
    Route::get('/displays', [ConnectionsController::class, 'displays'])->name('connections.displays');
    Route::get('/{document}', [LibraryController::class, 'show'])->name('library.show');
    Route::get('/{document}/view', [LibraryController::class, 'view'])->name('library.view');
    Route::post('/{document}/duplicate', [LibraryController::class, 'duplicate'])->name('library.duplicate');
    Route::post('/{document}/favorite', [LibraryController::class, 'favorite'])->name('library.favorite');
    Route::delete('/{document}', [LibraryController::class, 'destroy'])->name('library.destroy');
    Route::post('/{document}/restore', [LibraryController::class, 'restore'])->name('library.restore');
});

// Development playground (admins; off in production unless GENUI_PLAYGROUND=true).
Route::middleware(['auth', 'genui', 'role:admin', 'throttle:genui-web'])->prefix('ai-reports/playground')->name('genui.playground.')->group(function () {
    Route::get('/', [PlaygroundController::class, 'index'])->name('index');
    Route::post('/preview', [PlaygroundController::class, 'preview'])->name('preview');
    Route::post('/', [PlaygroundController::class, 'store'])->name('store');
});

Route::middleware(['auth', 'role:admin'])->prefix('ai-reports/settings')->name('genui.settings.')->group(function () {
    Route::get('/', [SettingsController::class, 'edit'])->name('edit');
    Route::put('/', [SettingsController::class, 'update'])->name('update');
});
