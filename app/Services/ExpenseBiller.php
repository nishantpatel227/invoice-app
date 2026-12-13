<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\User;
use App\Support\Taxes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bills expenses on to a client: each becomes a line at cost (before tax; the invoice's tax applies) on a new
 * draft or on a draft the client already has. The line is a copy, so editing the expense later doesn't change
 * the invoice. Each expense can be on one line at a time: the rows are locked, and the claim is a conditional
 * update against a unique column, so two people billing the same expense at once can't both win.
 */
class ExpenseBiller
{
    public function __construct(private InvoiceWriter $writer) {}

    /** @param  array<int, int>  $ids */
    public function toNewInvoice(User $user, array $ids): Invoice
    {
        return DB::transaction(function () use ($user, $ids) {
            $expenses = $this->lock($user, $ids);
            $client = $this->clientFor($expenses);
            $team = $user->currentTeam;
            $this->checkCurrency($expenses, $client->currency ?: ($team->default_currency ?: 'CAD'));

            $invoice = $this->writer->create(Invoice::class, $user, [
                'client_id' => $client->id,
                'from_name' => $team->name,
                'invoice_number' => Invoice::nextNumberFor($team->id),
                'date' => today()->toDateString(),
                'due_date' => today()->addDays((int) ($team->default_terms_days ?? 14))->toDateString(),
                'notes' => $team->default_notes ?? 'Thank you for your business!',
                'terms' => $team->default_terms ?? '',
                'status' => 'draft',
                'discount' => 0,
                'shipping' => 0,
                'tax_percent' => 0,
                'items' => $this->lines($expenses, $this->taxCodeFor($client, $user)),
            ]);
            $this->claim($invoice, $expenses);

            activity('invoice')->performedOn($invoice)->causedBy($user)->event('billed')
                ->log('billed '.$this->count($expenses)." on a new invoice, {$invoice->invoice_number}");

            return $invoice;
        });
    }

    /** @param  array<int, int>  $ids */
    public function toDraft(User $user, Invoice $draft, array $ids): Invoice
    {
        return DB::transaction(function () use ($user, $draft, $ids) {
            $draft = Invoice::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            if ($draft->status !== 'draft' || $draft->team_id !== $user->current_team_id) {
                throw ValidationException::withMessages(['invoice_id' => 'Expenses can only go on a draft invoice. Pick a draft, or start a new invoice.']);
            }

            $expenses = $this->lock($user, $ids);
            $client = $this->clientFor($expenses);
            if ($draft->client_id !== $client->id) {
                throw ValidationException::withMessages(['invoice_id' => "{$draft->invoice_number} is for a different client."]);
            }
            $this->checkCurrency($expenses, $draft->currency);

            $existing = $draft->items()->orderBy('id')->get();
            $taxCode = $existing->pluck('tax_code')->filter()->first() ?? $this->taxCodeFor($client, $user);
            $this->writer->update($draft, [
                ...$draft->only('discount', 'discount_type', 'shipping', 'tax_percent', 'tax_name'),
                'items' => [
                    ...$existing->map(fn ($i) => $i->only('id', 'description', 'quantity', 'rate', 'tax_code', 'product_id'))->all(),
                    ...$this->lines($expenses, $taxCode),
                ],
            ]);
            $this->claim($draft, $expenses);

            activity('invoice')->performedOn($draft)->causedBy($user)->event('billed')
                ->log('billed '.$this->count($expenses)." on {$draft->invoice_number}");

            return $draft;
        });
    }

    /**
     * Lock the chosen expenses and check each can still be billed.
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, Expense>
     */
    private function lock(User $user, array $ids): Collection
    {
        $expenses = Expense::where('team_id', $user->current_team_id)->whereIn('id', $ids)
            ->orderBy('date')->orderBy('id')->lockForUpdate()->get();

        if ($expenses->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['ids' => 'Some of those expenses were deleted. Refresh the page and try again.']);
        }
        if ($expenses->contains(fn (Expense $e) => $e->isBilled())) {
            throw ValidationException::withMessages(['ids' => 'Some of those expenses are already on an invoice. Refresh the page to see where.']);
        }
        if ($expenses->contains(fn (Expense $e) => ! $e->billable || ! $e->client_id)) {
            throw ValidationException::withMessages(['ids' => 'Only billable expenses with a client can go on an invoice.']);
        }

        return $expenses;
    }

    /** @param  Collection<int, Expense>  $expenses */
    private function clientFor(Collection $expenses): Client
    {
        if ($expenses->pluck('client_id')->unique()->count() > 1) {
            throw ValidationException::withMessages(['ids' => 'Pick expenses for one client at a time.']);
        }
        $client = Client::find($expenses->first()->client_id);
        if (! $client) {
            throw ValidationException::withMessages(['ids' => 'That client was deleted. Restore them from the trash first.']);
        }

        return $client;
    }

    /** @param  Collection<int, Expense>  $expenses */
    private function checkCurrency(Collection $expenses, string $currency): void
    {
        $other = $expenses->first(fn (Expense $e) => strtoupper($e->currency) !== strtoupper($currency));
        if ($other) {
            throw ValidationException::withMessages(['ids' => "The invoice is in {$currency}, but the {$other->vendor} expense is in {$other->currency}. Bill it on a {$other->currency} invoice instead."]);
        }
    }

    /** The usual tax for the client's province, as the editor would pick for a new line. */
    private function taxCodeFor(Client $client, User $user): string
    {
        $team = $user->currentTeam;
        $fallback = $team->default_tax_code ?: Taxes::defaultFor($team->province, $team->country, 'none');

        return Taxes::defaultFor($client->billing_state, $client->billing_country, $fallback);
    }

    /** @param  Collection<int, Expense>  $expenses */
    private function lines(Collection $expenses, string $taxCode): array
    {
        return $expenses->map(fn (Expense $e) => [
            'description' => $e->lineDescription(),
            'quantity' => 1,
            'rate' => $e->amount,
            'tax_code' => $taxCode,
            'expense_id' => $e->id,
        ])->values()->all();
    }

    /**
     * Point each expense at its new line. The unique column is the backstop if another request got there first.
     *
     * @param  Collection<int, Expense>  $expenses
     */
    private function claim(Invoice $invoice, Collection $expenses): void
    {
        $lines = $invoice->items()->whereIn('expense_id', $expenses->pluck('id'))->pluck('id', 'expense_id');

        foreach ($expenses as $expense) {
            $claimed = Expense::whereKey($expense->id)->whereNull('invoice_item_id')
                ->update(['invoice_item_id' => $lines[$expense->id] ?? null]);
            if ($claimed !== 1 || ! isset($lines[$expense->id])) {
                throw ValidationException::withMessages(['ids' => 'Some of those expenses were just billed by someone else. Refresh the page to see where.']);
            }
        }
    }

    /** @param  Collection<int, Expense>  $expenses */
    private function count(Collection $expenses): string
    {
        return $expenses->count() === 1 ? 'the '.$expenses->first()->vendor.' expense' : $expenses->count().' expenses';
    }
}
