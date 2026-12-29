<?php

namespace Tests\Feature;

use App\Mail\DocumentMail;
use App\Mail\InvoicePaymentMail;
use App\Models\Client;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Support\InvoicePdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The stable pay link on invoice PDFs and emails, and Stripe Checkout behind it (issue #35). Stripe is faked. */
class PayLinksTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->user = User::factory()->create();
        $this->user->currentTeam->update(['stripe_secret' => 'sk_test_biz', 'stripe_webhook_secret' => 'whsec_biz']);
    }

    private function invoice(array $attrs = []): Invoice
    {
        return Invoice::factory()->create([
            'user_id' => $this->user->id, 'status' => 'sent', 'total' => 250, 'currency' => 'CAD',
            'date' => today()->toDateString(), 'due_date' => today()->addDays(14)->toDateString(), ...$attrs,
        ]);
    }

    private function token(Invoice $invoice): string
    {
        return $invoice->getRawOriginal('public_token');
    }

    private function fakeCheckout(string $id = 'cs_1'): void
    {
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => $id, 'url' => "https://checkout.stripe.com/c/pay/{$id}"])]);
    }

    private function webhook(array $event)
    {
        $payload = json_encode($event);
        $t = time();

        return $this->call('POST', route('stripe.webhook', $this->user->currentTeam), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$t},v1=".hash_hmac('sha256', "{$t}.{$payload}", 'whsec_biz'),
        ], $payload);
    }

    // ---- The pay link ----

    public function test_the_pay_link_goes_to_checkout_for_what_is_owed_now(): void
    {
        $this->fakeCheckout();
        $invoice = $this->invoice();
        $invoice->payments()->create(['team_id' => $invoice->team_id, 'amount' => 100, 'paid_at' => today(), 'method' => 'cash']);

        $this->get(route('portal.pay-link', $this->token($invoice)))->assertRedirect('https://checkout.stripe.com/c/pay/cs_1');

        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer sk_test_biz')
            && $r['line_items'][0]['price_data']['unit_amount'] === 15000
            && $r['metadata']['invoice_id'] == $invoice->id
            && (int) $r['expires_at'] > now()->addHours(22)->timestamp);
        $invoice->refresh();
        $this->assertSame('cs_1', $invoice->checkout_session_id);
        $this->assertSame(15000, (int) $invoice->checkout_amount);
    }

    public function test_clicking_again_reuses_the_open_session(): void
    {
        $this->fakeCheckout();
        $invoice = $this->invoice();

        $this->get(route('portal.pay-link', $this->token($invoice)))->assertRedirect('https://checkout.stripe.com/c/pay/cs_1');
        $this->post(route('portal.pay', $this->token($invoice)))->assertRedirect('https://checkout.stripe.com/c/pay/cs_1');

        Http::assertSentCount(1);
    }

    public function test_a_new_amount_closes_the_old_session_before_opening_another(): void
    {
        Http::fake([
            'api.stripe.com/v1/checkout/sessions/cs_old/expire' => Http::response(['id' => 'cs_old', 'status' => 'expired']),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_new', 'url' => 'https://checkout.stripe.com/c/pay/cs_new']),
        ]);
        $invoice = $this->invoice();
        $invoice->forceFill(['checkout_session_id' => 'cs_old', 'checkout_url' => 'https://checkout.stripe.com/c/pay/cs_old', 'checkout_amount' => 30000, 'checkout_expires_at' => now()->addHours(5)])->save();

        $this->get(route('portal.pay-link', $this->token($invoice)))->assertRedirect('https://checkout.stripe.com/c/pay/cs_new');

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/checkout/sessions/cs_old/expire'));
        $this->assertSame('cs_new', $invoice->fresh()->checkout_session_id);
    }

    public function test_checkout_is_not_replaced_while_an_old_session_might_still_accept_payment(): void
    {
        Http::fake([
            'api.stripe.com/v1/checkout/sessions/cs_old/expire' => Http::response([], 503),
            'api.stripe.com/v1/checkout/sessions/cs_old' => Http::response(['status' => 'open']),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_new', 'url' => 'https://checkout.stripe.com/c/pay/cs_new']),
        ]);
        $invoice = $this->invoice();
        $invoice->forceFill(['checkout_session_id' => 'cs_old', 'checkout_amount' => 30000])->save();
        $this->get(route('portal.pay-link', $this->token($invoice)))->assertRedirect(route('portal.document', $this->token($invoice)));
        Http::assertSentCount(2);
        $this->assertSame('cs_old', $invoice->fresh()->checkout_session_id);
    }

    public function test_delayed_payment_requires_confirmation_and_retries_are_safe(): void
    {
        $invoice = $this->invoice();
        $session = ['id' => 'cs_delayed', 'metadata' => ['invoice_id' => $invoice->id], 'payment_status' => 'unpaid', 'amount_total' => 25000];
        $this->webhook(['type' => 'checkout.session.completed', 'data' => ['object' => $session]])->assertOk();
        $this->assertSame('sent', $invoice->fresh()->status);
        $session['payment_status'] = 'paid';
        $event = ['type' => 'checkout.session.async_payment_succeeded', 'data' => ['object' => $session]];
        $this->webhook($event)->assertOk();
        $this->webhook($event)->assertOk();
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame(1, $invoice->payments()->count());
    }

    public function test_a_session_that_was_just_paid_is_not_replaced(): void
    {
        Http::fake([
            'api.stripe.com/v1/checkout/sessions/cs_old/expire' => Http::response(['error' => ['message' => 'Session is complete']], 400),
            'api.stripe.com/v1/checkout/sessions/cs_old' => Http::response(['id' => 'cs_old', 'status' => 'complete']),
        ]);
        $invoice = $this->invoice();
        $invoice->forceFill(['checkout_session_id' => 'cs_old', 'checkout_amount' => 25000, 'checkout_expires_at' => now()->addMinutes(5)])->save();

        $this->get(route('portal.pay-link', $this->token($invoice)))
            ->assertRedirect(route('portal.document', $this->token($invoice)))
            ->assertSessionHas('inertia.flash_data.toast.message', 'Your payment is going through. This page updates once Stripe confirms it.');

        Http::assertNotSent(fn (Request $r) => $r->url() === 'https://api.stripe.com/v1/checkout/sessions');
    }

    public function test_a_paid_invoice_says_so_instead_of_taking_another_payment(): void
    {
        Http::fake();
        $invoice = $this->invoice(['status' => 'paid', 'amount_paid' => 250]);

        $this->get(route('portal.pay-link', $this->token($invoice)))
            ->assertRedirect(route('portal.document', $this->token($invoice)))
            ->assertSessionHas('inertia.flash_data.toast.message', 'This invoice is already paid. Thank you!');
        $this->post(route('portal.pay', $this->token($invoice)))->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_without_online_payments_the_link_shows_the_invoice_with_a_note(): void
    {
        Http::fake();
        $invoice = $this->invoice();
        $note = 'Online payment isn’t available for this invoice. Contact '.$this->user->currentTeam->name.' to pay another way.';

        // Stripe disconnected
        $this->user->currentTeam->update(['stripe_secret' => null, 'stripe_webhook_secret' => null]);
        $this->get(route('portal.pay-link', $this->token($invoice)))->assertSessionHas('inertia.flash_data.toast.message', $note);

        // Keys saved, but the team is on the free plan
        $this->user->currentTeam->update(['stripe_secret' => 'sk_test_biz', 'stripe_webhook_secret' => 'whsec_biz', 'trial_ends_at' => now()->subDay()]);
        $this->get(route('portal.pay-link', $this->token($invoice)))
            ->assertRedirect(route('portal.document', $this->token($invoice)))
            ->assertSessionHas('inertia.flash_data.toast.message', $note);

        Http::assertNothingSent();
    }

    public function test_drafts_deleted_invoices_and_estimates_have_no_pay_link(): void
    {
        Http::fake();
        $draft = $this->invoice(['status' => 'draft']);
        $deleted = $this->invoice();
        $deleted->delete();
        $estimate = Estimate::factory()->create(['user_id' => $this->user->id, 'status' => 'sent']);

        $this->get(route('portal.pay-link', $this->token($draft)))->assertNotFound();
        $this->get(route('portal.pay-link', $this->token($deleted)))->assertNotFound();
        $this->get(route('portal.pay-link', $estimate->getRawOriginal('public_token')))->assertNotFound();
        $this->get(route('portal.pay-link', 'no-such-token'))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_stripe_being_down_shows_the_invoice_with_a_message(): void
    {
        Http::fake(['api.stripe.com/*' => Http::response(['error' => ['message' => 'down']], 500)]);
        $invoice = $this->invoice();

        $this->get(route('portal.pay-link', $this->token($invoice)))
            ->assertRedirect(route('portal.document', $this->token($invoice)))
            ->assertSessionHas('inertia.flash_data.toast.type', 'error');
    }

    // ---- PDF, email and the invoice page ----

    public function test_the_pdf_links_to_paying_online_or_viewing_or_nothing(): void
    {
        $payable = $this->invoice();
        $this->assertSame(['url' => $payable->payUrl(), 'pay' => true], InvoicePdf::onlineLink($payable));
        $this->assertStringEndsWith('/i/'.$this->token($payable).'/pay', $payable->payUrl());

        $html = view('invoices.print', ['invoice' => $payable->load('items', 'payments'), 'business' => ['name' => 'Biz', 'address' => []], 'logo' => null,
            'taxLabels' => collect(), 'link' => InvoicePdf::onlineLink($payable), 'guest' => false])->render();
        $this->assertStringContainsString('Pay $250.00 by card at', $html);
        $this->assertStringContainsString($payable->payUrl(), $html);

        $this->user->currentTeam->update(['stripe_secret' => null]);
        $viewOnly = $this->invoice()->fresh();
        $this->assertSame(['url' => $viewOnly->publicUrl(), 'pay' => false], InvoicePdf::onlineLink($viewOnly));

        $this->assertNull(InvoicePdf::onlineLink($this->invoice(['status' => 'draft'])));
        $this->assertNull(InvoicePdf::onlineLink($this->invoice(['status' => 'paid', 'amount_paid' => 250])));

        $this->user->currentTeam->update(['trial_ends_at' => now()->subDay()]); // free plan: no client portal
        $this->assertNull(InvoicePdf::onlineLink($this->invoice()->fresh()));
    }

    public function test_the_email_button_pays_and_the_invoice_page_is_a_text_link(): void
    {
        $invoice = $this->invoice()->load('team');

        $html = (new DocumentMail($invoice, 'Hi', 'Hi'))->render();
        $this->assertStringContainsString('Pay $250.00 online', $html);
        $this->assertStringContainsString($invoice->payUrl(), $html);
        $this->assertStringContainsString('view the invoice online', $html);

        $invoice->team->update(['stripe_secret' => null]);
        $html = (new DocumentMail($invoice->fresh()->load('team'), 'Hi', 'Hi'))->render();
        $this->assertStringContainsString('View invoice', $html);
        $this->assertStringNotContainsString('/pay', $html);
    }

    public function test_the_invoice_page_offers_the_pay_link_to_copy(): void
    {
        $invoice = $this->invoice();

        $this->actingAs($this->user)->get(route('invoices.show', $invoice))
            ->assertInertia(fn ($page) => $page->where('payUrl', $invoice->payUrl()));

        $paid = $this->invoice(['status' => 'paid', 'amount_paid' => 250]);
        $this->actingAs($this->user)->get(route('invoices.show', $paid))->assertInertia(fn ($page) => $page->where('payUrl', null));
    }

    public function test_paid_webhook_queues_one_owner_notice_and_one_customer_pdf_even_when_retried(): void
    {
        Mail::fake();
        $invoice = $this->invoice(['to_email' => 'customer@example.test']);
        $event = ['type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => 'cs_mail', 'payment_status' => 'paid', 'amount_total' => 25000, 'currency' => 'cad',
            'metadata' => ['invoice_id' => $invoice->id],
        ]]];
        $this->webhook($event)->assertOk();
        $this->webhook($event)->assertOk();
        Mail::assertQueuedCount(2);
        Mail::assertQueued(InvoicePaymentMail::class, fn ($m) => $m->forOwner && $m->hasTo($this->user->email)
            && ! $m->hasTo('customer@example.test') && ! $m->attachments() && str_contains($m->render(), 'Payment received')
            && ! $m->hasReplyTo($this->user->email));
        Mail::assertQueued(InvoicePaymentMail::class, function ($m) use ($invoice) {
            if ($m->forOwner) {
                return false;
            }
            $this->assertTrue($m->hasTo('customer@example.test'));
            $this->assertFalse($m->hasTo($this->user->email));
            $this->assertSame($invoice->invoice_number, $m->receipt['number']);
            $this->assertStringContainsString('Paid in full', $m->render());
            $this->assertSame('$0.00', $m->receipt['balance']);
            $this->assertSame('$250.00', $m->receipt['amount']);
            // From the business, and a reply reaches it
            $this->assertTrue($m->hasFrom(config('mail.from.address'), $invoice->team->name));
            $this->assertTrue($m->hasReplyTo($invoice->team->business_email ?: $this->user->email));
            $this->assertCount(1, $m->attachments());
            $this->assertStringStartsWith('%PDF-', $m->pdfBytes());

            return true;
        });
    }

    public function test_partial_receipt_preserves_its_balance_and_skips_unpaid_events(): void
    {
        Mail::fake();
        $invoice = $this->invoice(['to_email' => 'customer@example.test']);
        $session = ['id' => 'cs_first', 'payment_status' => 'unpaid', 'amount_total' => 7500, 'metadata' => ['invoice_id' => $invoice->id]];
        $this->webhook(['type' => 'checkout.session.completed', 'data' => ['object' => $session]])->assertOk();
        Mail::assertNothingQueued();
        $session['payment_status'] = 'paid';
        $this->webhook(['type' => 'checkout.session.async_payment_succeeded', 'data' => ['object' => $session]])->assertOk();
        $invoice->payments()->create(['team_id' => $invoice->team_id, 'amount' => 175, 'paid_at' => today(), 'method' => 'cash']);
        Mail::assertQueuedCount(2);
        Mail::assertQueued(InvoicePaymentMail::class, fn ($m) => ! $m->forOwner && $m->receipt['balance'] === '$175.00'
            && str_contains($m->render(), 'Balance due $175.00'));
    }

    public function test_no_customer_email_still_notifies_the_owner_without_using_checkout_email(): void
    {
        Mail::fake();
        $invoice = $this->invoice(['to_email' => null]);
        $this->webhook(['type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => 'cs_without_email', 'payment_status' => 'paid', 'amount_total' => 25000,
            'customer_email' => 'other@example.test', 'metadata' => ['invoice_id' => $invoice->id],
        ]]])->assertOk();
        Mail::assertQueuedCount(1);
        Mail::assertQueued(InvoicePaymentMail::class, fn ($m) => $m->forOwner && $m->hasTo($this->user->email));
    }

    public function test_receipts_respect_the_saved_clients_email_preference(): void
    {
        Mail::fake();
        $client = Client::factory()->create([
            'team_id' => $this->user->current_team_id, 'user_id' => $this->user->id,
            'email' => 'client@example.test', 'receive_email' => false,
        ]);
        $invoice = $this->invoice(['client_id' => $client->id]);
        $this->webhook(['type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => 'cs_opt_out', 'payment_status' => 'paid', 'amount_total' => 25000,
            'metadata' => ['invoice_id' => $invoice->id],
        ]]])->assertOk();
        Mail::assertQueuedCount(1);
        Mail::assertQueued(InvoicePaymentMail::class, fn ($m) => $m->forOwner && $m->hasTo($this->user->email));
        $this->assertSame('paid', $invoice->fresh()->status);
    }

    // ---- Webhook ----

    public function test_a_payment_is_recorded_once_and_the_open_session_is_cleared(): void
    {
        $invoice = $this->invoice();
        $invoice->forceFill(['checkout_session_id' => 'cs_1', 'checkout_amount' => 25000, 'checkout_expires_at' => now()->addDay()])->save();
        $event = ['type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => 'cs_1', 'payment_status' => 'paid', 'amount_total' => 25000, 'payment_intent' => 'pi_1', 'metadata' => ['invoice_id' => $invoice->id],
        ]]];

        $this->webhook($event)->assertOk();
        $this->webhook($event)->assertOk(); // Stripe retries

        $this->assertSame(1, Payment::count());
        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertNull($invoice->checkout_session_id);
    }

    public function test_money_that_arrived_is_recorded_even_on_a_deleted_invoice(): void
    {
        $invoice = $this->invoice();
        $invoice->delete();

        $this->webhook(['type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => 'cs_2', 'payment_status' => 'paid', 'amount_total' => 25000, 'metadata' => ['invoice_id' => $invoice->id],
        ]]])->assertOk();

        $this->assertSame(1, Payment::where('invoice_id', $invoice->id)->count());
        $this->assertSame(250.0, (float) Invoice::withTrashed()->find($invoice->id)->amount_paid);
    }

    public function test_an_expired_session_is_forgotten(): void
    {
        $invoice = $this->invoice();
        $invoice->forceFill(['checkout_session_id' => 'cs_3', 'checkout_amount' => 25000, 'checkout_expires_at' => now()->addHour()])->save();

        $this->webhook(['type' => 'checkout.session.expired', 'data' => ['object' => ['id' => 'cs_3', 'status' => 'expired']]])->assertOk();

        $this->assertNull($invoice->fresh()->checkout_session_id);
    }
}
