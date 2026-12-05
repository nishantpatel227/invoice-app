<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\Auth\SocialLoginController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TrashController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
    Route::delete('/devices/{device}', [DeviceController::class, 'destroy'])->name('devices.destroy');
    Route::post('/devices/sign-out-others', [DeviceController::class, 'destroyOthers'])->middleware('throttle:6,1')->name('devices.destroy-others');
    Route::post('/session/ping', fn () => response()->noContent())->name('session.ping');
    Route::post('/session/expire', function (Request $request) {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You were signed out after '.config('session.lifetime').' minutes without activity. Sign in again to carry on.');
    })->name('session.expire');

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

    Route::get('/activity', [ActivityController::class, 'index'])->name('activity.index');

    // Trash: deleted invoices and clients, restorable for 30 days
    Route::get('/trash', [TrashController::class, 'index'])->name('trash.index');
    Route::post('/trash/restore', [TrashController::class, 'restore'])->name('trash.restore');
    Route::delete('/trash', [TrashController::class, 'destroy'])->name('trash.destroy');

});
