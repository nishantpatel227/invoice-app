<?php

namespace Tests\Feature;

use App\Mail\DocumentMail;
use App\Models\Activity;
use App\Models\Client;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\InvoiceReminder;
use App\Models\Payment;
use App\Models\Product;
use App\Models\RecurringProfile;
use App\Models\User;
use App\Services\StripeCheckout;
use App\Support\InvoiceTotals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BusinessFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private function owner(array $team = []): User
    {
        $user = User::factory()->create();
        if ($team) {
            $user->currentTeam->update($team);
        }

        return $user;
    }

    private function client(User $user, array $attrs = []): Client
    {
        return Client::factory()->create(['user_id' => $user->id, 'team_id' => $user->current_team_id, 'email' => 'client@example.com', ...$attrs]);
    }

    private function invoice(User $user, array $attrs = []): Invoice
    {
        return Invoice::factory()->create([
            'user_id' => $user->id, 'client_id' => $this->client($user)->id, 'status' => 'sent',
            'date' => today()->toDateString(), 'due_date' => today()->addDays(14)->toDateString(), 'total' => 500, 'currency' => 'CAD', ...$attrs,
        ]);
    }

    private function payload(Client $client, array $overrides = []): array
    {
        return [
            'client_id' => $client->id, 'invoice_number' => 'INV-90001', 'date' => today()->toDateString(),
            'due_date' => today()->addDays(14)->toDateString(), 'status' => 'draft', 'discount' => 0, 'shipping' => 0,
            'items' => [['description' => 'Design', 'quantity' => 2, 'rate' => 100, 'tax_code' => 'hst13']],
            ...$overrides,
        ];
    }

    // ---- Taxes ----

    public function test_line_taxes_are_calculated_on_the_server_per_tax(): void
    {
        $totals = InvoiceTotals::calculate([
            ['quantity' => 2, 'rate' => 100, 'tax_code' => 'hst13'],
            ['quantity' => 1, 'rate' => 100, 'tax_code' => 'gst_qst'],
            ['quantity' => 1, 'rate' => 50, 'tax_code' => 'none'],
        ], 10, 20);

        $this->assertSame(350.0, $totals['subtotal']);
        $this->assertSame(35.0, $totals['discount']);
        // After the 10% discount: HST 13% of 180, GST 5% of 90, QST 9.975% of 90
        $byName = collect($totals['taxes'])->pluck('amount', 'name');
        $this->assertSame(23.4, $byName['HST']);
        $this->assertSame(4.5, $byName['GST']);
        $this->assertSame(8.98, $byName['QST']);
        $this->assertSame(round(315 + 23.4 + 4.5 + 8.98 + 20, 2), $totals['total']);
    }

    public function test_saved_invoices_ignore_totals_sent_by_the_browser(): void
    {
        $user = $this->owner();
        $client = $this->client($user);

        $this->actingAs($user)->post(route('invoices.store'), $this->payload($client, ['total' => 1, 'subtotal' => 1]))->assertRedirect();

        $invoice = Invoice::firstWhere('invoice_number', 'INV-90001');
        $this->assertSame(200.0, $invoice->subtotal);
        $this->assertSame(26.0, $invoice->tax_total);
        $this->assertSame(226.0, $invoice->total);
        $this->assertSame('hst13', $invoice->items->first()->tax_code);
    }

    public function test_unknown_tax_codes_and_other_teams_products_are_rejected(): void
    {
        $user = $this->owner();
        $other = Product::create(['team_id' => User::factory()->create()->current_team_id, 'name' => 'Theirs', 'unit_price' => 5]);

        $this->actingAs($user)->post(route('invoices.store'), $this->payload($this->client($user), [
            'items' => [['description' => 'X', 'quantity' => 1, 'rate' => 1, 'tax_code' => 'vat20', 'product_id' => $other->id]],
        ]))->assertSessionHasErrors(['items.0.tax_code', 'items.0.product_id']);
    }

    public function test_the_editor_cannot_mark_an_invoice_paid(): void
    {
        $user = $this->owner();
        $this->actingAs($user)->post(route('invoices.store'), $this->payload($this->client($user), ['status' => 'paid']));

        $this->assertSame('sent', Invoice::first()->status);
    }

    // ---- Payments ----

    public function test_partial_payments_then_paid_in_full(): void
    {
        $user = $this->owner();
        $invoice = $this->invoice($user, ['total' => 500]);

        $this->actingAs($user)->post(route('payments.store', $invoice), ['amount' => 200, 'paid_at' => today()->toDateString(), 'method' => 'etransfer'])->assertRedirect();
        $invoice->refresh();
        $this->assertSame('sent', $invoice->status);
        $this->assertSame('partial', $invoice->display_status);
        $this->assertSame(300.0, $invoice->balance);

        // Can't record more than what's owed
        $this->actingAs($user)->post(route('payments.store', $invoice), ['amount' => 301, 'paid_at' => today()->toDateString(), 'method' => 'cash'])->assertSessionHasErrors('amount');

        $this->actingAs($user)->post(route('payments.store', $invoice), ['amount' => 300, 'paid_at' => today()->toDateString(), 'method' => 'cheque']);
        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertNotNull($invoice->paid_at);

        // Removing one reopens it
        $this->actingAs($user)->delete(route('payments.destroy', [$invoice, $invoice->payments->last()]));
        $this->assertSame('partial', $invoice->fresh()->display_status);
    }

    public function test_mark_paid_records_a_payment_for_the_balance(): void
    {
        $user = $this->owner();
        $invoice = $this->invoice($user, ['total' => 500]);
        $invoice->payments()->create(['team_id' => $invoice->team_id, 'amount' => 100, 'paid_at' => today(), 'method' => 'cash']);

        $this->actingAs($user)->put(route('invoices.updateStatus', $invoice), ['status' => 'paid']);

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame(400.0, (float) $invoice->payments()->reorder()->latest('id')->value('amount'));
        $this->assertSame(500.0, (float) $invoice->payments()->sum('amount'));
    }

    public function test_viewers_cannot_record_payments(): void
    {
        $owner = $this->owner();
        $invoice = $this->invoice($owner);
        $viewer = User::factory()->create();
        $owner->currentTeam->users()->attach($viewer, ['role' => 'viewer']);
        $viewer->forceFill(['current_team_id' => $owner->current_team_id])->save();

        $this->actingAs($viewer)->post(route('payments.store', $invoice), ['amount' => 10, 'paid_at' => today()->toDateString(), 'method' => 'cash'])->assertForbidden();
    }

    // ---- Email ----

    public function test_sending_queues_the_email_marks_it_sent_and_logs_it(): void
    {
        Mail::fake();
        $user = $this->owner();
        $invoice = $this->invoice($user, ['status' => 'draft']);

        $this->actingAs($user)->post(route('invoices.send', $invoice), [
            'to' => 'client@example.com', 'subject' => 'Your invoice', 'message' => 'Hi', 'attach_pdf' => true,
        ])->assertRedirect();

        Mail::assertQueued(DocumentMail::class, fn ($m) => $m->hasTo('client@example.com') && $m->doc->is($invoice) && ! $m->reminder);
        $this->assertSame('sent', $invoice->fresh()->status);
        $this->assertDatabaseHas('activity_log', ['subject_id' => $invoice->id, 'event' => 'emailed']);
    }

    public function test_the_email_has_the_pdf_and_the_private_link(): void
    {
        $user = $this->owner();
        $invoice = $this->invoice($user);

        $mail = new DocumentMail($invoice, 'Invoice', 'Hello there');
        $this->assertCount(1, $mail->attachments());
        $this->assertCount(0, (new DocumentMail($invoice, 'Invoice', 'Hi', attachPdf: false))->attachments());
        $mail->assertSeeInHtml($invoice->publicUrl());
        $mail->assertSeeInHtml('Hello there');
    }

    // ---- Portal ----

    public function test_clients_open_an_invoice_by_its_link_and_the_first_view_is_noted(): void
    {
        $user = $this->owner();
        $invoice = $this->invoice($user, ['quantity_label' => 'hours']);
        $token = $invoice->getRawOriginal('public_token');

        $this->get(route('portal.document', $token))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Portal/Document')->where('document.invoice_number', $invoice->invoice_number)
                ->where('document.quantity_label', 'hours')->where('canPay', false));
        $this->assertNotNull($invoice->fresh()->viewed_at);
        $this->assertSame('viewed', $invoice->fresh()->display_status);

        $this->get(route('portal.document', $token));
        $this->assertSame(1, Activity::where('subject_id', $invoice->id)->where('event', 'viewed')->count());

        $this->get(route('portal.pdf', $token))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_drafts_and_bad_tokens_are_not_found(): void
    {
        $user = $this->owner();
        $draft = $this->invoice($user, ['status' => 'draft']);

        $this->get(route('portal.document', $draft->getRawOriginal('public_token')))->assertNotFound();
        $this->get(route('portal.document', 'nope'))->assertNotFound();
        $this->get(route('portal.client', 'nope'))->assertNotFound();
    }

    public function test_someone_from_the_business_opening_the_link_is_not_a_view(): void
    {
        $user = $this->owner();
        $invoice = $this->invoice($user);

        $this->actingAs($user)->get(route('portal.document', $invoice->getRawOriginal('public_token')))->assertOk();
        $this->assertNull($invoice->fresh()->viewed_at);
    }

    public function test_client_portal_lists_only_that_clients_sent_documents(): void
    {
        $user = $this->owner();
        $client = $this->client($user);
        Invoice::factory()->create(['user_id' => $user->id, 'client_id' => $client->id, 'status' => 'sent', 'total' => 100]);
        Invoice::factory()->create(['user_id' => $user->id, 'client_id' => $client->id, 'status' => 'draft', 'total' => 100]);
        $this->invoice($user); // someone else's

        $this->get(route('portal.client', $client->getRawOriginal('portal_token')))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Portal/Client')->has('invoices', 1)->where('business.shows_involeaf', false));
    }

    public function test_tokens_are_never_sent_with_the_model(): void
    {
        $user = $this->owner();
        $invoice = $this->invoice($user);

        $this->assertArrayNotHasKey('public_token', $invoice->toArray());
        $this->assertArrayNotHasKey('portal_token', $invoice->client->toArray());
    }

    // ---- Stripe ----

    public function test_pay_now_creates_a_checkout_session_with_the_balance(): void
    {
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1'])]);
        $user = $this->owner(['stripe_secret' => 'sk_test_abc', 'stripe_webhook_secret' => 'whsec_abc']);
        $invoice = $this->invoice($user, ['total' => 250]);
        $invoice->payments()->create(['team_id' => $invoice->team_id, 'amount' => 50, 'paid_at' => today(), 'method' => 'cash']);

        $this->post(route('portal.pay', $invoice->getRawOriginal('public_token')))
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_1');

        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer sk_test_abc')
            && $r['line_items'][0]['price_data']['unit_amount'] === 20000
            && $r['metadata']['invoice_id'] == $invoice->id);
    }

    public function test_webhook_checks_the_signature_and_records_the_payment_once(): void
    {
        $user = $this->owner(['stripe_secret' => 'sk_test_abc', 'stripe_webhook_secret' => 'whsec_abc']);
        $invoice = $this->invoice($user, ['total' => 250]);
        $payload = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => 'cs_test_1', 'payment_status' => 'paid', 'amount_total' => 25000, 'payment_intent' => 'pi_1',
            'metadata' => ['invoice_id' => $invoice->id],
        ]]]);
        $sign = fn ($secret) => 't='.time().',v1='.hash_hmac('sha256', time().'.'.$payload, $secret);
        $post = fn ($sig) => $this->call('POST', route('stripe.webhook', $user->currentTeam), [], [], [], ['HTTP_STRIPE_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], $payload);

        $post($sign('whsec_wrong'))->assertStatus(400);
        $this->assertSame(0, Payment::count());

        $post($sign('whsec_abc'))->assertOk();
        $post($sign('whsec_abc'))->assertOk(); // Stripe retries

        $this->assertSame(1, Payment::count());
        $this->assertSame('stripe', Payment::first()->method);
        $this->assertSame('paid', $invoice->fresh()->status);
    }

    public function test_a_webhook_for_another_teams_invoice_is_ignored(): void
    {
        $user = $this->owner(['stripe_webhook_secret' => 'whsec_abc']);
        $theirs = $this->invoice(User::factory()->create());

        $result = app(StripeCheckout::class)->recordPayment($user->currentTeam, ['id' => 'cs_x', 'payment_status' => 'paid', 'amount_total' => 100, 'metadata' => ['invoice_id' => $theirs->id]]);

        $this->assertNull($result);
    }

    public function test_stripe_keys_are_encrypted_and_never_shown(): void
    {
        $user = $this->owner();

        $this->actingAs($user)->put(route('business.stripe'), ['stripe_secret' => 'sk_test_abc123', 'stripe_webhook_secret' => 'whsec_xyz'])->assertSessionHasNoErrors();

        $raw = \DB::table('teams')->where('id', $user->current_team_id)->value('stripe_secret');
        $this->assertNotSame('sk_test_abc123', $raw);
        $this->assertSame('sk_test_abc123', $user->currentTeam->fresh()->stripe_secret);
        $this->actingAs($user)->get(route('business.edit'))->assertDontSee('sk_test_abc123');
    }

    // ---- Estimates ----

    public function test_estimates_are_separate_from_invoices_and_convert_to_one(): void
    {
        $user = $this->owner();
        $client = $this->client($user);

        $this->actingAs($user)->post(route('estimates.store'), $this->payload($client, [
            'invoice_number' => 'EST-00001', 'status' => 'sent', 'valid_until' => today()->addDays(30)->toDateString(), 'due_date' => null,
        ]))->assertRedirect();
        $estimate = Estimate::firstWhere('invoice_number', 'EST-00001');
        $this->assertNotNull($estimate);
        $this->assertSame(0, Invoice::count());

        $this->actingAs($user)->post(route('estimates.convert', $estimate))->assertRedirect();

        $invoice = Invoice::first();
        $this->assertSame('draft', $invoice->status);
        $this->assertSame($estimate->id, $invoice->estimate_id);
        $this->assertSame(226.0, $invoice->total);
        $this->assertSame('accepted', $estimate->fresh()->status);
        $this->assertSame('converted', $estimate->fresh()->display_status);
    }

    public function test_estimate_and_invoice_numbers_cannot_clash(): void
    {
        $user = $this->owner();
        $client = $this->client($user);
        $this->invoice($user, ['invoice_number' => 'X-1']);

        $this->actingAs($user)->post(route('estimates.store'), $this->payload($client, ['invoice_number' => 'X-1']))
            ->assertSessionHasErrors('invoice_number');
    }

    public function test_clients_accept_an_estimate_from_the_link(): void
    {
        $user = $this->owner();
        $estimate = Estimate::factory()->create(['user_id' => $user->id, 'client_id' => $this->client($user)->id, 'status' => 'sent', 'invoice_number' => 'EST-00009']);

        $this->post(route('portal.respond', $estimate->getRawOriginal('public_token')), ['decision' => 'accepted'])->assertRedirect();

        $this->assertSame('accepted', $estimate->fresh()->status);
        $this->assertDatabaseHas('activity_log', ['subject_id' => $estimate->id, 'event' => 'accepted']);

        // Only once
        $this->post(route('portal.respond', $estimate->getRawOriginal('public_token')), ['decision' => 'declined'])->assertNotFound();
    }

    public function test_estimates_cannot_be_opened_as_invoices(): void
    {
        $user = $this->owner();
        $estimate = Estimate::factory()->create(['user_id' => $user->id, 'client_id' => $this->client($user)->id, 'status' => 'draft']);

        $this->actingAs($user)->get(route('invoices.show', $estimate->id))->assertNotFound();
        $this->actingAs($user)->get(route('estimates.show', $estimate))->assertOk();
    }

    // ---- Reminders ----

    public function test_overdue_reminders_follow_the_schedule_and_go_once(): void
    {
        Mail::fake();
        $user = $this->owner(['reminders_enabled' => true, 'reminder_days' => [3, 10]]);
        $late = $this->invoice($user, ['due_date' => today()->subDays(4)->toDateString(), 'date' => today()->subDays(20)->toDateString()]);
        $justLate = $this->invoice($user, ['due_date' => today()->subDay()->toDateString(), 'date' => today()->subDays(20)->toDateString()]);

        $this->artisan('invoices:send-reminders')->assertSuccessful();
        $this->artisan('invoices:send-reminders')->assertSuccessful();

        Mail::assertQueuedCount(1);
        Mail::assertQueued(DocumentMail::class, fn ($m) => $m->doc->is($late) && $m->reminder);
        $this->assertSame(3, InvoiceReminder::where('invoice_id', $late->id)->value('days_overdue'));
        $this->assertFalse(InvoiceReminder::where('invoice_id', $justLate->id)->exists());
    }

    public function test_no_reminders_when_turned_off(): void
    {
        Mail::fake();
        $user = $this->owner(['reminders_enabled' => false]);
        $this->invoice($user, ['due_date' => today()->subDays(30)->toDateString(), 'date' => today()->subDays(40)->toDateString()]);

        $this->artisan('invoices:send-reminders');

        Mail::assertNothingQueued();
    }

    // ---- Recurring ----

    public function test_recurring_invoices_are_made_on_schedule(): void
    {
        Mail::fake();
        $user = $this->owner();
        $invoice = $this->invoice($user, ['discount' => 0, 'shipping' => 0]);
        $invoice->items()->create(['description' => 'Hosting', 'quantity' => 1, 'rate' => 50, 'amount' => 50, 'tax_code' => 'hst13']);

        $this->actingAs($user)->post(route('recurring.store', $invoice), [
            'frequency' => 'month', 'next_run_on' => today()->toDateString(), 'auto_send' => true,
        ])->assertSessionHasNoErrors();
        $profile = RecurringProfile::first();

        $this->artisan('invoices:run-recurring')->assertSuccessful();

        $made = Invoice::where('recurring_profile_id', $profile->id)->where('id', '!=', $invoice->id)->first();
        $this->assertNotNull($made);
        $this->assertSame('sent', $made->status);
        $this->assertSame(56.5, $made->total);
        $this->assertSame(today()->addMonthNoOverflow()->toDateString(), $profile->fresh()->next_run_on->toDateString());
        Mail::assertQueued(DocumentMail::class, fn ($m) => $m->doc->is($made));

        // Nothing more today
        $this->artisan('invoices:run-recurring');
        $this->assertSame(1, $profile->fresh()->invoices_created);
    }

    public function test_recurring_invoice_stays_a_draft_if_the_client_has_no_email(): void
    {
        Mail::fake();
        $user = $this->owner();
        $invoice = $this->invoice($user);
        $invoice->client->update(['email' => null]);
        $invoice->items()->create(['description' => 'Hosting', 'quantity' => 1, 'rate' => 50, 'amount' => 50, 'tax_code' => 'none']);
        $this->actingAs($user)->post(route('recurring.store', $invoice), [
            'frequency' => 'month', 'next_run_on' => today()->toDateString(), 'auto_send' => true,
        ])->assertSessionHasNoErrors();
        $this->artisan('invoices:run-recurring')->assertSuccessful();
        $made = RecurringProfile::sole()->lastInvoice;
        $this->assertSame('draft', $made->status);
        $this->assertNull($made->sent_at);
        Mail::assertNothingQueued();
    }

    public function test_paused_schedules_make_nothing(): void
    {
        $user = $this->owner();
        $invoice = $this->invoice($user);
        $this->actingAs($user)->post(route('recurring.store', $invoice), ['frequency' => 'week', 'next_run_on' => today()->toDateString()]);
        $profile = RecurringProfile::first();

        $this->actingAs($user)->post(route('recurring.toggle', $profile));
        $this->artisan('invoices:run-recurring');

        $this->assertSame(1, Invoice::count());
    }

    // ---- Reports ----

    public function test_reports_summarise_money_and_tax(): void
    {
        $user = $this->owner();
        $client = $this->client($user);
        $this->actingAs($user)->post(route('invoices.store'), $this->payload($client, ['status' => 'sent']));
        $invoice = Invoice::first();
        $invoice->payments()->create(['team_id' => $invoice->team_id, 'amount' => 100, 'paid_at' => today(), 'method' => 'cash']);

        $this->actingAs($user)->get(route('reports.index', ['preset' => 'year']))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Reports/Index')
                ->where('summary.invoiced', 226)
                ->where('summary.collected', 100)
                ->where('summary.tax', 26)
                ->where('summary.outstanding', 126)
                ->where('tax.0.name', 'HST')
                ->where('tax.0.taxable', 200));
    }

    public function test_csv_exports_download_and_neutralise_formulas(): void
    {
        $user = $this->owner();
        $this->invoice($user, ['status' => 'sent'])->client->update(['name' => '=HYPERLINK("x")']);

        $response = $this->actingAs($user)->get(route('reports.export', ['report' => 'invoices', 'preset' => 'year']));
        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $csv = $response->streamedContent();
        $this->assertStringContainsString('Number,Client', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);

        $this->actingAs($user)->get(route('reports.export', ['report' => 'nope']))->assertNotFound();
        foreach (['payments', 'tax', 'aging', 'clients'] as $report) {
            $this->actingAs($user)->get(route('reports.export', ['report' => $report]))->assertOk();
        }
    }

    // ---- Settings and catalogue ----

    public function test_business_settings_change_numbering_and_defaults(): void
    {
        $user = $this->owner();

        $this->actingAs($user)->put(route('business.update'), [
            'name' => 'Northwind Studio', 'province' => 'ON', 'country' => 'Canada', 'tax_number' => '123456789RT0001',
            'default_currency' => 'cad', 'default_terms_days' => 30, 'default_tax_code' => 'hst13',
            'invoice_prefix' => 'NW-{YYYY}-', 'estimate_prefix' => 'Q-', 'number_padding' => 4,
            'reminders_enabled' => true, 'reminder_days' => [10, 3, 3],
        ])->assertSessionHasNoErrors();

        $team = $user->currentTeam->fresh();
        $this->assertSame('CAD', $team->default_currency);
        $this->assertSame([3, 10], $team->reminder_days);
        $this->assertSame('NW-'.now()->year.'-0001', Invoice::nextNumberFor($team->id));
        $this->assertSame('Q-0001', Estimate::nextNumberFor($team->id));

        $this->actingAs($user)->get(route('invoices.create'))
            ->assertInertia(fn ($page) => $page->where('defaults.tax_code', 'hst13')->where('defaults.terms_days', 30));
    }

    public function test_logo_upload_and_only_owners_change_settings(): void
    {
        Storage::fake('public');
        $owner = $this->owner();

        $this->actingAs($owner)->post(route('business.logo'), ['logo' => UploadedFile::fake()->image('logo.png', 400, 120)])->assertSessionHasNoErrors();
        $path = $owner->currentTeam->fresh()->logo_path;
        Storage::disk('public')->assertExists($path);

        $accountant = User::factory()->create();
        $owner->currentTeam->users()->attach($accountant, ['role' => 'accountant']);
        $accountant->forceFill(['current_team_id' => $owner->current_team_id])->save();
        $this->actingAs($accountant)->put(route('business.update'), ['name' => 'Hijack'])->assertForbidden();
        $this->actingAs($accountant)->get(route('business.edit'))->assertOk();
    }

    public function test_products_belong_to_the_team(): void
    {
        $user = $this->owner();

        $this->actingAs($user)->post(route('products.store'), ['name' => 'Logo design', 'unit_price' => 750, 'unit' => 'item', 'tax_code' => 'hst13'])->assertSessionHasNoErrors();
        $product = Product::first();
        $this->assertSame($user->current_team_id, $product->team_id);

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->put(route('products.update', $product), ['name' => 'Mine', 'unit_price' => 1])->assertNotFound();
        $this->actingAs($stranger)->get(route('products.index'))->assertInertia(fn ($page) => $page->has('products', 0));
    }

    public function test_dashboard_counts_partial_payments_as_collected(): void
    {
        $user = $this->owner();
        $invoice = $this->invoice($user, ['total' => 500]);
        $invoice->payments()->create(['team_id' => $invoice->team_id, 'amount' => 150, 'paid_at' => today(), 'method' => 'cash']);

        $this->actingAs($user)->get(route('dashboard', ['period' => 'month']))
            ->assertInertia(fn ($page) => $page->where('kpis.collected.value', 150)->where('kpis.outstanding.value', 350));
    }
}
