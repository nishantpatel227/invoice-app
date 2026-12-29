<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Models\Team;
use App\Models\User;
use App\Notifications\PaymentFailed;
use App\Notifications\PaymentReceived;
use App\Services\StripeBilling;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** The paid plan subscription on InvoLeaf's own Stripe account (issue #39). Stripe is faked throughout. */
class BillingTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_test_billing';

    /** The customer's charges in Stripe, where refunds are recorded. */
    private array $charges = [];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.stripe.secret' => 'sk_test_fake',
            'services.stripe.webhook_secret' => self::SECRET,
            'services.stripe.prices.monthly' => 'price_month',
            'services.stripe.prices.yearly' => 'price_year',
        ]);
        Http::preventStrayRequests();
        Http::fake(['api.stripe.com/v1/charges*' => fn () => Http::response(['data' => $this->charges])]);
    }

    /** A Stripe subscription object as the API returns it. */
    private function subscription(Team $team, string $status = 'active', string $interval = 'month', array $extra = []): array
    {
        return [
            'id' => 'sub_123',
            'object' => 'subscription',
            'customer' => 'cus_123',
            'status' => $status,
            'cancel_at_period_end' => false,
            'cancel_at' => null,
            'metadata' => ['team_id' => (string) $team->id],
            'items' => ['data' => [[
                'id' => 'si_123',
                'current_period_end' => now()->addMonth()->timestamp,
                'price' => ['id' => $interval === 'month' ? 'price_month' : 'price_year', 'recurring' => ['interval' => $interval]],
            ]]],
            ...$extra,
        ];
    }

    private function webhook(string $type, array $object)
    {
        $payload = json_encode(['id' => 'evt_'.uniqid(), 'type' => $type, 'data' => ['object' => $object]]);
        $t = time();

        return $this->call('POST', route('billing.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$t},v1=".hash_hmac('sha256', "{$t}.{$payload}", self::SECRET),
        ], $payload);
    }

    private function subscribedOwner(string $status = 'active'): User
    {
        $user = User::factory()->create();
        $user->currentTeam->forceFill([
            'plan' => 'paid', 'stripe_customer_id' => 'cus_123', 'stripe_subscription_id' => 'sub_123',
            'subscription_status' => $status, 'subscription_interval' => 'month', 'subscription_renews_at' => now()->addMonth(),
        ])->save();

        return $user->fresh();
    }

    /** A paid Stripe invoice for the plan, shaped like the account's API version (lines with pricing, payments). */
    private function stripeInvoice(array $extra = []): array
    {
        $start = now()->subDay()->timestamp;

        return [
            'id' => 'in_1', 'object' => 'invoice', 'customer' => 'cus_123', 'number' => 'EQZ-0002', 'status' => 'paid',
            'created' => $start, 'total' => 599, 'amount_paid' => 599, 'currency' => 'cad', 'attempt_count' => 1,
            'status_transitions' => ['paid_at' => $start],
            'metadata' => [],
            'lines' => ['data' => [[
                'description' => '1 × Paid plan (at $5.99 / month)', 'amount' => 599,
                'period' => ['start' => $start, 'end' => now()->addMonth()->subDay()->timestamp],
                'pricing' => ['price_details' => ['price' => 'price_month']],
                'parent' => ['subscription_item_details' => ['proration' => false]],
            ]]],
            'payments' => ['data' => [['status' => 'paid', 'payment' => ['payment_intent' => ['id' => 'pi_1', 'payment_method' => 'pm_1']]]]],
            ...$extra,
        ];
    }

    /** Yearly → monthly mid-year: Stripe invoices at once (always_invoice) with a negative total, marked paid, nothing charged. */
    private function creditInvoice(): array
    {
        return $this->stripeInvoice([
            'id' => 'in_credit', 'number' => 'EQZ-0003', 'total' => -5302, 'amount_paid' => 0, 'payments' => ['data' => []],
            'lines' => ['data' => [
                ['description' => 'Unused time on Paid plan after 15 Dec 2026', 'amount' => -5901, 'period' => ['start' => now()->timestamp, 'end' => now()->addYear()->timestamp],
                    'pricing' => ['price_details' => ['price' => 'price_year']], 'parent' => ['subscription_item_details' => ['proration' => true]]],
                ['description' => 'Remaining time on Paid plan after 15 Dec 2026', 'amount' => 595, 'period' => ['start' => now()->timestamp, 'end' => now()->addMonth()->timestamp],
                    'pricing' => ['price_details' => ['price' => 'price_month']], 'parent' => ['subscription_item_details' => ['proration' => true]]],
            ]],
        ]);
    }

    // ---- Billing page ----

    public function test_only_owners_open_billing(): void
    {
        $owner = User::factory()->create();
        $accountant = User::factory()->create();
        $owner->currentTeam->users()->attach($accountant, ['role' => 'accountant']);
        $accountant->switchTeam($owner->currentTeam);

        $this->actingAs($owner)->get(route('billing.show'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Settings/Billing')
                ->where('subscription', null)->where('enabled', true)->where('hasCustomer', false)
                ->where('prices.monthly', 5.99)->where('auth.plan.onTrial', true));

        $this->actingAs($accountant)->get(route('billing.show'))->assertForbidden();
        $this->actingAs($accountant)->post(route('billing.checkout'), ['interval' => 'monthly'])->assertForbidden();
    }

    public function test_receipts_load_from_stripe(): void
    {
        $user = $this->subscribedOwner();
        Http::fake(['api.stripe.com/v1/invoices*' => Http::response(['data' => [
            $this->stripeInvoice(),
            $this->stripeInvoice(['id' => 'in_2', 'status' => 'open', 'attempt_count' => 1]),
            [...$this->stripeInvoice(['id' => 'in_3']), 'status' => 'draft'],
        ]])]);

        $this->actingAs($user)->get(route('billing.show'))
            ->assertInertia(fn ($page) => $page->missing('receipts')->loadDeferredProps(fn ($reload) => $reload
                ->has('receipts', 2)
                ->where('receipts.0.id', 'in_1')->where('receipts.0.total', 5.99)->where('receipts.0.currency', 'CAD')
                ->where('receipts.0.status', 'paid')->where('receipts.0.interval', 'month')->missing('receipts.0.pdf')
                ->where('receipts.1.status', 'failed')));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'customer=cus_123'));
    }

    public function test_receipts_that_fail_to_load_are_not_an_error_page(): void
    {
        $user = $this->subscribedOwner();
        Http::fake(['api.stripe.com/*' => Http::response(['error' => ['message' => 'down']], 500)]);

        $this->actingAs($user)->get(route('billing.show'))->assertOk()
            ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload->where('receipts', null)));
    }

    // ---- Plan receipts, in InvoLeaf ----

    public function test_a_receipt_opens_in_involeaf_with_its_card_and_period(): void
    {
        $user = $this->subscribedOwner();
        Http::fake([
            'api.stripe.com/v1/invoices/in_1*' => Http::response($this->stripeInvoice()),
            'api.stripe.com/v1/payment_methods/pm_1' => Http::response(['id' => 'pm_1', 'card' => ['brand' => 'visa', 'last4' => '4242']]),
        ]);

        $this->actingAs($user)->get(route('billing.receipt', 'in_1'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Settings/BillingReceipt')
                ->where('receipt.number', 'EQZ-0002')->where('receipt.amountPaid', 5.99)->where('receipt.status', 'paid')
                ->where('receipt.interval', 'month')->where('receipt.card.brand', 'Visa')->where('receipt.card.last4', '4242')
                ->where('receipt.periodStart', now()->subDay()->toDateString())->where('team', $user->currentTeam->name));
        Http::assertSent(fn (Request $r) => str_contains(urldecode($r->url()), 'expand[0]=payments.data.payment.payment_intent'));
    }

    public function test_a_receipt_downloads_as_a_pdf(): void
    {
        $user = $this->subscribedOwner();
        Http::fake([
            'api.stripe.com/v1/invoices/in_1*' => Http::response($this->stripeInvoice()),
            'api.stripe.com/v1/payment_methods/pm_1' => Http::response(['card' => ['brand' => 'visa', 'last4' => '4242']]),
        ]);

        $response = $this->actingAs($user)->get(route('billing.receipt.pdf', 'in_1'))->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('involeaf-receipt-EQZ-0002.pdf', $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());

        // The product people know, and who runs it
        $receipt = ['id' => 'in_1', 'number' => 'EQZ-0002', 'status' => 'paid', 'currency' => 'CAD', 'date' => null, 'paidAt' => null, 'periodStart' => null,
            'periodEnd' => null, 'interval' => 'month', 'total' => 5.99, 'amountPaid' => 5.99, 'lines' => []];
        $this->view('billing.receipt', ['receipt' => $receipt, 'team' => $user->currentTeam, 'seller' => 'Acme Ltd.'])->assertSeeInOrder(['InvoLeaf', 'Operated by Acme Ltd.']);
    }

    public function test_a_refunded_receipt_says_refunded_not_paid(): void
    {
        $user = $this->subscribedOwner();
        $this->charges = [['id' => 'ch_1', 'payment_intent' => 'pi_1', 'amount_refunded' => 599]];
        // In the list Stripe gives the payment as an ID, not an object
        $listed = fn (string $id, string $intent) => $this->stripeInvoice(['id' => $id, 'payments' => ['data' => [['status' => 'paid', 'payment' => ['payment_intent' => $intent]]]]]);
        Http::fake([
            'api.stripe.com/v1/invoices/in_1*' => Http::response($this->stripeInvoice()),
            'api.stripe.com/v1/invoices*' => Http::response(['data' => [$listed('in_1', 'pi_1'), $listed('in_2', 'pi_2')]]),
            'api.stripe.com/v1/payment_methods/pm_1' => Http::response(['card' => ['brand' => 'visa', 'last4' => '4242']]),
        ]);

        $this->actingAs($user)->get(route('billing.show'))
            ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload
                ->where('receipts.0.status', 'refunded')->where('receipts.1.status', 'paid')));
        Http::assertSent(fn (Request $r) => str_contains(urldecode($r->url()), 'expand[0]=data.payments'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/charges?customer=cus_123'));

        $this->actingAs($user)->get(route('billing.receipt', 'in_1'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('receipt.status', 'refunded')->where('receipt.refunded', 5.99)
                ->where('receipt.amountPaid', 5.99)->where('receipt.card.last4', '4242')->whereNot('receipt.paidAt', null));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/charges?payment_intent=pi_1'));
        $this->actingAs($user)->get(route('billing.receipt.pdf', 'in_1'))->assertOk();
    }

    public function test_a_partly_refunded_receipt_shows_how_much_came_back(): void
    {
        $user = $this->subscribedOwner();
        $this->charges = [['id' => 'ch_1', 'payment_intent' => 'pi_1', 'amount_refunded' => 200], ['id' => 'ch_2', 'payment_intent' => 'pi_other', 'amount_refunded' => 599]];
        Http::fake(['api.stripe.com/v1/invoices/in_1*' => Http::response($this->stripeInvoice()),
            'api.stripe.com/v1/payment_methods/pm_1' => Http::response(['card' => ['brand' => 'visa', 'last4' => '4242']])]);

        $this->actingAs($user)->get(route('billing.receipt', 'in_1'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('receipt.status', 'part_refunded')->where('receipt.refunded', 2));
    }

    public function test_the_receipt_pdf_shows_a_refund(): void
    {
        $team = $this->subscribedOwner()->currentTeam;
        $pdf = fn (int $refunded) => $this->view('billing.receipt', ['receipt' => StripeBilling::toReceipt($this->stripeInvoice(), $refunded), 'team' => $team, 'seller' => 'InvoLeaf']);

        $pdf(599)->assertSeeInOrder(['pill refunded', 'Refunded', 'Amount paid', 'Total', 'Refunded', '-$5.99'], false)->assertDontSee('Amount due');
        $pdf(200)->assertSeeInOrder(['Partly refunded', 'Amount paid', 'Refunded', '-$2.00'], false);
        $pdf(0)->assertDontSee('Refunded');
    }

    public function test_receipts_are_only_for_the_owner_of_the_team_that_paid(): void
    {
        $owner = $this->subscribedOwner();
        $accountant = User::factory()->create();
        $owner->currentTeam->users()->attach($accountant, ['role' => 'accountant']);
        $accountant->switchTeam($owner->currentTeam);
        $other = User::factory()->create();
        $other->currentTeam->forceFill(['stripe_customer_id' => 'cus_other'])->save();
        $noCustomer = User::factory()->create();
        Http::fake([
            'api.stripe.com/v1/invoices/in_1*' => Http::response($this->stripeInvoice()),
            'api.stripe.com/v1/invoices/in_missing*' => Http::response(['error' => ['message' => 'No such invoice']], 404),
        ]);

        $this->get(route('billing.receipt', 'in_1'))->assertRedirect(route('login'));
        $this->actingAs($accountant)->get(route('billing.receipt', 'in_1'))->assertForbidden();
        $this->actingAs($accountant)->get(route('billing.receipt.pdf', 'in_1'))->assertForbidden();
        // Another team's owner, guessing the ID: Stripe's customer isn't theirs
        $this->actingAs($other)->get(route('billing.receipt', 'in_1'))->assertNotFound();
        $this->actingAs($other)->get(route('billing.receipt.pdf', 'in_1'))->assertNotFound();
        $this->actingAs($noCustomer)->get(route('billing.receipt', 'in_1'))->assertNotFound();
        $this->actingAs($owner)->get(route('billing.receipt', 'in_missing'))->assertNotFound();
        $this->actingAs($owner)->get(route('billing.receipt', '..%2Fcustomers'))->assertNotFound();
    }

    public function test_receipts_stay_out_of_the_teams_invoices(): void
    {
        $user = $this->subscribedOwner();
        Http::fake(['api.stripe.com/v1/invoices/in_1*' => Http::response([...$this->stripeInvoice(), 'payments' => ['data' => []]])]);

        $this->actingAs($user)->get(route('billing.receipt', 'in_1'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('receipt.card', null));
        $this->assertSame(0, $user->currentTeam->invoices()->count());
    }

    public function test_stripe_being_down_on_a_receipt_is_a_message(): void
    {
        $user = $this->subscribedOwner();
        Http::fake(['api.stripe.com/*' => Http::response(['error' => ['message' => 'down']], 500)]);

        $this->actingAs($user)->get(route('billing.receipt', 'in_1'))->assertRedirect(route('billing.show'));
    }

    public function test_a_negative_invoice_is_a_credit_not_a_payment(): void
    {
        $user = $this->subscribedOwner();
        Http::fake([
            'api.stripe.com/v1/invoices/in_credit*' => Http::response($this->creditInvoice()),
            'api.stripe.com/v1/invoices*' => Http::response(['data' => [$this->creditInvoice()]]),
        ]);

        $this->actingAs($user)->get(route('billing.show'))
            ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload
                ->where('receipts.0.status', 'credit')->where('receipts.0.total', -53.02)));
        $this->actingAs($user)->get(route('billing.receipt', 'in_credit'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('receipt.status', 'credit')->where('receipt.card', null)
                // Only prorations on a switch: the plan shown is the new one (monthly), not the credited yearly
                ->where('receipt.interval', 'month')->where('receipt.periodEnd', now()->addMonth()->toDateString()));
        $pdf = $this->actingAs($user)->get(route('billing.receipt.pdf', 'in_credit'))->assertOk();
        $this->assertStringContainsString('involeaf-credit-note-EQZ-0003.pdf', $pdf->headers->get('content-disposition'));
    }

    // ---- Checkout ----

    public function test_checkout_makes_a_customer_once_and_waits_for_the_trial_to_end(): void
    {
        $user = User::factory()->create();
        $team = $user->currentTeam;
        Http::fake([
            'api.stripe.com/v1/customers' => Http::response(['id' => 'cus_new']),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['url' => 'https://checkout.stripe.com/c/pay/cs_test_1']),
        ]);

        $this->actingAs($user)->post(route('billing.checkout'), ['interval' => 'yearly'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_1');
        $this->actingAs($user)->post(route('billing.checkout'), ['interval' => 'monthly']);

        $this->assertSame('cus_new', $team->fresh()->stripe_customer_id);
        Http::assertSentCount(3); // one customer, two sessions
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.stripe.com/v1/customers'
            && $r['email'] === $user->email && $r['metadata']['team_id'] == $team->id
            && $r->hasHeader('Authorization', 'Bearer sk_test_fake'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/checkout/sessions')
            && $r['mode'] === 'subscription' && $r['customer'] === 'cus_new'
            && $r['line_items'][0]['price'] === 'price_year'
            && $r['client_reference_id'] == $team->id
            && $r['subscription_data']['metadata']['team_id'] == $team->id
            && (int) $r['subscription_data']['trial_end'] === $team->trial_ends_at->timestamp
            && $r['branding_settings']['display_name'] === config('app.name')
            && $r['branding_settings']['icon']['url'] === asset('apple-touch-icon.png')
            && $r['success_url'] === route('billing.show', ['checkout' => 'done']));
    }

    public function test_the_trial_starts_when_checkout_is_finished_not_when_it_opens(): void
    {
        $user = User::factory()->onFreePlan()->create();
        $team = $user->currentTeam;
        $team->forceFill(['stripe_customer_id' => 'cus_123'])->save();
        $ends = now()->addDays(30)->startOfSecond();
        Http::fake([
            'api.stripe.com/v1/checkout/sessions' => Http::response(['url' => 'https://checkout.stripe.com/x']),
            'api.stripe.com/v1/subscriptions/sub_123' => Http::response($this->subscription($team, 'trialing', 'month', ['trial_end' => $ends->timestamp])),
        ]);

        // Opened and left: still free, and the one trial is still there to use
        $this->actingAs($user)->post(route('billing.checkout'), ['interval' => 'monthly'])->assertRedirect('https://checkout.stripe.com/x');
        Http::assertSent(fn (Request $r) => ($r['subscription_data']['trial_period_days'] ?? null) == 30 && ! isset($r['subscription_data']['trial_end']));
        $this->assertSame('free', $team->fresh()->currentPlan());
        $this->assertTrue($team->fresh()->canStartTrial());

        // Finished: Pro is on, and the trial is recorded as used
        $this->webhook('checkout.session.completed', ['mode' => 'subscription', 'client_reference_id' => (string) $team->id, 'customer' => 'cus_123', 'subscription' => 'sub_123'])->assertOk();
        $this->assertSame('paid', $team->fresh()->plan);
        $this->assertTrue($team->fresh()->trial_ends_at->equalTo($ends));

        // Cancelled later: no second trial
        $this->webhook('customer.subscription.deleted', $this->subscription($team, 'canceled'))->assertOk();
        $this->assertFalse($team->fresh()->canStartTrial());
    }

    public function test_checkout_in_the_last_days_of_a_trial_never_charges_before_it_ends(): void
    {
        $user = User::factory()->create();
        $user->currentTeam->update(['trial_ends_at' => now()->addDay()]);
        $user->currentTeam->forceFill(['stripe_customer_id' => 'cus_1'])->save();
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['url' => 'https://checkout.stripe.com/x'])]);

        $this->actingAs($user)->post(route('billing.checkout'), ['interval' => 'monthly'])->assertRedirect('https://checkout.stripe.com/x');

        // Stripe refuses a trial end under 48 hours away
        Http::assertSent(fn (Request $r) => $r['subscription_data']['trial_end'] >= now()->addHours(48)->timestamp && $r['subscription_data']['trial_end'] < now()->addHours(50)->timestamp);
    }

    public function test_checkout_charges_straight_away_after_the_trial(): void
    {
        $user = User::factory()->create();
        $user->currentTeam->update(['trial_ends_at' => now()->subDay()]);
        $user->currentTeam->forceFill(['stripe_customer_id' => 'cus_1'])->save();
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['url' => 'https://checkout.stripe.com/x'])]);

        $this->actingAs($user)->post(route('billing.checkout'), ['interval' => 'monthly'])->assertRedirect('https://checkout.stripe.com/x');

        Http::assertSent(fn (Request $r) => ! isset($r['subscription_data']['trial_end']) && ! isset($r['subscription_data']['trial_period_days']) && $r['line_items'][0]['price'] === 'price_month');
    }

    public function test_checkout_is_refused_when_billing_is_off_or_already_subscribed(): void
    {
        Http::fake();
        $user = User::factory()->create();

        config(['services.stripe.prices.yearly' => null]);
        $this->actingAs($user)->post(route('billing.checkout'), ['interval' => 'yearly'])
            ->assertSessionHas('inertia.flash_data.toast.message', 'Upgrading isn’t open yet. Your plan hasn’t changed.');
        $this->get(route('pricing'))->assertInertia(fn ($page) => $page->where('checkoutEnabled', false));

        config(['services.stripe.prices.yearly' => 'price_year']);
        $subscribed = $this->subscribedOwner();
        $this->actingAs($subscribed)->post(route('billing.checkout'), ['interval' => 'monthly'])->assertRedirect(route('billing.show'));
        $this->actingAs($subscribed)->post(route('billing.checkout'), ['interval' => 'weekly'])->assertSessionHasErrors('interval');

        Http::assertNothingSent();
    }

    public function test_stripe_being_down_is_a_message_not_an_error_page(): void
    {
        $user = User::factory()->create();
        Http::fake(['api.stripe.com/*' => Http::response(['error' => ['message' => 'down']], 500)]);

        $this->actingAs($user)->from(route('billing.show'))->post(route('billing.checkout'), ['interval' => 'monthly'])
            ->assertRedirect(route('billing.show'))
            ->assertSessionHas('inertia.flash_data.toast.type', 'error');
    }

    public function test_the_billing_portal_opens_for_a_customer(): void
    {
        $user = $this->subscribedOwner();
        Http::fake(['api.stripe.com/v1/billing_portal/sessions' => Http::response(['url' => 'https://billing.stripe.com/p/session/1'])]);

        $this->actingAs($user)->post(route('billing.portal'))->assertRedirect('https://billing.stripe.com/p/session/1');
        Http::assertSent(fn (Request $r) => $r['customer'] === 'cus_123' && $r['return_url'] === route('billing.show'));

        $this->actingAs(User::factory()->create())->post(route('billing.portal'))->assertNotFound();
    }

    // ---- Webhook ----

    public function test_the_webhook_checks_stripes_signature(): void
    {
        $payload = json_encode(['type' => 'customer.subscription.deleted', 'data' => ['object' => []]]);

        $this->call('POST', route('billing.webhook'), [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't='.time().',v1=bad'], $payload)->assertStatus(400);
        $this->call('POST', route('billing.webhook'), [], [], [], [], $payload)->assertStatus(400);
    }

    public function test_a_completed_checkout_puts_the_team_on_the_paid_plan(): void
    {
        $user = User::factory()->create();
        $team = $user->currentTeam;
        Http::fake(['api.stripe.com/v1/subscriptions/sub_123' => Http::response($this->subscription($team, 'trialing', 'year'))]);

        $this->webhook('checkout.session.completed', [
            'mode' => 'subscription', 'client_reference_id' => (string) $team->id, 'customer' => 'cus_123', 'subscription' => 'sub_123',
        ])->assertOk();

        $team->refresh();
        $this->assertSame('paid', $team->plan);
        $this->assertSame('cus_123', $team->stripe_customer_id);
        $this->assertSame('sub_123', $team->stripe_subscription_id);
        $this->assertSame('trialing', $team->subscription_status);
        $this->assertSame('year', $team->subscription_interval);
        $this->assertTrue($team->subscription_renews_at->isFuture());
        $this->assertFalse($team->onTrial());
        $this->assertTrue($team->canUse(Feature::Reports));

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->where('auth.plan.subscribed', true)->where('auth.plan.onTrial', false)->where('auth.plan.pastDue', false));
    }

    public function test_subscription_events_are_read_back_from_stripe(): void
    {
        $user = $this->subscribedOwner();
        $team = $user->currentTeam;
        // The event says active, but Stripe now says it cancels at the period end: the latest state wins
        Http::fake(['api.stripe.com/v1/subscriptions/sub_123' => Http::response($this->subscription($team, 'active', 'month', ['cancel_at_period_end' => true]))]);

        $this->webhook('customer.subscription.updated', $this->subscription($team))->assertOk();

        $team->refresh();
        $this->assertTrue($team->subscription_cancels);
        $this->assertSame('paid', $team->plan);
        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->where('auth.plan.endsAt', $team->subscription_renews_at->toIso8601String()));
    }

    public function test_an_ended_subscription_moves_the_team_to_free(): void
    {
        $user = $this->subscribedOwner();
        $team = $user->currentTeam;
        $team->update(['trial_ends_at' => now()->subMonth()]);

        $this->webhook('customer.subscription.deleted', $this->subscription($team, 'canceled'))->assertOk();

        $team->refresh();
        $this->assertSame('free', $team->plan);
        $this->assertSame('free', $team->currentPlan());
        $this->assertSame('canceled', $team->subscription_status);
    }

    public function test_an_old_ended_subscription_does_not_undo_a_newer_one(): void
    {
        $user = $this->subscribedOwner();
        $team = $user->currentTeam;

        $this->webhook('customer.subscription.deleted', [...$this->subscription($team, 'canceled'), 'id' => 'sub_old'])->assertOk();

        $this->assertSame('paid', $team->fresh()->plan);
        $this->assertSame('sub_123', $team->fresh()->stripe_subscription_id);
    }

    public function test_a_failed_payment_keeps_the_plan_emails_the_owner_once_and_clears_when_paid(): void
    {
        Notification::fake();
        $user = $this->subscribedOwner();
        $team = $user->currentTeam;
        Http::fake(['api.stripe.com/v1/subscriptions/sub_123' => Http::response($this->subscription($team, 'past_due'))]);
        $invoice = ['id' => 'in_1', 'customer' => 'cus_123', 'attempt_count' => 1, 'next_payment_attempt' => now()->addDays(3)->timestamp];

        $this->webhook('invoice.payment_failed', $invoice)->assertOk();
        $this->webhook('invoice.payment_failed', $invoice)->assertOk(); // Stripe resends the same event
        $this->webhook('customer.subscription.updated', $this->subscription($team, 'past_due'))->assertOk();

        Notification::assertSentToTimes($user, PaymentFailed::class, 1);
        Notification::assertSentTo($user, PaymentFailed::class, fn ($n) => $n->updateUrl === route('billing.show') && $n->retryAt !== null);
        $team->refresh();
        $this->assertSame('paid', $team->currentPlan());
        $this->assertNotNull($team->payment_failed_at);
        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('auth.plan.pastDue', true));

        $this->webhook('invoice.payment_failed', [...$invoice, 'attempt_count' => 2])->assertOk();
        Notification::assertSentToTimes($user, PaymentFailed::class, 2);

        $this->webhook('invoice.paid', ['id' => 'in_1', 'customer' => 'cus_123'])->assertOk();
        $this->assertNull($team->fresh()->payment_failed_at);
    }

    public function test_a_paid_renewal_emails_the_owner_once_with_a_link_to_the_receipt(): void
    {
        Notification::fake();
        $user = $this->subscribedOwner();

        $this->webhook('invoice.paid', $this->stripeInvoice())->assertOk();
        $this->webhook('invoice.paid', $this->stripeInvoice())->assertOk(); // Stripe retries the same event

        Notification::assertSentToTimes($user, PaymentReceived::class, 1);
        Notification::assertSentTo($user, PaymentReceived::class, function (PaymentReceived $n) use ($user) {
            $mail = $n->toMail($user);

            return $n->receipt['id'] === 'in_1' && $n->receipt['amountPaid'] === 5.99
                && str_contains($mail->subject, '$5.99') && str_contains(implode(' ', $mail->introLines), 'monthly')
                && $mail->actionUrl === route('billing.receipt', 'in_1');
        });
        Notification::assertSentTo($user, PaymentReceived::class, fn ($n) => $n instanceof ShouldQueue);

        $this->webhook('invoice.paid', $this->stripeInvoice(['id' => 'in_next']))->assertOk();
        Notification::assertSentToTimes($user, PaymentReceived::class, 2);
    }

    public function test_a_zero_dollar_trial_invoice_sends_no_payment_email(): void
    {
        Notification::fake();
        $user = $this->subscribedOwner('trialing');

        $this->webhook('invoice.paid', $this->stripeInvoice(['id' => 'in_trial', 'total' => 0, 'amount_paid' => 0]))->assertOk();

        Notification::assertNothingSent();
    }

    public function test_a_credit_from_switching_to_monthly_sends_no_payment_email(): void
    {
        Notification::fake();
        $user = $this->subscribedOwner();

        $this->webhook('invoice.paid', $this->creditInvoice())->assertOk();

        Notification::assertNothingSent();
    }

    public function test_events_for_unknown_customers_are_accepted_and_ignored(): void
    {
        $this->webhook('invoice.payment_failed', ['id' => 'in_9', 'customer' => 'cus_nobody'])->assertOk();
        $this->webhook('customer.subscription.deleted', ['id' => 'sub_9', 'customer' => 'cus_nobody', 'status' => 'canceled', 'metadata' => []])->assertOk();
        $this->webhook('checkout.session.completed', ['mode' => 'payment', 'client_reference_id' => '1'])->assertOk();
    }

    public function test_stripe_not_answering_makes_the_webhook_fail_so_stripe_retries(): void
    {
        $user = $this->subscribedOwner();
        Http::fake(['api.stripe.com/*' => Http::response([], 500)]);

        $this->webhook('customer.subscription.updated', $this->subscription($user->currentTeam))->assertServerError();
    }

    // ---- Changing the subscription ----

    public function test_switching_to_yearly_updates_the_stripe_price(): void
    {
        $user = $this->subscribedOwner();
        $team = $user->currentTeam;
        Http::fake([
            'api.stripe.com/v1/subscriptions/sub_123' => Http::sequence()
                ->push($this->subscription($team))
                ->push($this->subscription($team, 'active', 'year')),
        ]);

        $this->actingAs($user)->put(route('billing.interval'), ['interval' => 'yearly'])->assertRedirect();

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['items'][0]['id'] === 'si_123'
            && $r['items'][0]['price'] === 'price_year' && $r['proration_behavior'] === 'always_invoice');
        $this->assertSame('year', $team->fresh()->subscription_interval);
    }

    public function test_cancelling_keeps_the_plan_until_the_period_ends_and_can_be_undone(): void
    {
        $user = $this->subscribedOwner();
        $team = $user->currentTeam;
        Http::fake(['api.stripe.com/v1/subscriptions/sub_123' => Http::sequence()
            ->push($this->subscription($team, 'active', 'month', ['cancel_at_period_end' => true]))
            ->push($this->subscription($team))]);

        $this->actingAs($user)->post(route('billing.cancel'))->assertSessionHas('inertia.flash_data.toast.message', fn ($m) => str_starts_with($m, 'Cancelled. You keep Pro until'));
        $this->assertTrue($team->fresh()->subscription_cancels);
        $this->assertSame('paid', $team->fresh()->plan);
        Http::assertSent(fn (Request $r) => $r['cancel_at_period_end'] === 'true');

        $this->actingAs($user)->post(route('billing.resume'))->assertRedirect();
        $this->assertFalse($team->fresh()->subscription_cancels);
        Http::assertSent(fn (Request $r) => $r['cancel_at_period_end'] === 'false');
    }

    public function test_changes_need_an_active_subscription(): void
    {
        Http::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('billing.interval'), ['interval' => 'yearly'])->assertNotFound();
        $this->actingAs($user)->post(route('billing.cancel'))->assertNotFound();
        $this->actingAs($user)->post(route('billing.resume'))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_deleting_a_team_cancels_its_subscription(): void
    {
        $user = $this->subscribedOwner();
        Http::fake(['api.stripe.com/v1/subscriptions/sub_123' => Http::response($this->subscription($user->currentTeam, 'canceled'))]);

        $user->delete();

        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/subscriptions/sub_123'));
        $this->assertSame(0, Team::count());
    }
}
