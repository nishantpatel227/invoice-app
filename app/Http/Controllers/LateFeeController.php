<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\LateFees;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Add or take off an overdue invoice's late fee by hand. */
class LateFeeController extends Controller
{
    public function store(Request $request, Invoice $invoice, LateFees $fees)
    {
        Gate::authorize('update', $invoice);
        $data = $request->validate(['amount' => 'required|numeric|min:0.01|max:99999999']);

        if ($fees->charge($invoice, (float) $data['amount'], $request->user())) {
            $this->toast(Money::format((float) $data['amount'], $invoice->currency)." late fee added to {$invoice->invoice_number}.");
        } else {
            $this->toast('Only an overdue invoice without a late fee can have one added.', 'error');
        }

        return back();
    }

    public function destroy(Request $request, Invoice $invoice, LateFees $fees)
    {
        Gate::authorize('update', $invoice);
        if ($fees->remove($invoice, $request->user())) {
            $this->toast("Late fee removed from {$invoice->invoice_number}.");
        }

        return back();
    }
}
