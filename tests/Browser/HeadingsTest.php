<?php

use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\DemoSeeder;

// One h1 per page (#150), on phones and desktop: none missing, none doubled

beforeEach(fn () => $this->seed(DemoSeeder::class));

it('has exactly one h1 on each page', function (string $path, bool $signedIn, string $device) {
    if ($signedIn) {
        $this->actingAs(User::where('email', 'demo@involeaf.test')->first());
    }
    $path = str_replace('{doc}', Invoice::where('status', 'sent')->firstOrFail()->publicUrl(), $path);

    $page = visit($path);
    $device === 'mobile' && $page->on()->mobile();

    // Read out: in the accessibility tree (not display:none or aria-hidden), visually hidden allowed
    $page->assertScript("[...document.querySelectorAll('h1')].filter((h) => h.getClientRects().length && !h.closest('[aria-hidden=true]')).length === 1");
})->with([
    'home' => ['/', false], 'pricing' => ['/pricing', false], 'sign in' => ['/login', false], 'privacy' => ['/privacy', false],
    'client invoice' => ['{doc}', false], 'dashboard' => ['/dashboard', true], 'invoices' => ['/invoices', true], 'profile' => ['/profile', true],
])->with(['desktop', 'mobile']);
