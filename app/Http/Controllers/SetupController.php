<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * After the first sign-in: business name, where they are (for taxes), a logo, then straight into the first invoice.
 * Only for the owner of a team that isn't set up yet; everyone else goes to the dashboard.
 */
class SetupController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $team = $request->user()->currentTeam;
        if ($team->setup_completed_at || ! $request->user()->can('manage', $team)) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Setup', [
            'business' => [
                'name' => $team->personal_team ? '' : $team->name,
                'province' => $team->province,
                'country' => $team->country,
                'logo_url' => $team->logoUrl(),
            ],
            'provinces' => config('taxes.provinces'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $team = $request->user()->currentTeam;
        Gate::authorize('manage', $team);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'province' => ['nullable', 'required_without:outside_canada', Rule::in(array_keys(config('taxes.provinces')))],
            'outside_canada' => 'boolean',
            'country' => 'nullable|required_if:outside_canada,true|string|max:255',
            'timezone' => 'nullable|string|max:64',
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'tax_name' => 'nullable|string|max:40',
            'tax_rate' => 'nullable|numeric|min:0|max:100',
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048|dimensions:max_width=3000,max_height=3000',
        ], [
            'province.required_without' => 'Choose your province, or tick “Outside Canada”.',
            'country.required_if' => 'Which country is your business in?',
        ]);

        $outside = $request->boolean('outside_canada');
        $team->fill([
            'name' => $data['name'],
            'province' => $outside ? null : $data['province'],
            'country' => $outside ? $data['country'] : 'Canada',
            'setup_completed_at' => now(),
            'timezone' => $outside ? $this->browserZone($request) : null,
        ]);
        if ($outside) {
            $rate = (float) ($data['tax_rate'] ?? 0);
            $team->fill([
                'default_currency' => strtoupper($data['currency'] ?? '') ?: $team->default_currency,
                'default_tax_code' => $rate > 0 ? 'custom' : 'none',
                'custom_tax_name' => $rate > 0 ? ($data['tax_name'] ?? null) : null,
                'custom_tax_rate' => $rate > 0 ? $rate : null,
            ]);
        }
        if ($request->hasFile('logo')) {
            $team->logo_path = $request->file('logo')->store("logos/{$team->id}", 'public');
        }
        $team->save();

        $this->toast('You’re all set. Here’s your first invoice.');

        return redirect()->route('invoices.create');
    }

    public function skip(Request $request): RedirectResponse
    {
        $team = $request->user()->currentTeam;
        Gate::authorize('manage', $team);
        $team->forceFill(['setup_completed_at' => now(), 'timezone' => $team->timezone ?? $this->browserZone($request)])->save();

        return redirect()->route('dashboard');
    }

    /** The browser's time zone, when it's one PHP knows. A wrong one is ignored: it can be set in Settings. */
    private function browserZone(Request $request): ?string
    {
        $zone = $request->input('timezone');

        return in_array($zone, timezone_identifiers_list(), true) ? $zone : null;
    }
}
