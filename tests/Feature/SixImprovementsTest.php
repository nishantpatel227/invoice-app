<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Estimate;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\User;
use App\Notifications\EstimateAnswered;
use App\Services\InvoiceWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** Totals per currency, answered estimates, the business's own day, typed names, expense undo, number clashes. */
class SixImprovementsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->user->currentTeam->forceFill(['plan' => 'paid', 'default_currency' => 'CAD'])->save();
        $this->actingAs($this->user);
    }

    private function client(string $currency = 'CAD', string $name = 'Client'): Client
    {
        return Client::factory()->create(['user_id' => $this->user->id, 'team_id' => $this->user->current_team_id, 'currency' => $currency, 'name' => $name]);
    }

    private function payload(array $overrides = []): array
    {
        return [
            'to_name' => 'Bob', 'invoice_number' => 'X-'.fake()->unique()->numberBetween(1, 99999), 'status' => 'sent',
            'date' => today()->toDateString(), 'due_date' => today()->addDays(14)->toDateString(), 'discount' => 0, 'shipping' => 0,
            'items' => [['description' => 'Work', 'quantity' => 1, 'rate' => 100, 'tax_code' => 'hst13']], ...$overrides,
        ];
    }

    private function invoice(array $overrides = []): Invoice
    {
        $this->post(route('invoices.store'), $this->payload($overrides))->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    public function test_reports_never_add_two_currencies_together(): void
    {
        $this->invoice(['client_id' => $this->client()->id]);
        $usd = $this->invoice(['client_id' => $this->client('USD', 'Acme US')->id, 'items' => [['description' => 'Work', 'quantity' => 1, 'rate' => 40, 'tax_code' => 'none']]]);
        $this->post(route('payments.store', $usd), ['amount' => 15, 'paid_at' => today()->toDateString(), 'method' => 'cash']);

        $this->get(route('reports.index'))->assertInertia(fn (Page $p) => $p
            ->where('currency', 'CAD')->where('currencies', ['CAD', 'USD'])
            ->where('summary.invoiced', 113)->where('summary.collected', 0)->where('summary.tax', 13)->where('summary.outstanding', 113)
            ->has('aging.clients', 1)->has('clients', 1));
        $this->get(route('reports.index', ['currency' => 'USD']))->assertInertia(fn (Page $p) => $p
            ->where('currency', 'USD')->where('summary.invoiced', 40)->where('summary.collected', 15)
            ->where('summary.outstanding', 25)->where('clients.0.name', 'Acme US')->where('clients.0.collected', 15));
        $this->get(route('reports.index', ['currency' => 'EUR']))->assertInertia(fn (Page $p) => $p->where('currency', 'CAD'));

        // The downloads agree; invoices list both, with a currency column
        $clients = $this->get(route('reports.export', ['report' => 'clients', 'currency' => 'USD']));
        $this->assertStringContainsString('clients_USD_', (string) $clients->headers->get('content-disposition'));
        $this->assertStringContainsString('"Acme US",1,40,15,25', $clients->streamedContent());
        $all = $this->get(route('reports.export', 'invoices'))->streamedContent();
        $this->assertStringContainsString('CAD', $all);
        $this->assertStringContainsString('USD', $all);
    }

    public function test_the_dashboard_shows_one_currency_and_remembers_it(): void
    {
        $this->invoice(['client_id' => $this->client()->id]);
        $this->invoice(['client_id' => $this->client('USD')->id, 'items' => [['description' => 'Work', 'quantity' => 1, 'rate' => 40, 'tax_code' => 'none']]]);

        $this->get(route('dashboard'))->assertInertia(fn (Page $p) => $p->where('currency', 'CAD')->where('kpis.outstanding.value', 113)->where('kpis.issued.value', 1));
        $this->get(route('dashboard', ['currency' => 'USD']))->assertInertia(fn (Page $p) => $p->where('kpis.outstanding.value', 40));
        $this->get(route('dashboard'))->assertInertia(fn (Page $p) => $p->where('currency', 'USD')->where('currencies', ['CAD', 'USD']));
    }

    public function test_currencies_follow_the_period(): void
    {
        $this->invoice(['client_id' => $this->client()->id]);
        $old = $this->invoice(['client_id' => $this->client('USD', 'Acme US')->id]);
        $old->forceFill(['date' => today()->subYears(2), 'due_date' => today()->subYears(2)])->saveQuietly();

        $this->get(route('reports.index'))->assertInertia(fn (Page $p) => $p->where('currencies', ['CAD']));
        $this->get(route('dashboard'))->assertInertia(fn (Page $p) => $p->where('currencies', ['CAD']));

        // A payment received now brings its currency back
        $this->post(route('payments.store', $old), ['amount' => 15, 'paid_at' => today()->toDateString(), 'method' => 'cash']);
        $this->get(route('reports.index'))->assertInertia(fn (Page $p) => $p->where('currencies', ['CAD', 'USD']));
        $this->get(route('dashboard'))->assertInertia(fn (Page $p) => $p->where('currencies', ['CAD', 'USD']));
    }

    public function test_the_owner_gets_an_email_when_a_client_answers_an_estimate(): void
    {
        Notification::fake();
        $estimate = Estimate::factory()->create([
            'user_id' => $this->user->id, 'team_id' => $this->user->current_team_id, 'client_id' => $this->client('CAD', 'Blue Fern')->id,
            'status' => 'sent', 'invoice_number' => 'EST-7', 'valid_until' => today()->addWeek(),
        ]);
        auth()->logout();
        $url = route('portal.respond', $estimate->getRawOriginal('public_token'));

        $this->post($url, ['decision' => 'declined', 'comment' => 'Too much, see [this](https://bad.example)']);
        $this->post($url, ['decision' => 'accepted'])->assertNotFound(); // answered once only

        Notification::assertSentToTimes($this->user, EstimateAnswered::class, 1);
        Notification::assertSentTo($this->user, EstimateAnswered::class, function (EstimateAnswered $n) {
            $mail = $n->toMail($this->user);
            $html = (string) $mail->render();
            $this->assertSame('Blue Fern declined EST-7', $mail->subject);
            $this->assertStringContainsString('Too much', $html);
            $this->assertStringNotContainsString('href="https://bad.example"', $html);

            return true;
        });
    }

    public function test_an_invoice_is_not_overdue_until_the_day_ends_where_the_business_is(): void
    {
        $this->user->currentTeam->update(['province' => 'AB']);
        $invoice = $this->invoice(['date' => '2026-12-10', 'due_date' => '2026-12-24']);

        // 8 pm on December 24 in Alberta, already the 25th in UTC
        $this->travelTo('2026-12-25 03:00:00');
        $this->get(route('invoices.show', $invoice))->assertInertia(fn (Page $p) => $p
            ->where('invoice.display_status', 'sent')->where('overdueCount', 0)->where('timezone', 'America/Edmonton'));
        $this->get($invoice->publicUrl())->assertInertia(fn (Page $p) => $p->where('document.display_status', 'sent'));
        $this->post(route('invoices.duplicate', $invoice));
        $this->assertSame('2026-12-24', Invoice::latest('id')->first()->date->toDateString());

        // Half past midnight there
        $this->travelTo('2026-12-25 07:30:00');
        $this->get(route('invoices.show', $invoice))->assertInertia(fn (Page $p) => $p->where('invoice.display_status', 'overdue'));
        auth()->logout();
        $this->get($invoice->publicUrl())->assertInertia(fn (Page $p) => $p->where('document.display_status', 'overdue'));
    }

    public function test_the_time_zone_can_be_chosen_and_new_businesses_outside_canada_get_the_browsers(): void
    {
        $team = $this->user->currentTeam;
        $this->assertSame('UTC', $team->localTimeZone());
        $team->update(['province' => 'QC']);
        $this->assertSame('America/Toronto', $team->localTimeZone());
        $team->update(['timezone' => 'Asia/Kolkata']);
        $this->assertSame('Asia/Kolkata', $team->localTimeZone());

        $setup = ['name' => 'Acme', 'timezone' => 'Europe/London'];
        $this->post(route('setup.store'), [...$setup, 'outside_canada' => true, 'country' => 'UK']);
        $this->assertSame('Europe/London', $team->fresh()->localTimeZone());
        $this->post(route('setup.store'), [...$setup, 'province' => 'BC']);
        $this->assertSame('America/Vancouver', $team->fresh()->localTimeZone());
        $this->post(route('setup.store'), ['name' => 'Acme', 'timezone' => 'Mars/Base', 'outside_canada' => true, 'country' => 'UK'])->assertSessionHasNoErrors();
        $this->assertNull($team->fresh()->timezone);
    }

    public function test_sales_by_client_includes_names_typed_on_the_invoice(): void
    {
        $this->invoice(['to_name' => 'Walk-in Bob']);
        $second = $this->invoice(['to_name' => 'walk-in bob ']);
        $this->post(route('payments.store', $second), ['amount' => 50, 'paid_at' => today()->toDateString(), 'method' => 'cash']);

        $this->get(route('reports.index'))->assertInertia(fn (Page $p) => $p->has('clients', 1)
            ->where('clients.0.name', 'Walk-in Bob')->where('clients.0.count', 2)->where('clients.0.invoiced', 226)
            ->where('clients.0.collected', 50)->where('clients.0.outstanding', 176));
    }

    public function test_an_expense_line_brought_back_with_undo_is_still_billed(): void
    {
        $client = $this->client();
        $expense = Expense::factory()->create([
            'user_id' => $this->user->id, 'team_id' => $this->user->current_team_id, 'client_id' => $client->id, 'billable' => true, 'currency' => 'CAD', 'amount' => 40,
        ]);
        $this->post(route('expenses.bill'), ['ids' => [$expense->id]])->assertSessionHasNoErrors();
        $draft = Invoice::firstOrFail();
        $line = $draft->items->first()->only('id', 'description', 'quantity', 'rate', 'tax_code', 'expense_id');
        $other = ['description' => 'Other', 'quantity' => 1, 'rate' => 5, 'tax_code' => 'none'];
        $save = fn (array $items) => $this->putJson(route('invoices.autosave', $draft), $this->payload([
            'client_id' => $client->id, 'invoice_number' => $draft->invoice_number, 'status' => 'draft', 'items' => $items,
        ]))->assertOk();

        $save([$other]);
        $this->assertFalse($expense->fresh()->isBilled());
        $save([$line, $other]);
        $this->assertTrue($expense->fresh()->isBilled());

        // It can't go on a second invoice
        $this->post(route('expenses.bill'), ['ids' => [$expense->id]])->assertSessionHasErrors('ids');
        $copy = $this->invoice(['client_id' => $client->id, 'items' => [[...$line, 'id' => null]]]);
        $this->assertNull($copy->items->first()->expense_id);
        $this->assertSame($draft->id, $expense->fresh()->invoiceItem->invoice_id);
    }

    public function test_two_people_saving_the_same_suggested_number_both_succeed(): void
    {
        $this->invoice(['invoice_number' => 'INV-00001']);

        $this->post(route('invoices.store'), $this->payload(['invoice_number' => 'INV-00001', 'auto_number' => true]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('inertia.flash_data.toast.message', 'INV-00002 saved and marked sent. INV-00001 was just used, so this one got the next number.');
        $this->assertSame(['INV-00001', 'INV-00002'], Invoice::orderBy('id')->pluck('invoice_number')->all());

        // A number typed on purpose is never changed, and an edit can't take another's
        $this->post(route('invoices.store'), $this->payload(['invoice_number' => 'INV-00001']))->assertSessionHasErrors('invoice_number');
        $this->put(route('invoices.update', Invoice::latest('id')->first()), $this->payload(['invoice_number' => 'INV-00001', 'auto_number' => true]))
            ->assertSessionHasErrors('invoice_number');

        $estimate = app(InvoiceWriter::class)->create(Estimate::class, $this->user, $this->payload(['invoice_number' => 'INV-00002', 'auto_number' => true]));
        $this->assertSame('EST-00001', $estimate->invoice_number);
    }

    public function test_a_second_team_can_be_created_and_opened(): void
    {
        $this->followingRedirects()->post(route('teams.store'), ['name' => 'Second Venture'])
            ->assertOk()->assertInertia(fn (Page $p) => $p->where('auth.team.name', 'Second Venture')->where('timezone', 'UTC'));
    }
}
