<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Trading\ClientController;
use App\Http\Controllers\Trading\PlatformController;
use App\Http\Controllers\Trading\RecordController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => to_route('login'))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

Route::middleware(['auth', 'verified', 'can:viewTrading'])->prefix('trading')->name('trading.')->group(function () {
    Route::prefix('platforms')->name('platforms.')->group(function () {
        Route::get('/', [PlatformController::class, 'index'])->name('index');
        Route::post('/', [PlatformController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::delete('/', [PlatformController::class, 'destroy'])->middleware('throttle:10,1')->name('destroy');
        Route::patch('{platform}/active', [PlatformController::class, 'toggle'])->middleware('throttle:10,1')->name('toggle');

        // Editing can send a saved secret to another URL, so it asks for the password again.
        Route::patch('{platform}', [PlatformController::class, 'update'])
            ->middleware([RequirePassword::class, 'throttle:10,1'])
            ->name('update');
    });

    Route::get('clients', [ClientController::class, 'index'])->name('clients.index');
    Route::get('clients/{client}', [ClientController::class, 'show'])->whereUuid('client')->name('clients.show');
    Route::delete('clients', [ClientController::class, 'bulkDestroy'])->name('clients.bulk-destroy');
    Route::patch('clients/{client}', [ClientController::class, 'update'])->whereUuid('client')->name('clients.update');
    Route::delete('clients/{client}', [ClientController::class, 'destroy'])->whereUuid('client')->name('clients.destroy');
    Route::delete('clients/{client}/edits', [ClientController::class, 'resetEdits'])
        ->whereUuid('client')
        ->middleware('throttle:10,1')
        ->name('clients.reset-edits');
    Route::post('clients/{client}/restore', [ClientController::class, 'restore'])
        ->whereUuid('client')
        ->withTrashed()
        ->name('clients.restore');
    Route::post('clients/{client}/refresh', [ClientController::class, 'refresh'])
        ->whereUuid('client')
        ->middleware('throttle:10,1')
        ->name('clients.refresh');

    Route::get('{section}', [RecordController::class, 'index'])->name('records.index');
    Route::get('{section}/{id}', [RecordController::class, 'show'])->whereUuid('id')->name('records.show');
});

require __DIR__.'/settings.php';
