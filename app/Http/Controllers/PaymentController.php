<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Support\BusinessDay;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Record money received (part or all of an invoice), or remove a mistake. */
class PaymentController extends Controller
{
    public function store(Request $request, Invoice $invoice)
    {
        Gate::authorize('update', $invoice);
        abort_if($invoice->status === 'draft' && ! $request->boolean('send'), 422, 'Mark the invoice sent before recording a payment.');

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:'.max(0.01, $invoice->balance)],
            'paid_at' => 'required|date|before_or_equal:'.BusinessDay::today()->toDateString(),
            'method' => ['required', Rule::in(array_keys(Payment::METHODS))],
            'reference' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:1000',
        ], ['amount.max' => 'That’s more than the '.Money::format($invoice->balance, $invoice->currency).' still owed.']);

        $payment = $invoice->payments()->create([...$data, 'team_id' => $invoice->team_id, 'user_id' => $request->user()->id]);
        $this->log($invoice, 'recorded a payment of '.Money::format($payment->amount, $invoice->currency).' on '.$invoice->invoice_number);

        $invoice->refresh();
        $this->toast($invoice->status === 'paid'
            ? "{$invoice->invoice_number} is paid in full."
            : Money::format($payment->amount, $invoice->currency).' recorded. '.Money::format($invoice->balance, $invoice->currency).' still owed.');

        return back();
    }

    public function destroy(Request $request, Invoice $invoice, Payment $payment)
    {
        Gate::authorize('update', $invoice);
        abort_unless($payment->invoice_id === $invoice->id, 404);

        $payment->delete();
        $this->log($invoice, 'removed a payment of '.Money::format($payment->amount, $invoice->currency).' from '.$invoice->invoice_number);
        $this->toast('Payment removed.');

        return back();
    }

    private function log(Invoice $invoice, string $text): void
    {
        activity('invoice')->performedOn($invoice)->causedBy(auth()->user())->event('payment')->log($text);
    }
}
