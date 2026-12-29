<?php

use App\Enums\Feature;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Notifications\TrialEnded;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->onFreePlan()->create()->fresh();
    $this->team = $this->user->currentTeam;
    $this->actingAs($this->user);
    $this->clients = fn (int $n) => Client::factory()->count($n)->create(['user_id' => $this->user->id, 'team_id' => $this->team->id]);
    $this->product = fn (string $name, bool $active = true) => $this->team->products()->create(['name' => $name, 'unit_price' => 10, 'is_active' => $active]);
    $this->bill = fn (array $extra) => [
        'invoice_number' => 'INV-9001', 'date' => today()->toDateString(), 'status' => 'draft',
        'items' => [['description' => 'Work', 'quantity' => 1, 'rate' => 100, 'tax_code' => 'none']], ...$extra,
    ];
});

it('saves 3 clients on the free plan, then offers Pro', function () {
    foreach (['Ann', 'Bob', 'Cat'] as $name) {
        $this->get(route('clients.create'))->assertOk();
        $this->post(route('clients.store'), ['name' => $name, 'type' => 'individual'])->assertSessionHasNoErrors();
    }
    $full = ['feature' => 'clients', 'message' => 'The free plan includes 3 saved clients. Upgrade to Pro for more.'];
    $this->get(route('clients.create'))->assertRedirect()->assertSessionHas('inertia.flash_data.upgrade', $full);
    $this->post(route('clients.store'), ['name' => 'Dan', 'type' => 'individual'])->assertSessionHas('inertia.flash_data.upgrade', $full);
    expect(Client::pluck('name')->all())->toBe(['Ann', 'Bob', 'Cat']);

    // Changing one never needs Pro; deleting one makes room
    $this->put(route('clients.update', Client::first()), ['name' => 'Anna', 'type' => 'individual'])->assertSessionHasNoErrors();
    expect(Client::first()->name)->toBe('Anna');
    $this->delete(route('clients.destroy', Client::first()));
    $this->post(route('clients.store'), ['name' => 'Dan', 'type' => 'individual']);
    expect(Client::pluck('name')->all())->toBe(['Bob', 'Cat', 'Dan']);
});

it('saves 1 product on the free plan, then offers Pro', function () {
    $this->post(route('products.store'), ['name' => 'Logo', 'unit_price' => 5])->assertSessionHasNoErrors();
    $this->post(route('products.store'), ['name' => 'Website', 'unit_price' => 5])
        ->assertSessionHas('inertia.flash_data.upgrade.message', 'The free plan includes 1 saved product. Upgrade to Pro for more.');
    expect(Product::pluck('name')->all())->toBe(['Logo']);
});

it('bills a saved client and shows clients and the product in the editor', function () {
    $clients = ($this->clients)(2);
    ($this->product)('Logo');
    $this->get(route('invoices.create'))->assertInertia(fn ($page) => $page->has('clients', 2)->has('products', 1)->where('canAddClient', true));
    $this->post(route('invoices.store'), ($this->bill)(['client_id' => $clients[0]->id]))->assertSessionHasNoErrors();
    expect(Invoice::sole()->client_id)->toBe($clients[0]->id);
});

it('keeps everything after a trial, and uses the newest ones on new invoices', function () {
    $clients = ($this->clients)(5);
    ($this->product)('First');
    ($this->product)('Second');
    $old = Invoice::factory()->create(['user_id' => $this->user->id, 'team_id' => $this->team->id, 'client_id' => $clients[1]->id, 'status' => 'draft']);

    $this->get(route('clients.index'))->assertInertia(fn ($page) => $page->where('total', 5)->where('usableIds', array_values($clients->reverse()->take(3)->modelKeys())));
    $this->get(route('clients.show', $clients[1]))->assertInertia(fn ($page) => $page->where('usable', false));
    $this->get(route('clients.edit', $clients[1]))->assertOk();
    $this->get(route('invoices.create'))->assertInertia(fn ($page) => $page->has('clients', 3)->has('products', 1)->where('products.0.name', 'Second')->where('canAddClient', false)
        ->has('lockedClients', 2)->has('lockedProducts', 1)->where('lockedProducts.0.name', 'First'));
    $this->post(route('invoices.store'), ($this->bill)(['client_id' => $clients[0]->id]))
        ->assertSessionHasErrors(['client_id' => 'The free plan includes 3 saved clients. Upgrade to Pro for more. Or type the name and address under Bill to.']);

    // An invoice keeps the client it already had, but can't move to another one past the limit
    $this->get(route('invoices.edit', $old))->assertInertia(fn ($page) => $page->has('clients', 4)->has('lockedClients', 1));
    $this->put(route('invoices.update', $old), ($this->bill)(['client_id' => $clients[1]->id]))->assertSessionHasNoErrors();
    $this->put(route('invoices.update', $old), ($this->bill)(['client_id' => $clients[0]->id]))->assertSessionHasErrors('client_id');

    // Deleting one brings the next into use, and undo always works; so does hiding a product
    $clients[4]->delete();
    expect($this->team->usableIds(Feature::Clients))->toBe([$clients[3]->id, $clients[2]->id, $clients[1]->id]);
    $this->post(route('trash.restore'), ['type' => 'client', 'ids' => [$clients[4]->id]]);
    expect($this->team->clients()->count())->toBe(5);
    Product::where('name', 'Second')->update(['is_active' => false]);
    $this->get(route('invoices.create'))->assertInertia(fn ($page) => $page->where('products.0.name', 'First'));

    // Pro: all of them again
    $this->team->update(['plan' => 'paid']);
    $this->get(route('invoices.create'))->assertInertia(fn ($page) => $page->has('clients', 5)->has('lockedClients', 0)->where('canAddClient', true));
    $this->get(route('clients.create'))->assertOk();
});

it('never counts or shows another business\'s clients', function () {
    $other = User::factory()->create();
    $theirs = Client::factory()->count(3)->create(['user_id' => $other->id, 'team_id' => $other->current_team_id]);
    $this->get(route('clients.create'))->assertOk();
    $this->post(route('invoices.store'), ($this->bill)(['client_id' => $theirs[0]->id]))->assertSessionHasErrors('client_id');
});

it('says in the trial emails what stays free', function () {
    expect((new TrialEnded($this->team))->toMail($this->user)->render()->toHtml())->toContain('your 3 newest clients and newest product');
});
