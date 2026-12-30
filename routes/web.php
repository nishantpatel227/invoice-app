<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\Admin\ActionLogController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\UserActionController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\SocialLoginController;
use App\Http\Controllers\BackgroundHealthController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BillingWebhookController;
use App\Http\Controllers\BusinessSettingsController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataExportController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\EstimateController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\GuestImportController;
use App\Http\Controllers\GuestInvoiceController;
use App\Http\Controllers\InvoiceAttachmentController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\LateFeeController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RecurringController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SendDocumentController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\ThemePreferenceController;
use App\Http\Controllers\TrashController;
use App\Models\RecurringProfile;
use App\Support\LegalPage;
use App\Support\PageMeta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::model('recurring', RecurringProfile::class);

// Every throttle has its own name: without one they all share a counter, and looking at an invoice used up tries to pay it.

// The home page is the free invoice generator. Signed-in users go to their dashboard.
Route::get('/', function (Request $request) {
    if ($request->user()) {
        return redirect()->route('dashboard');
    }

    return Inertia::render('Welcome', [
        'canRegister' => Route::has('register'),
        'taxCodes' => config('taxes.codes'),
    ])->withViewData(['meta' => PageMeta::page(
        'Free invoice generator',
        'Make an invoice in a minute and download the PDF. Free, no sign-up, no watermark. Ready for GST, HST, PST and QST.',
        '/',
    )]);
})->name('home');

Route::get('/pricing', PricingController::class)->name('pricing');

Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots');
// For an uptime monitor: 503 when the scheduler or the queue stopped (#161)
Route::get('/up/background', BackgroundHealthController::class)->middleware('throttle:30,1,up.background')->name('up.background');

// The generator moved to the home page; keep old links working
Route::permanentRedirect('/free-invoice-generator', '/')->name('guest-invoice.show');
Route::post('/free-invoice-generator/pdf', [GuestInvoiceController::class, 'download'])
    ->middleware('throttle:8,1,guest-invoice.download')->name('guest-invoice.download');

// Privacy Policy and Terms of Service
Route::get('/privacy', fn () => Inertia::render('Legal/Privacy', LegalPage::props())
    ->withViewData(['meta' => PageMeta::page('Privacy Policy', 'How InvoLeaf collects, uses and protects your information.', '/privacy')]))->name('privacy');
Route::get('/terms', fn () => Inertia::render('Legal/Terms', LegalPage::props())
    ->withViewData(['meta' => PageMeta::page('Terms of Service', 'The terms for using InvoLeaf.', '/terms')]))->name('terms');

// Sign in with Google / Microsoft (or connect one from Profile when signed in)
Route::get('/auth/{provider}/redirect', [SocialLoginController::class, 'redirect'])->middleware('throttle:20,1,social.redirect')->name('social.redirect');
Route::get('/auth/{provider}/callback', [SocialLoginController::class, 'callback'])->middleware('throttle:20,1,social.callback')->name('social.callback');

// What clients see, without an account: an invoice or estimate by its private link, and their own page
Route::middleware('throttle:60,1,portal')->group(function () {
    Route::get('/i/{token}', [PortalController::class, 'document'])->name('portal.document');
    Route::get('/i/{token}/pdf', [PortalController::class, 'pdf'])->name('portal.pdf');
    Route::get('/i/{token}/files/{attachment}', [PortalController::class, 'attachment'])->whereNumber('attachment')->name('portal.attachment');
    Route::post('/i/{token}/pay', [PortalController::class, 'pay'])->middleware('throttle:10,1,portal.pay')->name('portal.pay');
    // The stable pay link on PDFs and emails (opens Stripe Checkout)
    Route::get('/i/{token}/pay', [PortalController::class, 'payLink'])->middleware('throttle:10,1,portal.pay-link')->name('portal.pay-link');
    Route::post('/i/{token}/respond', [PortalController::class, 'respond'])->middleware('throttle:10,1,portal.respond')->name('portal.respond');
    Route::get('/portal/{token}', [PortalController::class, 'client'])->name('portal.client');
    Route::get('/portal/{token}/statement', [PortalController::class, 'statement'])->middleware('throttle:20,1,portal.statement')->name('portal.statement');
});

// InvoLeaf's own Stripe account: the paid plan subscription changed (no CSRF, checked by signature)
Route::post('/stripe/billing-webhook', BillingWebhookController::class)->middleware('throttle:120,1,billing.webhook')->name('billing.webhook');

