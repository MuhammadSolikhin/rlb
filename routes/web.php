<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

use App\Http\Controllers\DashboardController;

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

use App\Http\Controllers\MaterialController;
use App\Http\Controllers\DailySaleController;
use App\Http\Controllers\InventoryLogController;

use App\Http\Controllers\DatasetImportController;
use App\Http\Controllers\PredictionController;
use App\Http\Controllers\RegressionModelController;

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Halaman detail (show) tidak dipakai: view-nya memang tidak ada.
    Route::resource('materials', MaterialController::class)->except('show');
    Route::resource('daily-sales', DailySaleController::class)->except('show');
    Route::resource('inventory-logs', InventoryLogController::class)->except('show');
    
    // Impor dataset historis (Excel/CSV)
    Route::prefix('imports')->name('imports.')->controller(DatasetImportController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/template', 'template')->name('template');
        Route::post('/upload', 'upload')->name('upload');
        Route::get('/preview/{token}', 'preview')->whereUuid('token')->name('preview');
        Route::post('/preview/{token}', 'store')->whereUuid('token')->name('store');
        Route::delete('/preview/{token}', 'cancel')->whereUuid('token')->name('cancel');
        Route::delete('/{importBatch}', 'destroy')->name('destroy');
    });

    // Training model regresi per bahan
    Route::prefix('regression')->name('regression.')->controller(RegressionModelController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{regressionModel}', 'show')->name('show');
        Route::post('/{regressionModel}/activate', 'activate')->name('activate');
        Route::get('/{regressionModel}/export', 'export')->name('export');
        Route::delete('/{regressionModel}', 'destroy')->name('destroy');
    });

    Route::get('/predictions', [PredictionController::class, 'index'])->name('predictions.index');
    Route::post('/predictions', [PredictionController::class, 'store'])->name('predictions.store');
    Route::get('/predictions/suggest', [PredictionController::class, 'suggest'])->name('predictions.suggest');
    Route::delete('/predictions/{stockPrediction}', [PredictionController::class, 'destroy'])->name('predictions.destroy');
});

require __DIR__.'/auth.php';
