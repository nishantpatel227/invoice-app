<?php

use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SearchController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// 🔹 Welcome Page
Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
    ]);
});

// 🔒 Authenticated Routes
Route::middleware('auth')->group(function () {

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Profile Management
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Command palette
    Route::get('/search', SearchController::class)->name('search');

    // Invoices
    Route::post('/invoices/bulk', [InvoiceController::class, 'bulk'])->name('invoices.bulk');
    Route::resource('invoices', InvoiceController::class);
    Route::put('/invoices/{invoice}/autosave', [InvoiceController::class, 'autosave'])->name('invoices.autosave');
    Route::put('/invoices/{invoice}/status', [InvoiceController::class, 'updateStatus'])->name('invoices.updateStatus');
    Route::get('/invoices/{invoice}/download', [InvoiceController::class, 'download'])->name('invoices.download');

    // Clients
    Route::post('/clients/bulk', [ClientController::class, 'bulk'])->name('clients.bulk');
    Route::resource('clients', ClientController::class);

});

require __DIR__.'/auth.php';
