<?php

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Page;

// The owner's admin area (#201), step 1: seeing users, permissions, membership and receipts.

uses(RefreshDatabase::class);

function admin(array $extra = []): User
{
    config(['admin.emails' => ['owner@example.test']]);
    $user = User::factory()->onFreePlan()->create(['name' => 'Site Owner', 'email' => 'Owner@example.test']);
    $user->forceFill(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now(), ...$extra])->save();

    return $user;
}

it('answers 404 to everyone but the owner', function () {
    $admin = admin();
    $customer = User::factory()->create();

    foreach (['/admin', '/admin/users', "/admin/users/{$customer->id}"] as $url) {
        $this->get($url)->assertNotFound();
        $this->actingAs($customer)->get($url)->assertNotFound();
        auth()->logout();
    }
    $this->actingAs($admin)->get('/admin')->assertRedirect('/admin/users');
    $this->get('/admin/users')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    expect($this->get('/admin/users')->headers->get('Cache-Control'))->toContain('no-store');
});

it('needs a confirmed email and two-factor sign-in, and a name on the list', function (array $extra, ?array $emails) {
    $admin = admin($extra);
    if ($emails !== null) {
        config(['admin.emails' => $emails]);
    }
    $this->actingAs($admin)->get('/admin/users')->assertNotFound();
})->with([
    'email not confirmed' => [['email_verified_at' => null], null],
    'no two-factor' => [['two_factor_confirmed_at' => null], null],
    'nobody listed' => [[], []],
]);

it('lists people by membership level, and searches', function () {
    $admin = admin();
    $pro = User::factory()->create(['name' => 'Paula Pro']);
    $pro->currentTeam->forceFill(['plan' => 'paid', 'subscription_status' => 'active', 'name' => 'Northwind'])->save();
    User::factory()->create(['name' => 'Gina Gift'])->currentTeam->forceFill(['plan' => 'paid'])->save();
    User::factory()->onFreePlan()->create(['name' => 'Bob Blocked'])->forceFill(['blocked_at' => now()])->save();
    $trial = User::factory()->create(['name' => 'Tariq Trial']);
    $ending = User::factory()->create(['name' => 'Emma Ending']);
    $ending->currentTeam->forceFill(['trial_ends_at' => now()->addDays(3)])->save();
    $names = fn (string $query) => collect($this->actingAs($admin)->get('/admin/users?'.$query)->inertiaProps('users.data'))->pluck('name')->sort()->values()->all();

    expect($names('level=pro'))->toBe(['Paula Pro'])
        ->and($names('level=trial'))->toBe(['Emma Ending', 'Tariq Trial'])
        ->and($names('level=ending'))->toBe(['Emma Ending'])
        ->and($names('level=gift'))->toBe(['Gina Gift'])
        ->and($names('level=blocked'))->toBe(['Bob Blocked'])
        ->and($names('level=free'))->toBe(['Bob Blocked', 'Site Owner'])
        ->and($names('q=northwind'))->toBe(['Paula Pro'])
        ->and($names('q='.urlencode($trial->email)))->toBe(['Tariq Trial']);

    $this->get('/admin/users')->assertInertia(fn (Page $p) => $p
        ->where('counts', ['all' => 6, 'pro' => 1, 'gift' => 1, 'trial' => 2, 'ending' => 1, 'free' => 2, 'blocked' => 1])
        ->where('newThisMonth', 6));
});

it('shows permissions, membership and receipts, but never the customer’s invoices', function () {
    config(['services.stripe.secret' => 'sk_test_fake', 'services.stripe.webhook_secret' => 'w', 'services.stripe.prices.monthly' => 'm', 'services.stripe.prices.yearly' => 'y']);
    Http::fake(['api.stripe.com/v1/invoices*' => Http::response(['data' => [[
        'id' => 'in_1', 'number' => 'A-1', 'status' => 'paid', 'created' => now()->timestamp, 'total' => 599, 'amount_paid' => 599, 'currency' => 'cad',
        'status_transitions' => ['paid_at' => now()->timestamp], 'lines' => ['data' => []],
    ]]])]);
    $admin = admin();
    $user = User::factory()->create(['name' => 'Paula Pro']);
    $user->currentTeam->forceFill(['plan' => 'paid', 'stripe_customer_id' => 'cus_1', 'subscription_status' => 'past_due', 'subscription_interval' => 'month', 'subscription_renews_at' => now()->addMonth(), 'payment_failed_at' => now()])->save();
    $other = User::factory()->create(['name' => 'Other Boss']);
    $other->currentTeam->users()->attach($user, ['role' => 'viewer']);
    Invoice::factory()->create(['user_id' => $user->id, 'team_id' => $user->current_team_id, 'invoice_number' => 'SECRET-77']);

    $page = $this->actingAs($admin)->get("/admin/users/{$user->id}")->assertOk()->assertDontSee('SECRET-77');
    $page->assertInertia(fn (Page $p) => $p
        ->where('businesses.0.level', 'pro')
        ->where('businesses.0.membership.stripeUrl', 'https://dashboard.stripe.com/test/customers/cus_1')
        ->has('businesses.0.membership.paymentFailed')
        ->where('businesses.0.membership.trialEnds', null) // subscribed during the trial
        ->has('businesses', 2)
        ->where('businesses.1.role', 'Viewer')
        ->where('businesses.1.owner.name', 'Other Boss')
        ->where('businesses.1.membership', null)
        ->loadDeferredProps(fn (Page $p) => $p->where('receipts.0.number', 'A-1')->where('receipts.0.total', 5.99)
            ->where('receipts.0.url', 'https://dashboard.stripe.com/test/invoices/in_1')));
});

it('still opens when Stripe is down', function () {
    config(['services.stripe.secret' => 'sk_test_fake', 'services.stripe.webhook_secret' => 'w', 'services.stripe.prices.monthly' => 'm', 'services.stripe.prices.yearly' => 'y']);
    Http::fake(['api.stripe.com/*' => Http::response([], 500)]);
    $admin = admin();
    $user = User::factory()->create();
    $user->currentTeam->forceFill(['stripe_customer_id' => 'cus_1'])->save();

    $this->actingAs($admin)->get("/admin/users/{$user->id}")
        ->assertInertia(fn (Page $p) => $p->where('hasReceipts', true)->loadDeferredProps(fn (Page $p) => $p->where('receipts', null)));
});
