<?php

use App\Http\Controllers\GenUI\AssetController;
use App\Http\Controllers\GenUI\DisplayController;
use App\Http\Controllers\GenUI\DocumentDataController;
use App\Http\Controllers\GenUI\ExportController;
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
