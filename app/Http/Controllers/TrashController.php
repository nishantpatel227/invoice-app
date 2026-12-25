<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Estimate;
use App\Models\Expense;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/** Deleted invoices, estimates, clients and expenses wait here for Invoice::TRASH_DAYS days before they're gone for good. */
class TrashController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $daysLeft = fn ($model) => max(0, Invoice::TRASH_DAYS - (int) $model->deleted_at->startOfDay()->diffInDays(today()));

        return Inertia::render('Trash/Index', [
            'invoices' => $user->invoices()->onlyTrashed()->with('client:id,name')->latest('deleted_at')
                ->get(['id', 'client_id', 'to_name', 'invoice_number', 'status', 'total', 'currency', 'deleted_at'])
                ->map(fn (Invoice $i) => [
                    'id' => $i->id,
                    'title' => $i->invoice_number,
                    'subtitle' => $i->billToName() ?: 'No client',
                    'total' => $i->total,
                    'currency' => $i->currency,
                    'deleted_at' => $i->deleted_at->toIso8601String(),
                    'days_left' => $daysLeft($i),
                ]),
            'estimates' => $user->estimates()->onlyTrashed()->with('client:id,name')->latest('deleted_at')
                ->get(['id', 'client_id', 'to_name', 'invoice_number', 'status', 'total', 'currency', 'deleted_at'])
                ->map(fn (Estimate $i) => [
                    'id' => $i->id,
                    'title' => $i->invoice_number,
                    'subtitle' => $i->billToName() ?: 'No client',
                    'total' => $i->total,
                    'currency' => $i->currency,
                    'deleted_at' => $i->deleted_at->toIso8601String(),
                    'days_left' => $daysLeft($i),
                ]),
            'clients' => $user->clients()->onlyTrashed()->latest('deleted_at')
                ->get(['id', 'name', 'email', 'deleted_at'])
                ->map(fn (Client $c) => [
                    'id' => $c->id,
                    'title' => $c->name,
                    'subtitle' => $c->email ?? '',
                    'deleted_at' => $c->deleted_at->toIso8601String(),
                    'days_left' => $daysLeft($c),
                ]),
            'expenses' => $user->expenses()->onlyTrashed()->latest('deleted_at')
                ->get(['id', 'vendor', 'date', 'amount', 'tax_amount', 'currency', 'deleted_at'])
                ->map(fn (Expense $e) => [
                    'id' => $e->id,
                    'title' => $e->vendor,
                    'subtitle' => $e->date->isoFormat('MMM D, YYYY'),
                    'total' => $e->total(),
                    'currency' => $e->currency,
                    'deleted_at' => $e->deleted_at->toIso8601String(),
                    'days_left' => $daysLeft($e),
                ]),
            'trashDays' => Invoice::TRASH_DAYS,
        ]);
    }

    public function restore(Request $request)
    {
        [$type, $items] = $this->items($request);

        DB::transaction(fn () => $items->each->restore());
        $count = $items->count();
        $this->toast(match (true) {
            $count !== 1 => "{$count} {$type}s restored.",
            $type === 'client' => "{$items->first()->name} restored.",
            $type === 'expense' => "The {$items->first()->vendor} expense is restored.",
            default => "{$items->first()->invoice_number} restored.",
        });

        return back();
    }

    /** Delete for good, before the trash empties itself. */
    public function destroy(Request $request)
    {
        [$type, $items] = $this->items($request);

        DB::transaction(function () use ($items, $type) {
            foreach ($items as $item) {
                if (in_array($type, ['invoice', 'estimate'], true)) {
                    $item->items()->delete();
                }
                $item->forceDelete();
            }
        });
        $count = $items->count();
        $this->toast($count.' '.str($type)->plural($count).' deleted for good.');

        return back();
    }

    /** @return array{0: string, 1: Collection} */
    private function items(Request $request): array
    {
        Gate::authorize('create', Invoice::class); // owners and accountants

        $data = $request->validate([
            'type' => 'required|in:invoice,estimate,client,expense',
            'ids' => 'required|array|min:1|max:200',
            'ids.*' => 'integer',
        ]);

        $query = match ($data['type']) {
            'invoice' => $request->user()->invoices(),
            'estimate' => $request->user()->estimates(),
            'expense' => $request->user()->expenses(),
            default => $request->user()->clients(),
        };

        return [$data['type'], $query->onlyTrashed()->whereIn('id', $data['ids'])->get()];
    }
}
