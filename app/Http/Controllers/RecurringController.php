<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Models\Invoice;
use App\Models\RecurringProfile;
use App\Services\RecurringRunner;
use App\Support\BusinessDay;
use App\Support\InvoiceTotals;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Invoices that repeat: made from an existing invoice, run by invoices:run-recurring each morning. */
class RecurringController extends Controller
{
    public function index(Request $request)
    {
        $team = $request->user()->currentTeam;

        $profiles = RecurringProfile::where('team_id', $team->id)->with(['client:id,name', 'lastInvoice:id,invoice_number,date'])
            ->orderByDesc('is_active')->orderBy('next_run_on')->get()
            ->map(fn (RecurringProfile $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'client' => $p->client?->name,
                'frequency' => $p->frequency,
                'next_run_on' => $p->next_run_on?->toDateString(),
                'ends_on' => $p->ends_on?->toDateString(),
                'auto_send' => $p->auto_send,
                'is_active' => $p->is_active,
                'invoices_created' => $p->invoices_created,
                'last_invoice' => $p->lastInvoice?->only('id', 'invoice_number'),
                'amount' => $this->amount($p),
                'currency' => $p->client?->currency ?? $team->default_currency,
            ]);

        return Inertia::render('Recurring/Index', [
            'profiles' => $profiles,
            'frequencies' => RecurringProfile::FREQUENCIES,
        ]);
    }

    /** "Make recurring" on an invoice. */
    public function store(Request $request, Invoice $invoice)
    {
        Gate::authorize('update', $invoice);
        if (! $invoice->client_id) {
            $this->toast('Recurring invoices need a saved client. Pick one on the invoice first.', 'error');

            return back();
        }
        $data = $this->validated($request, true);

        $profile = RecurringProfile::create([
            ...$data,
            'anchor_day' => CarbonImmutable::parse($data['next_run_on'])->day,
            'team_id' => $invoice->team_id,
            'client_id' => $invoice->client_id,
            'user_id' => $request->user()->id,
            'name' => $data['name'] ?? null,
            'template' => RecurringRunner::templateFrom($invoice),
            'is_active' => true,
        ]);
        $invoice->forceFill(['recurring_profile_id' => $profile->id])->saveQuietly();

        activity('invoice')->performedOn($invoice)->causedBy($request->user())->event('recurring')
            ->log("made {$invoice->invoice_number} recurring (".strtolower(RecurringProfile::FREQUENCIES[$profile->frequency]).')');
        $this->toast('Recurring schedule saved. The next invoice is made on '.$profile->next_run_on->format('M j, Y').'.');

        return back();
    }

    public function update(Request $request, RecurringProfile $recurring)
    {
        $this->authorizeProfile($request, $recurring);
        $recurring->fill($this->validated($request, false));
        if ($recurring->isDirty('next_run_on')) {
            $recurring->anchor_day = $recurring->next_run_on->day;
        }
        $recurring->save();
        $this->toast('Recurring schedule updated.');

        return back();
    }

    public function toggle(Request $request, RecurringProfile $recurring)
    {
        $this->authorizeProfile($request, $recurring);
        // Pausing is always allowed; resuming needs the paid plan
        if (! $recurring->is_active && ! $request->user()->currentTeam->canUse(Feature::Recurring)) {
            $this->upgradePrompt(Feature::Recurring);

            return back();
        }
        $recurring->update(['is_active' => ! $recurring->is_active]);
        $this->toast($recurring->is_active ? 'Schedule resumed.' : 'Schedule paused. No invoices will be made until you resume it.');

        return back();
    }

    /** Make the next one now, without waiting for the date. */
    public function runNow(Request $request, RecurringProfile $recurring, RecurringRunner $runner)
    {
        $this->authorizeProfile($request, $recurring);
        $invoice = $runner->run($recurring->load(['team', 'client', 'user']), BusinessDay::today());
        if (! $invoice) {
            $this->toast('This schedule’s client was deleted, so it has been paused.', 'error');

            return back();
        }
        $this->toast("{$invoice->invoice_number} created.");

        return redirect()->route('invoices.show', $invoice);
    }

    public function destroy(Request $request, RecurringProfile $recurring)
    {
        $this->authorizeProfile($request, $recurring);
        $recurring->delete();
        $this->toast('Recurring schedule deleted. Invoices it already made are kept.');

        return back();
    }

    private function validated(Request $request, bool $creating): array
    {
        return $request->validate([
            'name' => 'nullable|string|max:255',
            'frequency' => ['required', Rule::in(array_keys(RecurringProfile::FREQUENCIES))],
            'next_run_on' => ['required', 'date', $creating ? 'after_or_equal:'.BusinessDay::today()->toDateString() : 'date'],
            'ends_on' => 'nullable|date|after_or_equal:next_run_on',
            'auto_send' => 'boolean',
        ]);
    }

    private function authorizeProfile(Request $request, RecurringProfile $profile): void
    {
        $user = $request->user();
        abort_unless($profile->team_id === $user->current_team_id, 404);
        abort_unless($user->canEditTeamData(), 403);
    }

    private function amount(RecurringProfile $p): float
    {
        $t = $p->template;
        $items = $t['items'] ?? [];

        return InvoiceTotals::calculate($items, (float) ($t['discount'] ?? 0), (float) ($t['shipping'] ?? 0), (float) ($t['tax_percent'] ?? 0), $t['tax_name'] ?? null, $t['discount_type'] ?? 'percent')['total'];
    }
}
