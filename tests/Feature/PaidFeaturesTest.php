<?php

namespace Tests\Feature;

use App\Mail\DocumentMail;
use App\Mail\StatementMail;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use App\Support\ClientStatement;
use App\Support\InvoicePdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** Deposits (#85), late fees (#86), the reminder before the due date (#87), statements (#88) and files (#89). */
class PaidFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Storage::fake('local');
        $this->user = User::factory()->create();
        $this->team(['plan' => 'paid']);
        $this->actingAs($this->user);
    }

    private function team(array $attrs): void
    {
        $this->user->currentTeam->forceFill($attrs)->save();
    }

    private function payload(array $overrides = []): array
    {
        return [
            'to_name' => 'Bob', 'to_email' => 'bob@example.com', 'invoice_number' => 'X-'.fake()->unique()->numberBetween(1, 99999), 'status' => 'sent',
            'date' => today()->toDateString(), 'due_date' => today()->addDays(14)->toDateString(),
            'items' => [['description' => 'Work', 'quantity' => 1, 'rate' => 1000, 'tax_code' => 'none']], ...$overrides,
        ];
    }

    private function invoice(array $overrides = []): Invoice
    {
        $this->post(route('invoices.store'), $this->payload($overrides))->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    private function late(int $days, array $overrides = []): Invoice
    {
        return $this->invoice(['date' => today()->subDays($days + 14)->toDateString(), 'due_date' => today()->subDays($days)->toDateString(), ...$overrides]);
    }

    private function pay(Invoice $invoice, float $amount): void
    {
        $this->post(route('payments.store', $invoice), ['amount' => $amount, 'paid_at' => today()->toDateString(), 'method' => 'cash'])->assertSessionHasNoErrors();
    }

    // ---- Deposits ----

    public function test_a_deposit_is_asked_for_first_and_then_the_balance(): void
    {
        $this->team(['stripe_secret' => 'sk_test_biz', 'stripe_webhook_secret' => 'whsec_biz']);
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::sequence()->push(['id' => 'cs_1', 'url' => 'https://s/1'])->push(['id' => 'cs_2', 'url' => 'https://s/2']),
            'api.stripe.com/v1/checkout/sessions/cs_1/expire' => Http::response(['status' => 'expired'])]);
        $invoice = $this->invoice(['deposit' => 30, 'deposit_type' => 'percent']);
        $link = route('portal.pay-link', $invoice->getRawOriginal('public_token'));

        $this->assertSame(300.0, $invoice->deposit_due);
        $mail = (new DocumentMail($invoice, 's', 'b'))->render();
        $this->assertStringContainsString('Deposit due now', $mail);
        $this->assertStringContainsString('Pay $300.00 online', $mail);
        $this->assertStringContainsString('Balance due later: $700.00', $mail);
        $this->get($link)->assertRedirect('https://s/1');

        $this->pay($invoice, 100);
        $this->assertSame(200.0, $invoice->fresh()->deposit_due);
        $this->pay($invoice, 200);
        $invoice->refresh();
        $this->assertSame([0.0, 700.0, 'partial'], [$invoice->deposit_due, $invoice->amountDueNow(), $invoice->display_status]);
        $this->get($link)->assertRedirect('https://s/2');

        $asked = collect(Http::recorded())->map(fn ($r) => $r[0])->filter(fn (Request $r) => isset($r['line_items']))->map(fn ($r) => $r['line_items'][0]['price_data'])->values();
        $this->assertSame([30000, 70000], $asked->pluck('unit_amount')->all());
        $this->assertStringStartsWith('Deposit for Invoice', $asked[0]['product_data']['name']);
        $this->assertStringStartsWith('Invoice', $asked[1]['product_data']['name']);
    }

    public function test_the_whole_amount_is_due_once_the_due_date_passes_or_when_the_deposit_covers_it(): void
    {
        $this->assertSame(1000.0, $this->late(1, ['deposit' => 50])->amountDueNow());
        $this->assertSame(0.0, $this->invoice(['deposit' => 5000, 'deposit_type' => 'amount'])->deposit_due);
        $this->assertSame(0.0, $this->invoice(['deposit' => 100])->deposit_due);
        $this->assertSame(500.0, $this->invoice(['deposit' => 50, 'due_date' => today()->toDateString()])->deposit_due);
        $this->post(route('invoices.store'), $this->payload(['deposit' => 101]))->assertSessionHasErrors('deposit');
        $this->post(route('invoices.store'), $this->payload(['deposit' => -1]))->assertSessionHasErrors('deposit');
    }

    public function test_the_free_plan_keeps_a_saved_deposit_but_cannot_add_or_change_one(): void
    {
        $invoice = $this->invoice(['deposit' => 30, 'deposit_type' => 'percent']);
        $same = $this->payload(['invoice_number' => $invoice->invoice_number, 'deposit' => 30, 'deposit_type' => 'percent']);
        $this->team(['plan' => 'free', 'trial_ends_at' => null]);

        $this->put(route('invoices.update', $invoice), $same)->assertSessionHasNoErrors();
        $this->assertSame(300.0, $invoice->fresh()->deposit_due);
        $this->put(route('invoices.update', $invoice), [...$same, 'deposit' => 40])->assertSessionHasErrors('deposit');
        $this->post(route('invoices.store'), $this->payload(['deposit' => 10]))->assertSessionHasErrors('deposit');
        $this->put(route('invoices.update', $invoice), [...$same, 'deposit' => 0])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $invoice->fresh()->deposit_due);
    }

    // ---- Late fees ----

    public function test_a_late_fee_joins_the_total_survives_edits_and_can_be_removed(): void
    {
        $invoice = $this->late(5);
        $this->pay($invoice, 1000 - 200);
        $this->post(route('late-fee.store', $invoice), ['amount' => 25])->assertSessionHasNoErrors();
        $this->post(route('late-fee.store', $invoice), ['amount' => 25]); // once only
        $this->assertSame([1025.0, 25.0, 225.0], array_values($invoice->fresh()->only('total', 'late_fee', 'balance')));

        $items = [['description' => 'Work', 'quantity' => 2, 'rate' => 1000, 'tax_code' => 'none']];
        $this->put(route('invoices.update', $invoice), $this->payload(['invoice_number' => $invoice->invoice_number, 'date' => $invoice->date->toDateString(), 'due_date' => $invoice->due_date->toDateString(), 'items' => $items]))->assertSessionHasNoErrors();
        $this->assertSame(2025.0, $invoice->fresh()->total);

        $this->pay($invoice, 1200); // all but the fee
        $this->delete(route('late-fee.destroy', $invoice));
        $this->assertSame([2000.0, 0.0, 'paid'], array_values($invoice->fresh()->only('total', 'late_fee', 'status')));
    }

    public function test_late_fees_are_only_for_overdue_invoices_on_the_paid_plan(): void
    {
        $open = $this->invoice();
        $this->post(route('late-fee.store', $open), ['amount' => 25]);
        $this->assertSame(0.0, $open->fresh()->late_fee);

        $late = $this->late(5);
        $this->team(['plan' => 'free', 'trial_ends_at' => null]);
        $this->post(route('late-fee.store', $late), ['amount' => 25]);
        $this->assertSame(0.0, $late->fresh()->late_fee);
        $this->actingAs(User::factory()->create())->post(route('late-fee.store', $late), ['amount' => 25]);
        $this->assertSame(0.0, $late->fresh()->late_fee);
    }

    public function test_automatic_late_fees_never_reach_back_and_are_charged_once(): void
    {
        $old = $this->late(9);
        $today = $this->late(7);
        $soon = $this->late(6);
        $this->artisan('invoices:charge-late-fees'); // off by default
        $this->assertSame(0.0, $today->fresh()->late_fee);

        $settings = [
            'name' => 'Biz', 'default_currency' => 'CAD', 'default_terms_days' => 14, 'invoice_prefix' => 'INV-', 'estimate_prefix' => 'EST-', 'number_padding' => 5,
            'late_fee_auto' => true, 'late_fee_type' => 'percent', 'late_fee_days' => 7,
        ];
        $this->put(route('business.update'), $settings)->assertSessionHasErrors('late_fee');
        $this->put(route('business.update'), [...$settings, 'late_fee' => 2])->assertSessionHasNoErrors();

        $this->artisan('invoices:charge-late-fees');
        $this->assertSame([0.0, 20.0, 0.0], [$old->fresh()->late_fee, $today->fresh()->late_fee, $soon->fresh()->late_fee]);

        $this->delete(route('late-fee.destroy', $today));
        $this->travel(1)->days();
        $this->artisan('invoices:charge-late-fees');
        $this->assertSame([0.0, 0.0, 20.0], [$old->fresh()->late_fee, $today->fresh()->late_fee, $soon->fresh()->late_fee]);

        // Charging sooner from now on doesn't catch the ones already that late either
        $three = $this->late(3);
        $two = $this->late(2);
        $this->put(route('business.update'), [...$settings, 'late_fee' => 2, 'late_fee_days' => 2])->assertSessionHasNoErrors();
        $this->artisan('invoices:charge-late-fees');
        $this->assertSame([0.0, 20.0], [$three->fresh()->late_fee, $two->fresh()->late_fee]);
    }

    // ---- Reminder before the due date ----

    public function test_one_friendly_reminder_goes_out_before_the_due_date(): void
    {
        $sentBefore = fn (Invoice $i) => tap($i)->forceFill(['sent_at' => now()->subDays(10)])->save();
        $soon = $this->invoice(['due_date' => today()->addDays(3)->toDateString()]);
        $later = $this->invoice(['due_date' => today()->addDays(4)->toDateString()]);
        $justSent = $this->invoice(['due_date' => today()->addDays(2)->toDateString()]);
        $sentBefore($soon);
        $sentBefore($later);

        $this->team(['reminders_enabled' => true]);
        $this->artisan('invoices:send-reminders'); // off until a day is chosen
        Mail::assertNothingQueued();

        $this->team(['reminder_before_days' => 3]);
        $this->artisan('invoices:send-reminders');
        $this->artisan('invoices:send-reminders');
        Mail::assertQueuedCount(1);
        Mail::assertQueued(DocumentMail::class, fn ($m) => $m->doc->is($soon) && $m->reminder
            && str_contains($m->subjectLine, 'is due') && ! str_contains($m->body, 'was due'));
        $this->assertNull($justSent->fresh()->due_soon_sent_at);

        // It doesn't stop the overdue ones later
        $this->travel(6)->days();
        $this->artisan('invoices:send-reminders');
        Mail::assertQueued(DocumentMail::class, fn ($m) => $m->doc->is($soon) && str_contains($m->subjectLine, 'overdue'));
    }

    // ---- Statements ----

    public function test_a_statement_lists_what_is_owed_per_currency_and_can_be_emailed(): void
    {
        $client = Client::factory()->create(['user_id' => $this->user->id, 'team_id' => $this->user->current_team_id, 'currency' => 'CAD', 'email' => 'c@example.com', 'name' => 'Acme']);
        $a = $this->late(5, ['client_id' => $client->id]);
        $this->pay($a, 400);
        $this->invoice(['client_id' => $client->id, 'status' => 'draft']);
        $this->pay($this->invoice(['client_id' => $client->id]), 1000);
        $this->invoice(['client_id' => $client->id])->delete();
        $client->update(['currency' => 'USD']);
        $this->invoice(['client_id' => $client->id]);

        $owed = ClientStatement::owed($client);
        $this->assertSame(['CAD' => 600.0, 'USD' => 1000.0], $owed->map(fn ($g) => $g['owed'])->all());
        $this->assertSame(['CAD' => 600.0, 'USD' => 0.0], $owed->map(fn ($g) => $g['overdue'])->all());

        $this->get(route('clients.statement', $client))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('portal.statement', $client->getRawOriginal('portal_token')))->assertOk();
        $this->post(route('clients.statement.send', $client), ['to' => 'c@example.com', 'subject' => 'S', 'message' => 'M'])->assertSessionHasNoErrors();
        Mail::assertQueued(StatementMail::class, fn ($m) => $m->hasTo('c@example.com') && count($m->attachments()) === 1 && str_contains($m->render(), '$600.00 CAD and'));

        $other = User::factory()->create();
        $other->currentTeam->forceFill(['plan' => 'paid'])->save();
        $this->actingAs($other)->get(route('clients.statement', $client))->assertForbidden();
        $this->team(['plan' => 'free', 'trial_ends_at' => null]);
        $this->get(route('portal.statement', $client->getRawOriginal('portal_token')))->assertNotFound();
        $this->actingAs($this->user->fresh())->get(route('clients.statement', $client))->assertRedirect();
    }

    // ---- Files ----

    private function attach(Invoice $invoice, UploadedFile $file)
    {
        return $this->post(route('attachments.store', $invoice), ['file' => $file]);
    }

    public function test_files_go_out_with_the_invoice_and_clients_can_download_them(): void
    {
        $invoice = $this->invoice();
        $this->attach($invoice, UploadedFile::fake()->image('site photo.jpg'))->assertSessionHasNoErrors();
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, "day,hours\nMon,8\n");
        $this->attach($invoice, new UploadedFile($path, 'hours.csv', null, null, true))->assertSessionHasNoErrors();
        [$photo, $csv] = $invoice->attachments()->get()->all();

        $this->assertCount(3, (new DocumentMail($invoice, 's', 'b'))->attachments());
        $this->assertCount(1, (new DocumentMail($invoice, 's', 'b', true, true))->attachments());

        $token = $invoice->getRawOriginal('public_token');
        $this->get(route('attachments.show', [$invoice, $photo]))->assertDownload('site photo.jpg');
        auth()->logout();
        $this->get(route('portal.document', $token))->assertInertia(fn (Page $p) => $p->has('attachments', 2)->missing('attachments.0.path'));
        $this->get(route('portal.attachment', [$token, $csv->id]))->assertDownload('hours.csv');
        $this->get(route('attachments.show', [$invoice, $photo]))->assertRedirect(route('login'));
    }

    public function test_files_are_limited_private_to_their_invoice_and_deleted_with_it(): void
    {
        $invoice = $this->invoice();
        $other = $this->invoice();
        $this->attach($invoice, UploadedFile::fake()->createWithContent('page.html', '<script>1</script>'))->assertSessionHasErrors('file');
        // A web page renamed to .pdf (a fake upload would only look at the name)
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, '<!DOCTYPE html><html><script>1</script></html>');
        $this->attach($invoice, new UploadedFile($path, 'page.pdf', null, null, true))->assertSessionHasErrors('file');
        $this->attach($invoice, UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf'))->assertSessionHasNoErrors();
        $this->attach($invoice, UploadedFile::fake()->create('big2.pdf', 6000, 'application/pdf'))->assertSessionHasErrors('file');
        foreach (range(1, 4) as $n) {
            $this->attach($invoice, UploadedFile::fake()->image("{$n}.png"))->assertSessionHasNoErrors();
        }
        $this->attach($invoice, UploadedFile::fake()->image('6.png'))->assertSessionHasErrors('file');

        $file = $invoice->attachments()->first();
        $this->get(route('attachments.show', [$other, $file]))->assertNotFound();
        $this->get(route('portal.attachment', [$other->getRawOriginal('public_token'), $file->id]))->assertNotFound();

        // Free plan: can't add, can still remove
        $this->team(['plan' => 'free', 'trial_ends_at' => null]);
        $this->attach($other, UploadedFile::fake()->image('a.png'));
        $this->assertSame(0, $other->attachments()->count());
        $this->delete(route('attachments.destroy', [$invoice, $file]))->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($file->path);

        $left = $invoice->attachments()->first()->path;
        $this->delete(route('invoices.destroy', $invoice));
        Storage::disk('local')->assertExists($left); // still in the trash
        $this->delete(route('trash.destroy'), ['type' => 'invoice', 'ids' => [$invoice->id]]);
        Storage::disk('local')->assertMissing($left);
    }

    public function test_the_pdf_shows_the_deposit_and_the_late_fee(): void
    {
        $this->assertStringContainsString('Balance due later', $this->html($this->invoice(['deposit' => 30])));
        $late = $this->late(5);
        $this->post(route('late-fee.store', $late), ['amount' => 25]);
        $this->assertStringContainsString('Late fee', $this->html($late->fresh()));
        $this->assertStringStartsWith('%PDF', InvoicePdf::output($late->fresh()));
    }

    private function html(Invoice $invoice): string
    {
        return view('invoices.print', ['invoice' => $invoice->load('items', 'payments'), 'business' => $this->user->currentTeam->businessProfile(), 'logo' => null, 'taxLabels' => [], 'link' => null])->render();
    }
}