// Stripe says a payment went through (one endpoint per business; no CSRF, checked by signature)
Route::post('/stripe/webhook/{team}', StripeWebhookController::class)->middleware('throttle:120,1,stripe.webhook')->name('stripe.webhook');

// 🔒 Authenticated Routes
// The owner's admin area (#201): only ADMIN_EMAILS accounts, a 404 for everyone else, so no 'auth' redirect here
Route::middleware('admin')->prefix('admin')->name('admin.')->group(function () {
    Route::redirect('/', '/admin/users')->name('home');
    Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
    Route::get('/users/{user}', [AdminUserController::class, 'show'])->whereNumber('user')->name('users.show');
    Route::get('/changes', ActionLogController::class)->name('changes');

    // The page shows the backup password, so opening it asks for yours too
    Route::middleware(['password.confirm', 'throttle:30,1,admin.backups'])->controller(BackupController::class)->prefix('backups')->name('backups.')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/download', 'download')->name('download');
        Route::put('/drive', 'connect')->name('connect');
        Route::post('/drive', 'send')->name('send');
        Route::delete('/drive', 'disconnect')->name('disconnect');
    });

    // Every change asks for the password again
    Route::middleware(['password.confirm', 'throttle:30,1,admin.changes'])->controller(UserActionController::class)->group(function () {
        Route::post('/users', 'store')->name('users.store');
        Route::prefix('/users/{user}')->whereNumber(['user', 'team'])->name('users.')->group(function () {
            Route::put('/', 'update')->name('update');
            Route::delete('/', 'destroy')->name('destroy');
            Route::post('/password-reset', 'sendPasswordReset')->name('password-reset');
            Route::post('/verification', 'sendVerification')->name('verification');
            Route::post('/sign-out', 'signOut')->name('sign-out');
            Route::delete('/two-factor', 'resetTwoFactor')->name('two-factor');
            Route::post('/block', 'block')->name('block');
            Route::delete('/block', 'unblock')->name('unblock');
            Route::put('/teams/{team}/role', 'role')->name('role');
            Route::post('/teams/{team}/free-pro', 'givePro')->name('give-pro');
            Route::delete('/teams/{team}/free-pro', 'takeProBack')->name('take-pro');
            Route::put('/teams/{team}/trial', 'trial')->name('trial');
            Route::post('/teams/{team}/cancel', 'cancelPlan')->name('cancel-plan');
            Route::post('/teams/{team}/resume', 'resumePlan')->name('resume-plan');
        });
    });
});

