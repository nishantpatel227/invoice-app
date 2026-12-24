<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\RecurringProfile;
use App\Services\ExpenseBiller;
use App\Support\BusinessDay;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Expenses (#36): what the business spent, with the receipt, and billing the billable ones on to clients. */
class ExpenseController extends Controller
{
    private const STATUSES = ['all', 'unbilled', 'billed', 'internal', 'recurring'];

    public function index(Request $request)
    {
        $user = $request->user();
        $team = $user->currentTeam;
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : 'all',
            'client' => $request->integer('client') ?: null,
        ];

        $expenses = $user->expenses()
            ->with(['client:id,name', 'invoiceItem.invoice:id,invoice_number,status'])
            ->when($filters['q'] !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('vendor', 'like', "%{$filters['q']}%")->orWhere('description', 'like', "%{$filters['q']}%")))
            ->when($filters['client'], fn ($q, $id) => $q->where('client_id', $id))
            ->when($filters['status'] === 'unbilled', fn ($q) => $q->unbilled())
            ->when($filters['status'] === 'billed', fn ($q) => $q->whereNotNull('invoice_item_id'))
            ->when($filters['status'] === 'internal', fn ($q) => $q->where('billable', false))
            ->when($filters['status'] === 'recurring', fn ($q) => $q->whereNotNull('frequency'))
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Expense $e) => $this->row($e));

        // What's waiting to be billed, per client and currency, so the page can offer "Bill these"
        $unbilled = $user->expenses()->unbilled()->with('client:id,name')->orderBy('date')->orderBy('id')
            ->get(['id', 'client_id', 'currency', 'amount'])
            ->groupBy(fn (Expense $e) => $e->client_id.'-'.$e->currency)
            ->map(fn ($group) => [
                'client' => $group->first()->client?->only('id', 'name'),
                'currency' => $group->first()->currency,
                'count' => $group->count(),
                'amount' => round($group->sum('amount'), 2),
                'ids' => $group->take(100)->modelKeys(),
            ])
            ->filter(fn ($g) => $g['client'] !== null);

        return Inertia::render('Expenses/Index', [
            'expenses' => $expenses,
            'filters' => $filters,
            'total' => $user->expenses()->count(),
            'unbilled' => $unbilled->values(),
            'clients' => $user->clients()->orderBy('name')->get(['id', 'name', 'currency']),
            // Drafts that expenses can be added to, matched to the client on the page
            'drafts' => $user->invoices()->where('status', 'draft')->whereNotNull('client_id')
                ->latest('id')->limit(200)->get(['id', 'invoice_number', 'client_id', 'currency', 'total']),
            'frequencies' => RecurringProfile::FREQUENCIES,
            'categories' => config('expenses.categories'),
            'currency' => $team->default_currency ?: 'CAD',
            'receiptTypes' => config('expenses.receipt_mimes'),
            'receiptMaxMb' => (int) (config('expenses.receipt_max_kb') / 1024),
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('create', Expense::class);

        $data = $this->validated($request);
        $team = $request->user()->currentTeam;
        $expense = new Expense(['team_id' => $team->id, 'user_id' => $request->user()->id]);
        $expense->fill($this->fields($data));
        if ($request->file('receipt') instanceof UploadedFile) {
            $this->attachReceipt($expense, $request->file('receipt'));
        }
        $this->saveExpense($expense, $data);

        $this->toast("Expense from {$expense->vendor} saved.");

        return back();
    }

    public function update(Request $request, Expense $expense)
    {
        Gate::authorize('update', $expense);

        $data = $this->validated($request, $expense);
        $fields = $this->fields($data);

        // Once it's on an invoice, who it's billed to can't change underneath that invoice
        if ($expense->isBilled()) {
            $number = $expense->invoiceItem?->invoice?->invoice_number ?? 'its invoice';
            foreach (['billable' => 'billable setting', 'client_id' => 'client', 'currency' => 'currency'] as $key => $label) {
                if ($fields[$key] != $expense->getAttribute($key)) {
                    throw ValidationException::withMessages([$key => "This expense is billed on {$number}. Remove its line from the invoice first to change the {$label}."]);
                }
            }
        }

        $expense->fill($fields);
        $old = $expense->receipt_path;
        if ($request->file('receipt') instanceof UploadedFile) {
            $this->attachReceipt($expense, $request->file('receipt'));
        } elseif ($request->boolean('remove_receipt')) {
            $expense->forceFill(['receipt_path' => null, 'receipt_name' => null]);
        }
        $this->saveExpense($expense, $data);
        if ($old && $old !== $expense->receipt_path) {
            Storage::disk('local')->delete($old);
        }

        $this->toast($expense->isBilled() && $expense->wasChanged('amount')
            ? 'Expense saved. The invoice keeps the amount it was billed at: change the line there if it should match.'
            : 'Expense saved.');

        return back();
    }

    public function destroy(Expense $expense)
    {
        Gate::authorize('delete', $expense);

        $expense->delete();
        $this->toast("The {$expense->vendor} expense moved to the trash.".($expense->isBilled() ? ' The invoice keeps its line.' : ''), 'success', $this->undoTrash('expense', [$expense->id]));

        return back();
    }

    /** The receipt, only for people in the team. Served from the private disk, never a public URL. */
    public function receipt(Expense $expense)
    {
        Gate::authorize('view', $expense);
        abort_unless($expense->receipt_path && Storage::disk('local')->exists($expense->receipt_path), 404);

        return Storage::disk('local')->response($expense->receipt_path, $expense->receipt_name ?: basename($expense->receipt_path), [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Put unbilled expenses on a new invoice, or on a draft the client already has. */
    public function bill(Request $request, ExpenseBiller $biller)
    {
        Gate::authorize('create', Expense::class);
        Gate::authorize('create', Invoice::class);

        $data = $request->validate([
            'ids' => 'required|array|min:1|max:100',
            'ids.*' => 'integer',
            'invoice_id' => 'nullable|integer',
        ]);
        $ids = array_map('intval', $data['ids']);

        if ($data['invoice_id'] ?? null) {
            $draft = $request->user()->invoices()->findOrFail($data['invoice_id']);
            Gate::authorize('update', $draft);
            $invoice = $biller->toDraft($request->user(), $draft, $ids);
            $this->toast(count($ids).' '.str('expense')->plural(count($ids))." added to {$invoice->invoice_number}. Check it over, then send it.");
        } else {
            $invoice = $biller->toNewInvoice($request->user(), $ids);
            $this->toast("{$invoice->invoice_number} has your ".str('expense')->plural(count($ids)).' at cost. Check it over, then send it.');
        }

        return redirect()->route('invoices.edit', $invoice);
    }

    private function validated(Request $request, ?Expense $expense = null): array
    {
        $teamId = $request->user()->current_team_id;

        return $request->validate([
            'date' => 'required|date',
            'frequency' => ['nullable', Rule::in(array_keys(RecurringProfile::FREQUENCIES)), Rule::prohibitedIf((bool) $expense?->source_expense_id)],
            'vendor' => 'required|string|max:255',
            'category' => ['required', Rule::in(array_keys(config('expenses.categories')))],
            'description' => 'nullable|string|max:500',
            'amount' => 'required|numeric|min:0.01|max:99999999',
            'tax_amount' => 'nullable|numeric|min:0|max:99999999',
            'currency' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'billable' => 'boolean',
            'client_id' => ['nullable', 'required_if_accepted:billable', 'integer', Rule::exists('clients', 'id')->where('team_id', $teamId)->whereNull('deleted_at')],
            'receipt' => ['nullable', 'file', 'mimes:'.implode(',', config('expenses.receipt_mimes')), 'max:'.config('expenses.receipt_max_kb')],
            'remove_receipt' => 'boolean',
        ], [
            'client_id.required_if_accepted' => 'Pick the client to bill this to, or untick billable.',
        ]);
    }

    private function saveExpense(Expense $expense, array $data): void
    {
        if (array_key_exists('frequency', $data)) {
            $expense->frequency = $data['frequency'];
        }
        if ($expense->isDirty(['frequency', 'date']) || ($expense->frequency && ! $expense->next_run_on)) {
            $expense->next_run_on = $expense->frequency ? $expense->nextOccurrence(BusinessDay::today()) : null;
        }
        $expense->save();
    }

    private function fields(array $data): array
    {
        return [
            'date' => $data['date'],
            'vendor' => trim($data['vendor']),
            'category' => $data['category'],
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'amount' => round((float) $data['amount'], 2),
            'tax_amount' => round((float) ($data['tax_amount'] ?? 0), 2),
            'currency' => strtoupper($data['currency']),
            'billable' => (bool) ($data['billable'] ?? false),
            // A client is only kept on billable expenses
            'client_id' => ($data['billable'] ?? false) ? (int) $data['client_id'] : null,
        ];
    }

    private function attachReceipt(Expense $expense, UploadedFile $file): void
    {
        $expense->forceFill([
            'receipt_path' => $file->store("receipts/{$expense->team_id}", 'local'),
            'receipt_name' => mb_substr(preg_replace('/[^\w.\- ]+/u', '_', $file->getClientOriginalName()) ?: 'receipt', 0, 200),
        ]);
    }

    private function row(Expense $e): array
    {
        $invoice = $e->invoiceItem?->invoice;

        return [
            'id' => $e->id,
            'frequency' => $e->frequency,
            'next_run_on' => $e->next_run_on?->toDateString(),
            'generated' => (bool) $e->source_expense_id,
            'date' => $e->date->toDateString(),
            'vendor' => $e->vendor,
            'category' => $e->category,
            'description' => $e->description,
            'amount' => $e->amount,
            'tax_amount' => $e->tax_amount,
            'total' => $e->total(),
            'currency' => $e->currency,
            'billable' => $e->billable,
            'client' => $e->client ? ['id' => $e->client->id, 'name' => $e->client->name] : null,
            'invoice' => $invoice ? ['id' => $invoice->id, 'invoice_number' => $invoice->invoice_number, 'status' => $invoice->status] : null,
            'receipt' => $e->receipt_path ? ['name' => $e->receipt_name, 'url' => route('expenses.receipt', $e)] : null,
        ];
    }
}
