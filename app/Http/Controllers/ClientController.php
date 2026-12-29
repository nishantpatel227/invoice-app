<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Http\Requests\ClientRequest;
use App\Models\Client;
use App\Support\ClientStatement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class ClientController extends Controller
{
    private const SORTS = ['name', 'outstanding', 'invoices_count', 'created_at'];

    public function index(Request $request)
    {
        $saved = $this->rememberFilters($request, 'clients', ['sort', 'dir']);
        $filters = [
            'q' => (string) $request->query('q', ''),
            'sort' => in_array($saved['sort'] ?? null, self::SORTS, true) ? $saved['sort'] : 'name',
            'dir' => ($saved['dir'] ?? null) === 'desc' ? 'desc' : 'asc',
        ];

        $clients = $request->user()->clients()
            ->search($filters['q'])
            ->withCount('invoices')
            // Owed = what's left on sent invoices; collected = every payment, partial ones too
            ->withSum(['invoices as outstanding' => fn ($q) => $q->where('status', 'sent')], DB::raw('total - amount_paid'))
            ->withSum('invoices as collected', 'amount_paid')
            ->withCount(['invoices as overdue_count' => fn ($q) => $q->overdue()])
            ->orderBy($filters['sort'], $filters['dir'])
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Client $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'company_name' => $c->company_name,
                'email' => $c->email,
                'city' => $c->city_line,
                'currency' => $c->currency ?: 'CAD',
                'is_active' => $c->is_active,
                'invoices_count' => $c->invoices_count,
                'overdue_count' => $c->overdue_count,
                'outstanding' => (float) $c->outstanding,
                'collected' => (float) $c->collected,
            ]);

        return Inertia::render('Clients/Index', [
            'clients' => $clients,
            'filters' => $filters,
            'total' => $request->user()->clients()->count(),
            'usableIds' => $request->user()->currentTeam->usableIds(Feature::Clients),
        ]);
    }

    public function create(Request $request)
    {
        Gate::authorize('create', Client::class);

        return Inertia::render('Clients/Create', [
            'returnTo' => $request->query('return') === 'invoice' ? 'invoice' : null,
        ]);
    }

    public function store(ClientRequest $request)
    {
        $client = Client::create([...$request->validated(), 'user_id' => $request->user()->id, 'team_id' => $request->user()->current_team_id]);
        $this->toast("{$client->name} added.");

        // Came from the invoice editor's "New client": go back with the client chosen
        if ($request->input('return_to') === 'invoice') {
            return redirect()->route('invoices.create', ['client' => $client->id]);
        }

        return redirect()->route('clients.show', $client);
    }

    public function show(Request $request, Client $client)
    {
        Gate::authorize('view', $client);

        $invoices = $client->invoices();

        return Inertia::render('Clients/Show', [
            'client' => $client,
            // Free plan: past its limit, a client is kept but new invoices can't use it
            'usable' => in_array($client->id, $client->team->usableIds(Feature::Clients) ?? [$client->id], true),
            'stats' => [
                'outstanding' => round((float) (clone $invoices)->where('status', 'sent')->sum(DB::raw('total - amount_paid')), 2),
                'collected' => round((float) (clone $invoices)->sum('amount_paid'), 2),
                'overdue' => (clone $invoices)->overdue()->count(),
                'count' => (clone $invoices)->count(),
            ],
            'emailDefaults' => ClientStatement::emailDefaults($client),
            'invoices' => (clone $invoices)->latest('date')->latest('id')->take(20)
                ->get(['id', 'client_id', 'invoice_number', 'status', 'total', 'amount_paid', 'currency', 'date', 'due_date', 'viewed_at']),
        ]);
    }

    /** Everything they owe, as a PDF. */
    public function statement(Client $client)
    {
        Gate::authorize('view', $client);

        return ClientStatement::pdf($client)->stream(ClientStatement::filename($client));
    }

    public function edit(Client $client)
    {
        Gate::authorize('update', $client);

        return Inertia::render('Clients/Edit', ['client' => $client]);
    }

    public function update(ClientRequest $request, Client $client)
    {
        $client->update($request->validated());
        $this->toast("{$client->name} saved.");

        return redirect()->route('clients.show', $client);
    }

    public function destroy(Client $client)
    {
        Gate::authorize('delete', $client);

        $client->delete();
        $this->toast("{$client->name} moved to the trash. Their invoices are kept.", 'success', $this->undoTrash('client', [$client->id]));

        return redirect()->route('clients.index');
    }

    public function bulk(Request $request)
    {
        $data = $request->validate([
            'action' => 'required|in:delete',
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        Gate::authorize('create', Client::class);

        $clients = $request->user()->clients()->whereIn('id', $data['ids'])->get();
        $clients->each->delete();
        $count = $clients->count();
        $this->toast($count.' '.str('client')->plural($count).' moved to the trash. Their invoices are kept.', 'success', $this->undoTrash('client', $clients->modelKeys()));

        return back();
    }
}
