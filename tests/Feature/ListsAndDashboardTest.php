<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListsAndDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(User $user, array $attrs = []): Invoice
    {
        return Invoice::factory()->create([
            'user_id' => $user->id,
            'client_id' => Client::factory()->create(['user_id' => $user->id])->id,
            'status' => 'sent',
            'date' => today()->subDays(5)->toDateString(),
            'due_date' => today()->addDays(10)->toDateString(),
            'total' => 100,
            ...$attrs,
        ]);
    }

    public function test_overdue_is_calculated_from_sent_and_past_due(): void
    {
        $user = User::factory()->create();
        $late = $this->invoice($user, ['due_date' => today()->subDay()->toDateString()]);
        $onTime = $this->invoice($user);
        $paidLate = $this->invoice($user, ['status' => 'paid', 'due_date' => today()->subDays(3)->toDateString()]);

        $this->assertSame('overdue', $late->display_status);
        $this->assertSame('sent', $onTime->display_status);
        $this->assertSame('paid', $paidLate->display_status);
        $this->assertSame([$late->id], Invoice::overdue()->pluck('id')->all());
    }

    public function test_invoice_list_filters_by_status_search_and_client_on_the_server(): void
    {
        $user = User::factory()->create();
        $late = $this->invoice($user, ['due_date' => today()->subDay()->toDateString(), 'invoice_number' => 'INV-00100']);
        $this->invoice($user, ['invoice_number' => 'INV-00101']);
        $this->invoice($user, ['status' => 'draft', 'invoice_number' => 'INV-00102']);
        $this->invoice(User::factory()->create(), ['due_date' => today()->subDay()->toDateString()]);

        $this->actingAs($user)->get(route('invoices.index', ['status' => 'overdue']))
            ->assertInertia(fn ($page) => $page
                ->component('Invoices/Index')
                ->has('invoices.data', 1)
                ->where('invoices.data.0.id', $late->id)
                ->where('counts.all', 3)
                ->where('counts.overdue', 1)
                ->where('counts.draft', 1));

        $this->actingAs($user)->get(route('invoices.index', ['q' => '00102', 'status' => 'all']))
            ->assertInertia(fn ($page) => $page->has('invoices.data', 1)->where('invoices.data.0.invoice_number', 'INV-00102'));

        $this->actingAs($user)->get(route('invoices.index', ['client' => $late->client_id]))
            ->assertInertia(fn ($page) => $page->has('invoices.data', 1));
    }

    public function test_invoice_list_paginates_and_ignores_unknown_sort_columns(): void
    {
        $user = User::factory()->create();
        Invoice::factory()->count(17)->create(['user_id' => $user->id]);

        $this->actingAs($user)->get(route('invoices.index', ['sort' => 'password', 'page' => 2]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('invoices.data', 2)->where('invoices.total', 17)->where('filters.sort', 'created'));
    }

    public function test_bulk_actions_only_touch_the_users_own_invoices(): void
    {
        $user = User::factory()->create();
        $mine = $this->invoice($user, ['status' => 'draft']);
        $theirs = $this->invoice(User::factory()->create(), ['status' => 'draft']);

        $this->actingAs($user)->post(route('invoices.bulk'), ['action' => 'paid', 'ids' => [$mine->id, $theirs->id]])->assertRedirect();
        $this->assertSame('paid', $mine->fresh()->status);
        $this->assertSame('draft', $theirs->fresh()->status);

        $this->actingAs($user)->post(route('invoices.bulk'), ['action' => 'delete', 'ids' => [$mine->id, $theirs->id]]);
        $this->assertSoftDeleted($mine);
        $this->assertNotSoftDeleted($theirs);
    }

    public function test_drafts_autosave_as_json_and_sent_invoices_do_not(): void
    {
        $user = User::factory()->create();
        $draft = $this->invoice($user, ['status' => 'draft', 'invoice_number' => 'INV-00001']);
        $payload = [
            'client_id' => $draft->client_id, 'invoice_number' => 'INV-00001', 'date' => '2026-12-01', 'due_date' => '2026-12-15',
            'subtotal' => 50, 'tax_percent' => 0, 'discount' => 0, 'shipping' => 0, 'total' => 50, 'status' => 'sent',
            'items' => [['description' => 'Autosaved line', 'quantity' => 1, 'rate' => 50, 'amount' => 50]],
        ];

        $this->actingAs($user)->putJson(route('invoices.autosave', $draft), $payload)
            ->assertOk()
            ->assertJsonPath('items.0.description', 'Autosaved line');
        $this->assertSame('draft', $draft->fresh()->status, 'autosave never changes the status');

        $sent = $this->invoice($user, ['status' => 'sent', 'invoice_number' => 'INV-00002']);
        $this->actingAs($user)->putJson(route('invoices.autosave', $sent), [...$payload, 'invoice_number' => 'INV-00002'])->assertStatus(409);

        $this->actingAs(User::factory()->create())->putJson(route('invoices.autosave', $draft), $payload)->assertForbidden();
    }

    public function test_search_returns_only_the_users_records(): void
    {
        $user = User::factory()->create();
        Client::factory()->create(['user_id' => $user->id, 'name' => 'Harbour Dental']);
        Client::factory()->create(['user_id' => User::factory()->create()->id, 'name' => 'Harbour Bakery']);

        $this->actingAs($user)->getJson(route('search', ['q' => 'Harbour']))
            ->assertOk()
            ->assertJsonCount(1, 'clients')
            ->assertJsonPath('clients.0.name', 'Harbour Dental');
    }

    public function test_dashboard_shows_kpis_and_loads_chart_later(): void
    {
        $user = User::factory()->create();
        $this->invoice($user, ['status' => 'paid', 'total' => 300]);
        $this->invoice($user, ['status' => 'sent', 'total' => 120]);
        $this->invoice($user, ['status' => 'sent', 'total' => 80, 'due_date' => today()->subDays(2)->toDateString()]);
        $this->invoice($user, ['status' => 'draft', 'total' => 999]);

        $this->actingAs($user)->get(route('dashboard', ['period' => 'q']))
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->where('kpis.collected.value', 300)
                ->where('kpis.outstanding.value', 200)
                ->where('kpis.overdue.count', 1)
                ->where('kpis.issued.value', 3)
                ->where('attention.0.tone', 'overdue')
                ->where('attention.1.tone', 'draft')
                // Recent leaves out the two already under Needs attention, so no invoice shows twice
                ->has('recent', 2)
                ->where('recent', fn ($recent) => collect($recent)->pluck('status')->sort()->values()->all() === ['paid', 'sent'])
                ->where('drafts', 1)
                ->missing('chart')
                ->loadDeferredProps('insights', fn ($reload) => $reload->has('chart')->has('topClients', 1)));
    }

    public function test_dashboard_chart_marks_the_months_still_to_come(): void
    {
        $this->travelTo('2026-05-15 12:00:00');
        $user = User::factory()->create();
        $this->invoice($user, ['status' => 'sent', 'total' => 120, 'date' => '2026-05-02', 'due_date' => '2026-06-02']);

        $this->actingAs($user)->get(route('dashboard', ['period' => 'year']))
            ->assertInertia(fn ($page) => $page->loadDeferredProps('insights', fn ($reload) => $reload
                ->has('chart', 12)
                ->where('chart.4.label', 'May')->where('chart.4.outstanding', 120)->where('chart.4.upcoming', false)
                ->where('chart.0.upcoming', false)
                ->where('chart.5.upcoming', true)->where('chart.11.upcoming', true)));
    }

    public function test_dashboard_splits_what_was_invoiced_into_paid_not_due_and_overdue(): void
    {
        $user = User::factory()->create();
        $this->invoice($user, ['status' => 'paid', 'total' => 300]);
        $this->invoice($user, ['status' => 'sent', 'total' => 120]);
        $this->invoice($user, ['status' => 'sent', 'total' => 80, 'due_date' => today()->subDays(2)->toDateString()]);
        $this->invoice($user, ['status' => 'draft', 'total' => 999]);

        $this->actingAs($user)->get(route('dashboard', ['period' => 'q']))
            ->assertInertia(fn ($page) => $page
                ->where('invoiced', ['paid' => 300, 'due' => 120, 'overdue' => 80])
                ->where('kpis.overdue.share', 40) // 80 of the 200 still owed
                ->loadDeferredProps('insights', fn ($reload) => $reload
                    ->where('chart', fn ($chart) => collect($chart)->sum('issued') === 3)));
    }

    public function test_top_clients_add_up_to_what_was_collected(): void
    {
        $user = User::factory()->create();
        $this->invoice($user, ['status' => 'paid', 'total' => 113]);
        $this->invoice($user, ['status' => 'paid', 'total' => 1.05, 'client_id' => null, 'to_name' => 'Walk-in']);

        $this->actingAs($user)->get(route('dashboard', ['period' => 'q']))
            ->assertInertia(fn ($page) => $page->loadDeferredProps('insights', fn ($reload) => $reload
                ->has('topClients', 2)
                ->where('topClients.1.id', null)->where('topClients.1.name', 'Other')->where('topClients.1.total', 1.05)));
    }

    public function test_invoices_can_be_filtered_by_issue_date(): void
    {
        $this->travelTo('2026-05-15 12:00:00');
        $user = User::factory()->create();
        foreach (['MAY' => '2026-05-02', 'APR' => '2026-04-30', 'MAR' => '2026-03-01', 'OLD' => '2025-12-31'] as $number => $date) {
            $this->invoice($user, ['status' => 'sent', 'invoice_number' => $number, 'date' => $date, 'due_date' => '2026-06-30']);
        }
        $numbers = fn (array $query) => collect($this->actingAs($user)->get(route('invoices.index', $query))
            ->viewData('page')['props']['invoices']['data'])->pluck('invoice_number')->sort()->values()->all();

        $this->assertSame(['MAY'], $numbers(['period' => 'month']));
        $this->assertSame(['APR'], $numbers(['period' => 'last_month']));
        $this->assertSame(['APR', 'MAR', 'MAY'], $numbers(['period' => 'q']));
        $this->assertSame(['OLD'], $numbers(['period' => 'last_year']));
        $this->assertSame(['APR', 'MAR'], $numbers(['period' => 'custom', 'from' => '2026-03-01', 'to' => '2026-04-30']));
        $this->assertSame(['APR', 'MAY'], $numbers(['period' => 'custom', 'from' => '2026-04-01'])); // one end is enough
        $this->assertCount(4, $numbers(['period' => 'custom', 'from' => 'nonsense']));

        // The counts on the tabs follow the dates, and the dates aren't remembered: a later visit shows every invoice
        $this->get(route('invoices.index', ['period' => 'month']))->assertInertia(fn ($page) => $page->where('counts.all', 1)->where('counts.unpaid', 1));
        $this->get(route('invoices.index'))->assertInertia(fn ($page) => $page->where('counts.all', 4)->where('filters.period', ''));
    }

    public function test_dashboard_groups_several_drafts_into_one_row(): void
    {
        $user = User::factory()->create();
        $this->invoice($user, ['status' => 'draft', 'invoice_number' => 'D-1']);
        $this->invoice($user, ['status' => 'draft', 'invoice_number' => 'D-2']);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('drafts', 2)->has('attention', 0));
    }

    public function test_new_client_from_the_invoice_editor_goes_back_to_it(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('clients.store'), ['type' => 'business', 'name' => 'Pine Ridge', 'return_to' => 'invoice'])
            ->assertRedirect(route('invoices.create', ['client' => Client::firstOrFail()->id]));
    }

    public function test_client_list_shows_outstanding_and_overdue(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create(['user_id' => $user->id, 'name' => 'Maple']);
        Invoice::factory()->create(['user_id' => $user->id, 'client_id' => $client->id, 'status' => 'sent', 'total' => 150, 'due_date' => today()->subDay()]);

        $this->actingAs($user)->get(route('clients.index'))
            ->assertInertia(fn ($page) => $page
                ->where('clients.data.0.outstanding', 150)
                ->where('clients.data.0.overdue_count', 1)
                ->where('total', 1));
    }
}
