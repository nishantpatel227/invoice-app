<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\InvoiceWriter;
use App\Support\DailyCount;
use App\Support\GuestInvoiceRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Saves the invoices a visitor made in the free generator (kept in their browser) to
 * their account, after they sign up or sign in. They arrive as drafts in the current team.
 */
class GuestImportController extends Controller
{
    public const LIMIT = 50;

    public function __construct(private InvoiceWriter $writer) {}

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Invoice::class);

        $request->validate([
            'invoices' => ['required', 'string', 'max:2000000'],
            'logo' => ['nullable', 'file', 'mimetypes:image/png,image/jpeg', 'max:500', 'dimensions:max_width=2000,max_height=2000'],
        ]);

        $entries = json_decode($request->string('invoices'), true);
        if (! is_array($entries) || ! array_is_list($entries) || count($entries) > self::LIMIT) {
            throw ValidationException::withMessages(['invoices' => 'Those invoices couldn’t be read. Nothing was saved.']);
        }

        $invoices = collect($entries)
            ->map(fn ($entry) => $this->validated($entry))
            ->filter(fn (array $data) => filled($data['to_name'] ?? null) || count($data['items']) > 0)
            ->values();

        $user = $request->user();
        $team = $user->currentTeam;
        $firstInvoices = ! Invoice::withTrashed()->where('team_id', $team->id)->exists();

        $saved = DB::transaction(fn () => $invoices->reverse()->map(fn (array $data) => $this->save($user, $data))->count());

        if ($request->hasFile('logo') && ! $team->logo_path) {
            $team->update(['logo_path' => $request->file('logo')->store("logos/{$team->id}", 'public')]);
        }

        // A daily total only: a new account whose first invoices came from the free generator.
        if ($saved > 0 && $firstInvoices && $user->created_at?->gt(now()->subDay())) {
            DailyCount::increment(DailyCount::GUEST_SIGNUP);
        }

        $this->toast($saved === 1 ? 'Saved 1 invoice from this browser as a draft.' : "Saved {$saved} invoices from this browser as drafts.");

        return redirect()->route('invoices.index');
    }

    /** One invoice from the browser, checked like the free generator checks it, but nothing is required yet. */
    private function validated(mixed $entry): array
    {
        $form = is_array($entry) && is_array($entry['form'] ?? null) ? $entry['form'] : [];
        $invoiceTax = is_string($entry['invoiceTax'] ?? null) ? $entry['invoiceTax'] : 'none';

        // Lines left blank in the editor are dropped; the rest use the invoice tax unless they chose their own.
        $form['items'] = collect(is_array($form['items'] ?? null) ? $form['items'] : [])
            ->filter(fn ($item) => is_array($item) && filled($item['description'] ?? null))
            ->map(fn (array $item) => [
                'description' => $item['description'],
                'quantity' => $item['quantity'] ?? 1,
                'rate' => ($item['rate'] ?? '') === '' ? 0 : $item['rate'],
                'tax_code' => $item['tax_code'] ?? $invoiceTax,
            ])
            ->values()->all();
        $form = array_map(fn ($value) => $value === '' ? null : $value, $form);

        $validator = Validator::make($form, GuestInvoiceRules::rules(amountDiscount: ($form['discount_type'] ?? null) === 'amount', draft: true));
        if ($validator->fails()) {
            $number = is_string($form['invoice_number'] ?? null) ? $form['invoice_number'] : 'One invoice';
            throw ValidationException::withMessages(['invoices' => "{$number}: {$validator->errors()->first()} Nothing was saved."]);
        }

        return $validator->validated();
    }

    private function save($user, array $data): Invoice
    {
        $teamId = $user->current_team_id;
        $number = $data['invoice_number'] ?? null;
        if (! $number || Invoice::withTrashed()->where('team_id', $teamId)->where('invoice_number', $number)->exists()) {
            $number = Invoice::nextNumberFor($teamId);
        }

        try {
            $invoice = $this->writer->create(Invoice::class, $user, [
                ...$data,
                'invoice_number' => $number,
                'from_name' => $data['from_name'] ?? '',
                'date' => $data['date'] ?? today()->toDateString(),
                'to_name' => $data['to_name'] ?? null,
                'to_address' => $data['to_address'] ?? null,
                'status' => 'draft',
            ]);
        } catch (ValidationException $e) {
            // Shown in the import prompt, which reads the invoices error
            throw ValidationException::withMessages(['invoices' => ($data['invoice_number'] ?? 'One invoice').": {$e->validator->errors()->first()} Nothing was saved."]);
        }
        if (isset($data['currency'])) {
            $invoice->update(['currency' => $data['currency']]);
        }

        // What was already received becomes a payment, which also marks the invoice sent (or paid).
        $paid = min(round((float) ($data['amount_paid'] ?? 0), 2), (float) $invoice->total);
        if ($paid > 0) {
            $invoice->payments()->create([
                'team_id' => $teamId,
                'user_id' => $user->id,
                'amount' => $paid,
                'paid_at' => $invoice->date,
                'method' => 'other',
                'notes' => 'Recorded in the free invoice generator.',
            ]);
        }

        return $invoice;
    }
}
