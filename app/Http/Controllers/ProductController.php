<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Models\Invoice;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Products and services: what the business sells often, ready to add to an invoice. */
class ProductController extends Controller
{
    public function index(Request $request)
    {
        $team = $request->user()->currentTeam;
        $q = trim((string) $request->query('q', ''));

        return Inertia::render('Products/Index', [
            'products' => $team->products()
                ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('description', 'like', "%{$q}%")))
                ->orderByDesc('is_active')->orderBy('name')->get(),
            'total' => $team->products()->count(),
            'usableIds' => $team->usableIds(Feature::Products),
            'q' => $q,
            'units' => Product::UNITS,
            'taxCodes' => config('taxes.codes'),
            'currency' => $team->default_currency ?: 'CAD',
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('create', Invoice::class);

        $product = $request->user()->currentTeam->products()->create($this->validated($request));
        $this->toast("{$product->name} added to Products & services.");

        return back();
    }

    public function update(Request $request, Product $product)
    {
        $this->authorizeProduct($request, $product);

        $product->update($this->validated($request));
        $this->toast("{$product->name} saved.");

        return back();
    }

    public function destroy(Request $request, Product $product)
    {
        $this->authorizeProduct($request, $product);

        $product->delete();
        $this->toast("{$product->name} removed from Products & services. Invoices that used it keep their lines.");

        return back();
    }

    private function authorizeProduct(Request $request, Product $product): void
    {
        abort_unless($product->team_id === $request->user()->current_team_id, 404);
        Gate::authorize('create', Invoice::class);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'unit_price' => 'required|numeric|min:0|max:99999999',
            'unit' => ['nullable', Rule::in(Product::UNITS)],
            'tax_code' => ['nullable', Rule::in(array_keys(config('taxes.codes')))],
            'is_active' => 'boolean',
        ]);
    }
}