// The overall limit is far above real use; it stops one account from flooding the server
Route::middleware(['auth', 'throttle:300,1,app'])->group(function () {

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Profile Management
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/profile/export', DataExportController::class)->middleware('throttle:5,1,profile.export')->name('profile.export');
    Route::delete('/profile/social/{account}', [ProfileController::class, 'disconnectSocial'])->name('profile.social.destroy');
    Route::delete('/devices/{device}', [DeviceController::class, 'destroy'])->name('devices.destroy');
    Route::post('/devices/sign-out-others', [DeviceController::class, 'destroyOthers'])->middleware('throttle:6,1,devices.destroy-others')->name('devices.destroy-others');
    Route::put('/preferences/theme', ThemePreferenceController::class)->middleware('throttle:30,1,preferences.theme')->name('preferences.theme');
    Route::post('/session/ping', fn () => response()->noContent())->name('session.ping');
    Route::post('/session/expire', function (Request $request) {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You were signed out after '.config('session.lifetime').' minutes without activity. Sign in again to carry on.');
    })->name('session.expire');

    // Command palette
    Route::get('/search', SearchController::class)->name('search');

    // First sign-in: business details, then the first invoice
    Route::get('/setup', [SetupController::class, 'show'])->name('setup');
    Route::post('/setup', [SetupController::class, 'store'])->name('setup.store');
    Route::post('/setup/skip', [SetupController::class, 'skip'])->name('setup.skip');

    // Team: people, roles and invitations
    Route::get('/team', [TeamController::class, 'show'])->name('team.show');
    Route::post('/teams', [TeamController::class, 'store'])->name('teams.store');
    Route::put('/team', [TeamController::class, 'update'])->name('team.update');
    Route::delete('/team', [TeamController::class, 'destroy'])->name('team.destroy');
    Route::put('/current-team', [TeamController::class, 'switch'])->name('current-team.update');
    Route::post('/team/invitations', [TeamController::class, 'invite'])->middleware('throttle:20,1,team-invitations.store')->name('team-invitations.store');
    Route::post('/team/invitations/{invitation}/resend', [TeamController::class, 'resendInvitation'])->middleware('throttle:6,1,team-invitations.resend')->name('team-invitations.resend');
    Route::delete('/team/invitations/{invitation}', [TeamController::class, 'cancelInvitation'])->name('team-invitations.destroy');
    Route::get('/team-invitations/{invitation}', [TeamController::class, 'acceptInvitation'])->middleware('signed')->name('team-invitations.accept');
    Route::put('/team/members/{member}', [TeamController::class, 'updateMember'])->name('team-members.update');
    Route::delete('/team/members/{member}', [TeamController::class, 'removeMember'])->name('team-members.destroy');

    // Invoices
    Route::post('/guest-invoices/import', [GuestImportController::class, 'store'])->middleware('throttle:10,1,guest-invoices.import')->name('guest-invoices.import');
    Route::post('/invoices/bulk', [InvoiceController::class, 'bulk'])->name('invoices.bulk');
    Route::resource('invoices', InvoiceController::class);
    Route::post('/invoices/{invoice}/duplicate', [InvoiceController::class, 'duplicate'])->name('invoices.duplicate');
    Route::put('/invoices/{invoice}/autosave', [InvoiceController::class, 'autosave'])->name('invoices.autosave');
    Route::put('/invoices/{invoice}/status', [InvoiceController::class, 'updateStatus'])->name('invoices.updateStatus');
    Route::get('/invoices/{invoice}/download', [InvoiceController::class, 'download'])->name('invoices.download');
    Route::post('/invoices/{invoice}/send', [SendDocumentController::class, 'invoice'])->middleware('throttle:20,1,invoices.send')->name('invoices.send');
    Route::post('/invoices/{invoice}/payments', [PaymentController::class, 'store'])->name('payments.store');
    Route::delete('/invoices/{invoice}/payments/{payment}', [PaymentController::class, 'destroy'])->name('payments.destroy');
    // Late fees and files: adding needs the paid plan; ones already there can still be seen and removed
    Route::post('/invoices/{invoice}/late-fee', [LateFeeController::class, 'store'])->middleware('feature:late_fees')->name('late-fee.store');
    Route::delete('/invoices/{invoice}/late-fee', [LateFeeController::class, 'destroy'])->name('late-fee.destroy');
    Route::scopeBindings()->group(function () {
        Route::post('/invoices/{invoice}/files', [InvoiceAttachmentController::class, 'store'])->middleware(['feature:attachments', 'throttle:30,1,attachments.store'])->name('attachments.store');
        Route::get('/invoices/{invoice}/files/{attachment}', [InvoiceAttachmentController::class, 'show'])->name('attachments.show');
        Route::delete('/invoices/{invoice}/files/{attachment}', [InvoiceAttachmentController::class, 'destroy'])->name('attachments.destroy');
    });
    Route::post('/invoices/{invoice}/recurring', [RecurringController::class, 'store'])->middleware('feature:recurring')->name('recurring.store');

    // Estimates (quotes) that turn into invoices
    // Making and changing estimates needs the paid plan; on the free plan, ones already made can still be
    // opened, downloaded and deleted. The paid routes come first so /estimates/create isn't read as an estimate.
    Route::middleware('feature:estimates')->group(function () {
        Route::resource('estimates', EstimateController::class)->only(['create', 'store', 'edit', 'update']);
        Route::post('/estimates/{estimate}/duplicate', [EstimateController::class, 'duplicate'])->name('estimates.duplicate');
        Route::put('/estimates/{estimate}/autosave', [EstimateController::class, 'autosave'])->name('estimates.autosave');
        Route::put('/estimates/{estimate}/status', [EstimateController::class, 'updateStatus'])->name('estimates.updateStatus');
        Route::post('/estimates/{estimate}/convert', [EstimateController::class, 'convert'])->name('estimates.convert');
        Route::post('/estimates/{estimate}/send', [SendDocumentController::class, 'estimate'])->middleware(['feature:emailing', 'throttle:20,1,estimates.send'])->name('estimates.send');
    });
    Route::resource('estimates', EstimateController::class)->only(['index', 'show', 'destroy']);
    Route::get('/estimates/{estimate}/download', [EstimateController::class, 'download'])->name('estimates.download');

    // Recurring invoices
    Route::get('/recurring', [RecurringController::class, 'index'])->name('recurring.index');
    Route::put('/recurring/{recurring}', [RecurringController::class, 'update'])->middleware('feature:recurring')->name('recurring.update');
    Route::post('/recurring/{recurring}/toggle', [RecurringController::class, 'toggle'])->name('recurring.toggle');
    Route::post('/recurring/{recurring}/run', [RecurringController::class, 'runNow'])->middleware('feature:recurring')->name('recurring.run');
    Route::delete('/recurring/{recurring}', [RecurringController::class, 'destroy'])->name('recurring.destroy');

    // Products and services
    Route::resource('products', ProductController::class)->only(['index', 'update', 'destroy']);
    Route::resource('products', ProductController::class)->only(['store'])->middleware('feature:products');

    // Expenses: logging and billing them on needs the paid plan; ones already logged can still be seen and deleted
    Route::middleware('feature:expenses')->group(function () {
        Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
        Route::post('/expenses/bill', [ExpenseController::class, 'bill'])->middleware('throttle:30,1,expenses.bill')->name('expenses.bill');
    });
    Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
    Route::get('/expenses/{expense}/receipt', [ExpenseController::class, 'receipt'])->name('expenses.receipt');

    // Reports
    Route::middleware('feature:reports')->group(function () {
        Route::get('/reports', [ReportsController::class, 'index'])->name('reports.index');
        Route::get('/reports/{report}.csv', [ReportsController::class, 'export'])->name('reports.export');
    });

    // Business settings: details, logo, defaults, numbering, emails, reminders, online payments
    Route::get('/settings/business', [BusinessSettingsController::class, 'edit'])->name('business.edit');
    Route::put('/settings/business', [BusinessSettingsController::class, 'update'])->name('business.update');
    Route::post('/settings/business/logo', [BusinessSettingsController::class, 'logo'])->name('business.logo');
    Route::delete('/settings/business/logo', [BusinessSettingsController::class, 'removeLogo'])->name('business.logo.destroy');
    Route::put('/settings/business/stripe', [BusinessSettingsController::class, 'stripe'])->name('business.stripe');

    // Billing: the team's paid plan subscription (owners)
    Route::get('/settings/billing', [BillingController::class, 'show'])->name('billing.show');
    Route::post('/settings/billing/trial', [BillingController::class, 'trial'])->middleware('throttle:10,1,billing.trial')->name('billing.trial');
    Route::post('/settings/billing/checkout', [BillingController::class, 'checkout'])->middleware('throttle:10,1,billing.checkout')->name('billing.checkout');
    Route::get('/settings/billing/receipts/{receipt}', [BillingController::class, 'receipt'])->name('billing.receipt');
    Route::get('/settings/billing/receipts/{receipt}/pdf', [BillingController::class, 'receiptPdf'])->middleware('throttle:30,1,billing.receipt.pdf')->name('billing.receipt.pdf');
    Route::post('/settings/billing/portal', [BillingController::class, 'portal'])->middleware('throttle:10,1,billing.portal')->name('billing.portal');
    Route::put('/settings/billing/interval', [BillingController::class, 'interval'])->middleware('throttle:10,1,billing.interval')->name('billing.interval');
    Route::post('/settings/billing/cancel', [BillingController::class, 'cancel'])->middleware('throttle:10,1,billing.cancel')->name('billing.cancel');
    Route::post('/settings/billing/resume', [BillingController::class, 'resume'])->middleware('throttle:10,1,billing.resume')->name('billing.resume');

    // Clients
    Route::post('/clients/bulk', [ClientController::class, 'bulk'])->name('clients.bulk');
    // The free plan can add a few (config/plans.php) and always open, change and delete the ones it has
    Route::resource('clients', ClientController::class)->only(['create', 'store'])->middleware('feature:clients');
    Route::resource('clients', ClientController::class)->only(['index', 'show', 'edit', 'update', 'destroy']);

    // Everything a client owes, as a PDF or by email
    Route::get('/clients/{client}/statement', [ClientController::class, 'statement'])->middleware('feature:statements')->name('clients.statement');
    Route::post('/clients/{client}/statement', [SendDocumentController::class, 'statement'])->middleware(['feature:statements', 'feature:emailing', 'throttle:20,1,clients.statement.send'])->name('clients.statement.send');

    Route::get('/activity', [ActivityController::class, 'index'])->name('activity.index');

    // Trash: deleted invoices, estimates, clients and expenses, restorable for 30 days
    Route::get('/trash', [TrashController::class, 'index'])->name('trash.index');
    Route::post('/trash/restore', [TrashController::class, 'restore'])->name('trash.restore');
    Route::delete('/trash', [TrashController::class, 'destroy'])->name('trash.destroy');

});

// An address that doesn't exist still goes through the web middleware, so the page knows who is signed in
Route::fallback(fn () => abort(404));
