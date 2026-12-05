<?php

use App\Http\Controllers\Auth\SocialLoginController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\TeamController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// 🔹 Welcome Page
Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
    ]);
});

// Sign in with Google / Microsoft (or connect one from Profile when signed in)
Route::get('/auth/{provider}/redirect', [SocialLoginController::class, 'redirect'])->middleware('throttle:20,1')->name('social.redirect');
Route::get('/auth/{provider}/callback', [SocialLoginController::class, 'callback'])->middleware('throttle:20,1')->name('social.callback');

// 🔒 Authenticated Routes
Route::middleware('auth')->group(function () {

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Profile Management
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::delete('/profile/social/{account}', [ProfileController::class, 'disconnectSocial'])->name('profile.social.destroy');

    // Command palette
    Route::get('/search', SearchController::class)->name('search');

    // Team: people, roles and invitations
    Route::get('/team', [TeamController::class, 'show'])->name('team.show');
    Route::post('/teams', [TeamController::class, 'store'])->name('teams.store');
    Route::put('/team', [TeamController::class, 'update'])->name('team.update');
    Route::delete('/team', [TeamController::class, 'destroy'])->name('team.destroy');
    Route::put('/current-team', [TeamController::class, 'switch'])->name('current-team.update');
    Route::post('/team/invitations', [TeamController::class, 'invite'])->middleware('throttle:20,1')->name('team-invitations.store');
    Route::post('/team/invitations/{invitation}/resend', [TeamController::class, 'resendInvitation'])->middleware('throttle:6,1')->name('team-invitations.resend');
    Route::delete('/team/invitations/{invitation}', [TeamController::class, 'cancelInvitation'])->name('team-invitations.destroy');
    Route::get('/team-invitations/{invitation}', [TeamController::class, 'acceptInvitation'])->middleware('signed')->name('team-invitations.accept');
    Route::put('/team/members/{member}', [TeamController::class, 'updateMember'])->name('team-members.update');
    Route::delete('/team/members/{member}', [TeamController::class, 'removeMember'])->name('team-members.destroy');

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
