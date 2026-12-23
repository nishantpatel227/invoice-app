<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Client;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Expenses and billing them on to clients (issue #36). */
class ExpensesTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        return User::factory()->create(); // on the 30-day trial: paid features on
    }

    private function client(User $user, array $attrs = []): Client
    {
        return Client::factory()->create([
            'user_id' => $user->id, 'team_id' => $user->current_team_id, 'currency' => 'CAD',
            'billing_state' => 'ON', 'billing_country' => 'Canada', ...$attrs,
        ]);
    }

    private function expense(Client $client, array $attrs = []): Expense
    {
        return Expense::factory()->billableTo($client)->create(['vendor' => 'Hotel Germain', 'description' => 'Calgary shoot', 'amount' => 240, 'tax_amount' => 12, ...$attrs]);
    }

    private function member(User $owner, string $role): User
    {
        $member = User::factory()->create();
        $owner->currentTeam->users()->attach($member, ['role' => $role]);
        $member->forceFill(['current_team_id' => $owner->current_team_id])->save();

        return $member->fresh();
    }

    private function draft(User $user, Client $client, array $attrs = []): Invoice
    {
        $invoice = Invoice::factory()->create([
            'user_id' => $user->id, 'client_id' => $client->id, 'status' => 'draft', 'currency' => 'CAD',
            'discount' => 0, 'shipping' => 0, 'tax_percent' => 0, ...$attrs,
        ]);
        $invoice->items()->create(['description' => 'Design', 'quantity' => 2, 'rate' => 100, 'amount' => 200, 'tax_code' => 'hst13']);

        return $invoice;
    }

    private function payload(array $overrides = []): array
    {
        return [
            'date' => '2026-12-01', 'vendor' => 'Staples', 'category' => 'office', 'amount' => '48.50',
            'tax_amount' => '6.31', 'currency' => 'cad', 'billable' => false, ...$overrides,
        ];
    }

    public function test_subscription_repeats_once_per_period_without_copying_receipts_or_billing_links(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 31));
        $user = $this->owner();
        $user->currentTeam->update(['trial_ends_at' => now()->addYear()]);
        Storage::fake('local');
        $payload = $this->payload(['date' => '2027-01-31', 'frequency' => 'month', 'category' => 'software']);
        $this->actingAs($user)->post(route('expenses.store'), $payload + ['receipt' => UploadedFile::fake()->create('bill.pdf', 20)])
            ->assertSessionHasNoErrors();
        $source = Expense::sole();
        $this->assertSame('2027-02-28', $source->next_run_on->toDateString());
        $this->travelTo(now()->setDate(2027, 2, 27));
        $this->artisan('expenses:run-recurring')->assertSuccessful();
        $this->assertSame(1, Expense::count());
        $this->travelTo(now()->setDate(2027, 2, 28));
        $this->artisan('expenses:run-recurring')->assertSuccessful();
        $this->assertSame(2, Expense::count());
        $this->travelTo(now()->setDate(2027, 3, 31));
        $this->artisan('expenses:run-recurring')->assertSuccessful();
        $this->artisan('expenses:run-recurring')->assertSuccessful();
        $this->assertSame(3, Expense::count());
        $this->assertSame('2027-04-30', $source->fresh()->next_run_on->toDateString());
        $child = Expense::whereDate('date', '2027-03-31')->sole();
        $this->assertSame(54.81, $child->total());
        $this->assertNull($child->receipt_path);
        $this->assertNull($child->invoice_item_id);
        $this->assertNull($child->frequency);
        $this->put(route('expenses.update', $child), $payload)->assertSessionHasErrors('frequency');
        $this->put(route('expenses.update', $source), [...$payload, 'frequency' => ''])->assertSessionHasNoErrors();
        $this->assertNull($source->fresh()->next_run_on);
    }

    public function test_recurrence_skips_past_periods_and_pauses_on_downgrade(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 2));
        $user = $this->owner();
        $this->actingAs($user)->post(route('expenses.store'), $this->payload(['frequency' => 'invalid']))->assertSessionHasErrors('frequency');
        $this->post(route('expenses.store'), $this->payload(['frequency' => 'week']))->assertSessionHasNoErrors();
        $source = Expense::sole();
        $this->assertSame('2027-01-05', $source->next_run_on->toDateString());
        $user->currentTeam->update(['trial_ends_at' => now()->subDay()]);
        $this->travel(7)->days();
        $this->artisan('expenses:run-recurring')->assertSuccessful();
        $this->assertSame(1, Expense::count());
        $this->assertSame('week', $source->fresh()->frequency);
        $this->assertNull($source->fresh()->next_run_on);

        // Back on the paid plan, saving the expense resumes it from the next date, not the missed ones
        $user->currentTeam->update(['trial_ends_at' => now()->addYear()]);
        $this->artisan('expenses:run-recurring')->assertSuccessful();
        $this->assertSame(1, Expense::count());
        $this->actingAs($user->fresh())->put(route('expenses.update', $source), $this->payload(['frequency' => 'week']))->assertSessionHasNoErrors();
        $this->assertTrue($source->fresh()->next_run_on->isFuture());
    }

    public function test_quarterly_billable_expense_never_reuses_an_invoice_line(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 31));
        $user = $this->owner();
        $user->currentTeam->update(['trial_ends_at' => now()->addYear()]);
        $client = $this->client($user);
        $this->actingAs($user)->post(route('expenses.store'), $this->payload([
            'frequency' => 'quarter', 'date' => '2027-01-31', 'billable' => true, 'client_id' => $client->id,
        ]))->assertSessionHasNoErrors();
        $original = Expense::sole();
        $this->post(route('expenses.bill'), ['ids' => [$original->id]])->assertSessionHasNoErrors();
        $this->assertTrue($original->fresh()->isBilled());
        $this->travelTo(now()->setDate(2027, 4, 30));
        $this->artisan('expenses:run-recurring')->assertSuccessful();
        $next = Expense::unbilled()->sole();
        $this->assertSame($client->id, $next->client_id);
        $this->assertSame('2027-07-31', $original->fresh()->next_run_on->toDateString());
        $this->get(route('expenses.index', ['status' => 'recurring']))->assertInertia(fn (Assert $page) => $page
            ->has('expenses.data', 1)->where('expenses.data.0.id', $original->id));
    }

    public function test_yearly_repeats_keep_the_leap_day_anchor(): void
    {
        $expense = new Expense(['date' => '2024-02-29']);
        $expense->frequency = 'year';
        $this->assertSame('2025-02-28', $expense->nextOccurrence($expense->date)->toDateString());
        $this->assertSame('2028-02-29', $expense->nextOccurrence(today()->setDate(2027, 2, 28))->toDateString());
    }

    // ---- Logging expenses ----

    public function test_an_owner_logs_an_expense_with_a_private_receipt(): void
    {
        Storage::fake('local');
        $user = $this->owner();

        $this->actingAs($user)->post(route('expenses.store'), $this->payload([
            'receipt' => UploadedFile::fake()->create('receipt march.pdf', 200, 'application/pdf'),
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $expense = Expense::sole();
        $this->assertSame($user->current_team_id, $expense->team_id);
        $this->assertSame('CAD', $expense->currency);
        $this->assertSame(54.81, $expense->total());
        $this->assertStringStartsWith("receipts/{$user->current_team_id}/", $expense->receipt_path);
        Storage::disk('local')->assertExists($expense->receipt_path);
        $this->assertSame('receipt march.pdf', $expense->receipt_name);

        // Not a public file: only the team can open it
        $this->actingAs($user)->get(route('expenses.receipt', $expense))->assertOk()->assertHeader('Content-Security-Policy', 'sandbox');
        $this->actingAs(User::factory()->create())->get(route('expenses.receipt', $expense))->assertForbidden();
        $this->assertArrayNotHasKey('receipt_path', $expense->toArray());
    }

    public function test_a_billable_expense_needs_a_client_from_the_team(): void
    {
        $user = $this->owner();
        $theirs = $this->client(User::factory()->create());

        $this->actingAs($user)->post(route('expenses.store'), $this->payload(['billable' => true]))->assertSessionHasErrors('client_id');
        $this->actingAs($user)->post(route('expenses.store'), $this->payload(['billable' => true, 'client_id' => $theirs->id]))->assertSessionHasErrors('client_id');
        $this->assertSame(0, Expense::count());

        // Not billable: a client sent along isn't kept
        $mine = $this->client($user);
        $this->actingAs($user)->post(route('expenses.store'), $this->payload(['client_id' => $mine->id]))->assertSessionHasNoErrors();
        $this->assertNull(Expense::sole()->client_id);
    }

    public function test_the_list_shows_the_team_expenses_and_what_is_ready_to_bill(): void
    {
        $user = $this->owner();
        $client = $this->client($user, ['name' => 'Acme']);
        $this->expense($client);
        $this->expense($client, ['vendor' => 'Air Canada', 'amount' => 100.5]);
        Expense::factory()->create(['team_id' => $user->current_team_id, 'vendor' => 'Adobe']);
        Expense::factory()->create(['vendor' => 'Someone else']);

        $this->actingAs($user)->get(route('expenses.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Expenses/Index')
            ->has('expenses.data', 3)
            ->where('total', 3)
            ->has('unbilled', 1)
            ->where('unbilled.0.client.name', 'Acme')
            ->where('unbilled.0.count', 2)
            ->where('unbilled.0.amount', 340.5));

        $this->actingAs($user)->get(route('expenses.index', ['status' => 'internal']))->assertInertia(fn (Assert $page) => $page
            ->has('expenses.data', 1)->where('expenses.data.0.vendor', 'Adobe'));
    }

    // ---- Permissions and the plan ----

    public function test_viewers_see_expenses_but_cannot_add_change_or_bill_them(): void
    {
        $owner = $this->owner();
        $expense = $this->expense($this->client($owner));
        $viewer = $this->member($owner, 'viewer');

        $this->actingAs($viewer)->get(route('expenses.index'))->assertOk();
        $this->actingAs($viewer)->post(route('expenses.store'), $this->payload())->assertForbidden();
        $this->actingAs($viewer)->put(route('expenses.update', $expense), $this->payload())->assertForbidden();
        $this->actingAs($viewer)->delete(route('expenses.destroy', $expense))->assertForbidden();
        $this->actingAs($viewer)->post(route('expenses.bill'), ['ids' => [$expense->id]])->assertForbidden();

        $accountant = $this->member($owner, 'accountant');
        $this->actingAs($accountant)->post(route('expenses.bill'), ['ids' => [$expense->id]])->assertRedirect();
        $this->assertTrue($expense->fresh()->isBilled());
    }

    public function test_other_teams_cannot_touch_an_expense(): void
    {
        $expense = $this->expense($this->client($this->owner()));
        $stranger = $this->owner();

        $this->actingAs($stranger)->put(route('expenses.update', $expense), $this->payload())->assertForbidden();
        $this->actingAs($stranger)->delete(route('expenses.destroy', $expense))->assertForbidden();
        $this->actingAs($stranger)->post(route('expenses.bill'), ['ids' => [$expense->id]])->assertSessionHasErrors('ids');
        $this->assertFalse($expense->fresh()->isBilled());
    }

    public function test_logging_and_billing_expenses_need_the_paid_plan(): void
    {
        $user = $this->owner();
        $expense = $this->expense($this->client($user));
        $user->currentTeam->update(['trial_ends_at' => now()->subDay()]);

        $this->actingAs($user)->post(route('expenses.store'), $this->payload())
            ->assertRedirect()->assertSessionHas('inertia.flash_data.upgrade.feature', 'expenses');
        $this->actingAs($user)->post(route('expenses.bill'), ['ids' => [$expense->id]])
            ->assertSessionHas('inertia.flash_data.upgrade.feature', 'expenses');
        $this->assertSame(1, Expense::count());
        $this->assertFalse($expense->fresh()->isBilled());

        // What was logged before stays visible and can be deleted
        $this->actingAs($user)->get(route('expenses.index'))->assertOk();
        $this->actingAs($user)->delete(route('expenses.destroy', $expense))->assertRedirect();
        $this->assertSoftDeleted($expense);
    }

    // ---- Billing ----

    public function test_billing_on_a_new_invoice_copies_each_expense_at_cost_and_links_it(): void
    {
        $user = $this->owner();
        $client = $this->client($user, ['billing_state' => 'BC']);
        $first = $this->expense($client, ['date' => '2026-11-02']);
        $second = $this->expense($client, ['vendor' => 'Air Canada', 'description' => null, 'amount' => 100.5, 'date' => '2026-11-05']);

        $response = $this->actingAs($user)->post(route('expenses.bill'), ['ids' => [$second->id, $first->id]]);

        $invoice = Invoice::sole();
        $response->assertRedirect(route('invoices.edit', $invoice));
        $this->assertSame('draft', $invoice->status);
        $this->assertSame($client->id, $invoice->client_id);
        $lines = $invoice->items()->orderBy('id')->get();
        $this->assertSame(['Hotel Germain · Calgary shoot', 'Air Canada'], $lines->pluck('description')->all());
        $this->assertSame([240.0, 100.5], $lines->pluck('rate')->all()); // before tax, no markup
        $this->assertSame(['gst', 'gst'], $lines->pluck('tax_code')->all()); // the client's province, the invoice's tax
        $this->assertEquals(340.5, $invoice->subtotal);
        $this->assertEquals(357.53, $invoice->total);

        // Linked both ways: the line knows its source, the expense knows its line
        $this->assertSame($first->id, $lines[0]->expense_id);
        $this->assertSame($lines[0]->id, $first->fresh()->invoice_item_id);
        $this->assertSame($lines[1]->id, $second->fresh()->invoice_item_id);
        $this->assertTrue(Activity::where('event', 'billed')->where('subject_id', $invoice->id)->exists());
    }

    public function test_billing_on_a_draft_keeps_its_lines_and_adds_the_expenses(): void
    {
        $user = $this->owner();
        $client = $this->client($user);
        $draft = $this->draft($user, $client, ['discount' => 10, 'discount_type' => 'amount']);
        $expense = $this->expense($client);

        $this->actingAs($user)->post(route('expenses.bill'), ['ids' => [$expense->id], 'invoice_id' => $draft->id])
            ->assertRedirect(route('invoices.edit', $draft));

        $draft->refresh();
        $lines = $draft->items()->orderBy('id')->get();
        $this->assertSame(['Design', 'Hotel Germain · Calgary shoot'], $lines->pluck('description')->all());
        $this->assertSame(['hst13', 'hst13'], $lines->pluck('tax_code')->all());
        $this->assertEquals(10, $draft->discount); // the rest of the draft is left alone
        $this->assertEquals(440, $draft->subtotal);
        $this->assertSame($lines[1]->id, $expense->fresh()->invoice_item_id);
    }

    public function test_only_a_draft_for_the_same_client_and_currency_can_take_expenses(): void
    {
        $user = $this->owner();
        $client = $this->client($user);
        $expense = $this->expense($client);

        $sent = $this->draft($user, $client, ['status' => 'sent']);
        $this->actingAs($user)->post(route('expenses.bill'), ['ids' => [$expense->id], 'invoice_id' => $sent->id])->assertSessionHasErrors('invoice_id');

        $otherClient = $this->draft($user, $this->client($user));
        $this->actingAs($user)->post(route('expenses.bill'), ['ids' => [$expense->id], 'invoice_id' => $otherClient->id])->assertSessionHasErrors('invoice_id');

        $usd = $this->draft($user, $client, ['currency' => 'USD']);
        $this->actingAs($user)->post(route('expenses.bill'), ['ids' => [$expense->id], 'invoice_id' => $usd->id])->assertSessionHasErrors('ids');

        $theirs = $this->draft($other = $this->owner(), $this->client($other));
        $this->actingAs($user)->post(route('expenses.bill'), ['ids' => [$expense->id], 'invoice_id' => $theirs->id])->assertNotFound();

        $this->assertFalse($expense->fresh()->isBilled());
        $this->assertSame(0, InvoiceItem::whereNotNull('expense_id')->count());
    }

    public function test_expenses_for_two_clients_or_not_billable_cannot_be_billed_together(): void
    {
        $user = $this->owner();
        $a = $this->expense($this->client($user));
        $b = $this->expense($this->client($user));
        $internal = Expense::factory()->create(['team_id' => $user->current_team_id]);

        $this->actingAs($user)->post(route('expenses.bill'), ['ids' => [$a->id, $b->id]])->assertSessionHasErrors('ids');
        $this->actingAs($user)->post(route('expenses.bill'), ['ids' => [$internal->id]])->assertSessionHasErrors('ids');
        $this->assertSame(0, Invoice::count());
    }

    public function test_an_expense_is_never_billed_twice(): void
    {
        $user = $this->owner();
        $client = $this->client($user);
        $expense = $this->expense($client);
        $this->actingAs($user)->post(route('expenses.bill'), ['ids' => [$expense->id]]);

        $draft = $this->draft($user, $client);
        $this->actingAs($user)->post(route('expenses.bill'), ['ids' => [$expense->id]])->assertSessionHasErrors('ids');
        $this->actingAs($user)->post(route('expenses.bill'), ['ids' => [$expense->id], 'invoice_id' => $draft->id])->assertSessionHasErrors('ids');

        $this->assertSame(1, InvoiceItem::where('expense_id', $expense->id)->count());
        $this->assertSame(1, $draft->items()->count());
    }

    public function test_when_someone_else_bills_it_first_nothing_is_saved(): void
    {
        $user = $this->owner();
        $client = $this->client($user);
        $expense = $this->expense($client);
        $theirLine = $this->draft($user, $client)->items()->first();

        // Another request claims the expense after this one read it, but before it claims it
        InvoiceItem::created(function () use ($expense, $theirLine) {
            Expense::whereKey($expense->id)->whereNull('invoice_item_id')->update(['invoice_item_id' => $theirLine->id]);
        });

        $this->actingAs($user)->post(route('expenses.bill'), ['ids' => [$expense->id]])->assertSessionHasErrors('ids');

        // The new invoice and its line were rolled back (here with the other claim too, as it ran in this transaction)
        $this->assertSame(1, Invoice::count());
        $this->assertSame(0, InvoiceItem::whereNotNull('expense_id')->count());
    }

    // ---- Lines removed, drafts deleted ----

    public function test_removing_the_line_in_the_editor_makes_the_expense_unbilled_again(): void
    {
        $user = $this->owner();
        $client = $this->client($user);
        $expense = $this->expense($client);
        $this->actingAs($user)->post(route('expenses.bill'), ['ids' => [$expense->id]]);
        $invoice = Invoice::sole();

        // The editor saves without the expense's line
        $this->actingAs($user)->put(route('invoices.update', $invoice), [
            'client_id' => $client->id, 'invoice_number' => $invoice->invoice_number, 'date' => today()->toDateString(),
            'due_date' => today()->addDays(14)->toDateString(), 'status' => 'draft', 'discount' => 0, 'shipping' => 0,
            'items' => [['description' => 'Design', 'quantity' => 1, 'rate' => 100, 'tax_code' => 'hst13']],
        ])->assertSessionHasNoErrors();

        $this->assertFalse($expense->fresh()->isBilled());
        $this->assertSame(0, InvoiceItem::where('expense_id', $expense->id)->count());
    }

    public function test_editing_other_lines_keeps_the_link(): void
    {
        $user = $this->owner();
        $client = $this->client($user);
        $expense = $this->expense($client);
        $this->actingAs($user)->post(route('expenses.bill'), ['ids' => [$expense->id]]);
        $invoice = Invoice::sole();
        $line = $invoice->items()->sole();

        $this->actingAs($user)->put(route('invoices.update', $invoice), [
            'client_id' => $client->id, 'invoice_number' => $invoice->invoice_number, 'date' => today()->toDateString(),
            'due_date' => today()->addDays(14)->toDateString(), 'status' => 'draft', 'discount' => 0, 'shipping' => 0,
            'items' => [
                ['id' => $line->id, 'description' => 'Hotel (2 nights)', 'quantity' => 1, 'rate' => 240, 'tax_code' => 'hst13', 'expense_id' => 999],
                ['description' => 'Design', 'quantity' => 1, 'rate' => 100, 'tax_code' => 'hst13'],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame($line->id, $expense->fresh()->invoice_item_id);
        $this->assertSame($expense->id, $line->fresh()->expense_id);
        $this->assertNull($invoice->items()->where('description', 'Design')->value('expense_id')); // the editor can't link lines
    }

    public function test_deleting_the_draft_frees_its_expenses_and_restoring_takes_back_the_free_ones(): void
    {
        $user = $this->owner();
        $client = $this->client($user);
        $kept = $this->expense($client);
        $rebilled = $this->expense($client, ['vendor' => 'Air Canada']);
        $this->actingAs($user)->post(route('expenses.bill'), ['ids' => [$kept->id, $rebilled->id]]);
        $invoice = Invoice::sole();

        $this->actingAs($user)->delete(route('invoices.destroy', $invoice));
        $this->assertFalse($kept->fresh()->isBilled());
        $this->assertFalse($rebilled->fresh()->isBilled());

        // Meanwhile one goes on another invoice
        $this->actingAs($user)->post(route('expenses.bill'), ['ids' => [$rebilled->id]])->assertSessionHasNoErrors();
        $newLine = $rebilled->fresh()->invoice_item_id;

        $this->actingAs($user)->post(route('trash.restore'), ['type' => 'invoice', 'ids' => [$invoice->id]]);
        $this->assertSame($invoice->items()->where('expense_id', $kept->id)->value('id'), $kept->fresh()->invoice_item_id);
        $this->assertSame($newLine, $rebilled->fresh()->invoice_item_id); // not taken back: no double billing

        // Deleting for good keeps the expenses, unbilled
        $this->actingAs($user)->delete(route('invoices.destroy', $invoice));
        $this->actingAs($user)->delete(route('trash.destroy'), ['type' => 'invoice', 'ids' => [$invoice->id]]);
        $this->assertNotNull($kept->fresh());
        $this->assertFalse($kept->fresh()->isBilled());
    }

    public function test_duplicating_an_invoice_does_not_bill_its_expenses_again(): void
    {
        $user = $this->owner();
        $expense = $this->expense($this->client($user));
        $this->actingAs($user)->post(route('expenses.bill'), ['ids' => [$expense->id]]);

        $this->actingAs($user)->post(route('invoices.duplicate', Invoice::sole()));

        $this->assertSame(2, Invoice::count());
        $this->assertSame(1, InvoiceItem::where('expense_id', $expense->id)->count());
    }

    // ---- Changing and deleting a billed expense ----

    public function test_a_billed_expense_keeps_its_client_and_the_invoice_keeps_its_amount(): void
    {
        $user = $this->owner();
        $client = $this->client($user);
        $expense = $this->expense($client);
        $this->actingAs($user)->post(route('expenses.bill'), ['ids' => [$expense->id]]);
        $base = ['billable' => true, 'client_id' => $client->id, 'currency' => 'CAD', 'vendor' => 'Hotel Germain'];

        $this->actingAs($user)->put(route('expenses.update', $expense), $this->payload([...$base, 'client_id' => $this->client($user)->id]))
            ->assertSessionHasErrors('client_id');
        $this->actingAs($user)->put(route('expenses.update', $expense), $this->payload([...$base, 'billable' => false]))
            ->assertSessionHasErrors('billable');

        $this->actingAs($user)->put(route('expenses.update', $expense), $this->payload([...$base, 'amount' => 300]))->assertSessionHasNoErrors();
        $this->assertSame(300.0, $expense->fresh()->amount);
        $this->assertSame(240.0, InvoiceItem::where('expense_id', $expense->id)->value('rate')); // a snapshot
    }

    public function test_deleted_expenses_go_to_the_trash_and_their_receipt_goes_with_them_for_good(): void
    {
        Storage::fake('local');
        $user = $this->owner();
        $this->actingAs($user)->post(route('expenses.store'), $this->payload(['receipt' => UploadedFile::fake()->image('r.jpg')]));
        $expense = Expense::sole();

        $this->actingAs($user)->delete(route('expenses.destroy', $expense))->assertSessionHas('inertia.flash_data.toast.action.data.type', 'expense');
        $this->actingAs($user)->get(route('trash.index'))->assertInertia(fn (Assert $page) => $page->has('expenses', 1)->where('expenses.0.title', 'Staples'));

        $this->actingAs($user)->post(route('trash.restore'), ['type' => 'expense', 'ids' => [$expense->id]]);
        $this->assertNotSoftDeleted($expense);

        $expense->delete();
        $this->actingAs($user)->delete(route('trash.destroy'), ['type' => 'expense', 'ids' => [$expense->id]]);
        $this->assertNull(Expense::withTrashed()->find($expense->id));
        Storage::disk('local')->assertMissing($expense->receipt_path);
    }

    public function test_replacing_or_removing_a_receipt_deletes_the_old_file(): void
    {
        Storage::fake('local');
        $user = $this->owner();
        $this->actingAs($user)->post(route('expenses.store'), $this->payload(['receipt' => UploadedFile::fake()->image('a.jpg')]));
        $expense = Expense::sole();
        $first = $expense->receipt_path;

        $this->actingAs($user)->put(route('expenses.update', $expense), $this->payload(['receipt' => UploadedFile::fake()->image('b.png')]));
        Storage::disk('local')->assertMissing($first);
        $second = $expense->fresh()->receipt_path;
        Storage::disk('local')->assertExists($second);

        $this->actingAs($user)->put(route('expenses.update', $expense), $this->payload(['remove_receipt' => true]));
        Storage::disk('local')->assertMissing($second);
        $this->assertNull($expense->fresh()->receipt_path);

        $this->actingAs($user)->post(route('expenses.store'), $this->payload(['receipt' => UploadedFile::fake()->create('x.exe', 10)]))->assertSessionHasErrors('receipt');
    }

    public function test_expenses_show_up_in_the_activity_history(): void
    {
        $user = $this->owner();
        $this->actingAs($user)->post(route('expenses.store'), $this->payload());

        $this->actingAs($user)->get(route('activity.index', ['type' => 'expense']))->assertInertia(fn (Assert $page) => $page
            ->where('entries.0.text', 'added an expense from Staples'));
    }
}
