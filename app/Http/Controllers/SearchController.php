<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/** Results for the ⌘K command palette. */
class SearchController extends Controller
{
    public function __invoke(Request $request)
    {
        $term = trim((string) $request->query('q', ''));
        $user = $request->user();

        if (mb_strlen($term) < 1) {
            return response()->json(['invoices' => [], 'clients' => []]);
        }

        return response()->json([
            'invoices' => $user->invoices()->with('client:id,name')->search($term)->latest()->take(5)
                ->get(['id', 'client_id', 'to_name', 'invoice_number', 'status', 'total', 'amount_paid', 'currency', 'due_date', 'viewed_at'])
                ->map(fn ($i) => [
                    'id' => $i->id,
                    'number' => $i->invoice_number,
                    'client' => $i->billToName(),
                    'status' => $i->display_status,
                    'total' => $i->total,
                    'currency' => $i->currency,
                ]),
            'clients' => $user->clients()->search($term)->orderBy('name')->take(5)
                ->get(['id', 'name', 'company_name', 'email']),
        ]);
    }
}
