<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Support\BusinessDay;
use App\Support\Taxes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** The business behind the open team: details on invoices, defaults, numbering, reminders, online payments. */
class BusinessSettingsController extends Controller
{
    public function edit(Request $request)
    {
        $team = $request->user()->currentTeam;
        Gate::authorize('view', $team);

        return Inertia::render('Settings/Business', [
            'business' => [
                ...$team->only([
                    'name', 'business_email', 'phone', 'website', 'address_line1', 'address_line2', 'city', 'province',
                    'postal_code', 'country', 'tax_number', 'default_currency', 'timezone', 'default_terms_days', 'default_tax_code',
                    'custom_tax_name', 'custom_tax_rate',
                    'default_notes', 'default_terms', 'invoice_prefix', 'estimate_prefix', 'number_padding',
                    'reminders_enabled', 'reminder_before_days', 'late_fee', 'late_fee_type', 'late_fee_days', 'late_fee_auto', 'email_subject', 'email_message',
                ]),
                'reminder_days' => $team->reminderSchedule(),
                'logo_url' => $team->logoUrl(),
                'stripe_key_set' => filled($team->stripe_secret),
                'stripe_connected' => $team->acceptsOnlinePayments(),
                'stripe_webhook_set' => filled($team->stripe_webhook_secret),
            ],
            'nextNumbers' => [
                'invoice' => Invoice::nextNumberFor($team->id),
                'estimate' => Estimate::nextNumberFor($team->id),
            ],
            'webhookUrl' => route('stripe.webhook', $team),
            'provinces' => config('taxes.provinces'),
            'taxCodes' => config('taxes.codes'),
            'timezones' => timezone_identifiers_list(),
            'canManage' => $request->user()->can('manage', $team),
        ]);
    }

    public function update(Request $request)
    {
        $team = $request->user()->currentTeam;
        Gate::authorize('manage', $team);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'business_email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:50',
            'website' => 'nullable|string|max:255',
            'address_line1' => 'nullable|string|max:255',
            'address_line2' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'province' => ['nullable', 'string', 'max:10'],
            'postal_code' => 'nullable|string|max:20',
            'country' => 'nullable|string|max:255',
            'tax_number' => 'nullable|string|max:50',
            'default_currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'timezone' => 'nullable|timezone:all',
            'default_terms_days' => 'required|integer|min:0|max:365',
            'default_tax_code' => ['nullable', Rule::in(array_keys(config('taxes.codes')))],
            'custom_tax_name' => 'nullable|string|max:40',
            'custom_tax_rate' => 'nullable|numeric|min:0|max:100|required_if:default_tax_code,custom',
            'default_notes' => 'nullable|string|max:2000',
            'default_terms' => 'nullable|string|max:2000',
            'invoice_prefix' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9{}\-\/#_ .]*$/'],
            'estimate_prefix' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9{}\-\/#_ .]*$/', 'different:invoice_prefix'],
            'number_padding' => 'required|integer|min:1|max:8',
            'reminders_enabled' => 'boolean',
            'reminder_days' => 'array|max:5',
            'reminder_days.*' => 'integer|min:1|max:365',
            'reminder_before_days' => 'nullable|integer|min:1|max:30',
            'late_fee' => ['nullable', 'numeric', 'min:0', $request->input('late_fee_type') === 'amount' ? 'max:99999999' : 'max:100', 'required_if_accepted:late_fee_auto'],
            'late_fee_type' => 'in:percent,amount',
            'late_fee_days' => 'integer|min:1|max:365',
            'late_fee_auto' => 'boolean',
            'email_subject' => 'nullable|string|max:255',
            'email_message' => 'nullable|string|max:5000',
        ], [
            'estimate_prefix.different' => 'Use a different prefix from invoices, so numbers never clash.',
            'late_fee.required_if_accepted' => 'Enter the fee to charge.',
            'late_fee.max' => $request->input('late_fee_type') === 'amount' ? 'That fee is too large.' : 'A fee can be at most 100%.',
            'custom_tax_rate.required_if' => 'Enter the rate for your custom tax.',
        ]);

        $data['default_currency'] = strtoupper($data['default_currency']);
        $data['reminder_days'] = collect($data['reminder_days'] ?? [])->map(fn ($d) => (int) $d)->unique()->sort()->values()->all();
        // Turning automatic fees on, or changing the day, never reaches back to invoices already that late
        $team->fill($data);
        if ($team->late_fee_auto && $team->isDirty(['late_fee_auto', 'late_fee_days'])) {
            $team->late_fee_since = BusinessDay::today();
        }
        $team->save();
        $this->toast('Business settings saved.');

        return back();
    }

    public function logo(Request $request)
    {
        $team = $request->user()->currentTeam;
        Gate::authorize('manage', $team);
        $request->validate(['logo' => 'required|image|mimes:png,jpg,jpeg,webp|max:2048|dimensions:max_width=3000,max_height=3000']);

        if ($team->logo_path) {
            Storage::disk('public')->delete($team->logo_path);
        }
        $team->update(['logo_path' => $request->file('logo')->store("logos/{$team->id}", 'public')]);
        $this->toast('Logo updated. It shows on invoices, PDFs and the client portal.');

        return back();
    }

    public function removeLogo(Request $request)
    {
        $team = $request->user()->currentTeam;
        Gate::authorize('manage', $team);

        if ($team->logo_path) {
            Storage::disk('public')->delete($team->logo_path);
            $team->update(['logo_path' => null]);
        }
        $this->toast('Logo removed.');

        return back();
    }

    /** Stripe keys for "Pay now" links; stored encrypted, never sent back to the browser. */
    public function stripe(Request $request)
    {
        $team = $request->user()->currentTeam;
        Gate::authorize('manage', $team);

        if ($request->boolean('disconnect')) {
            $team->update(['stripe_secret' => null, 'stripe_webhook_secret' => null]);
            $this->toast('Online payments turned off.');

            return back();
        }

        if (! $team->canUse(Feature::OnlinePayments)) {
            $this->upgradePrompt(Feature::OnlinePayments);

            return back();
        }

        $data = $request->validate([
            'stripe_secret' => ['required_without:stripe_webhook_secret', 'nullable', 'string', 'max:255', 'regex:/^(sk|rk)_(test|live)_[A-Za-z0-9]+$/'],
            'stripe_webhook_secret' => ['nullable', 'string', 'max:255', 'regex:/^whsec_[A-Za-z0-9]+$/'],
        ], [
            'stripe_secret.required_without' => 'Enter an API key or a webhook signing secret to save.',
            'stripe_secret.regex' => 'Enter a Stripe secret or restricted key starting with sk_test_, rk_test_, sk_live_ or rk_live_.',
            'stripe_webhook_secret.regex' => 'That doesn’t look like a webhook signing secret (it starts with whsec_).',
        ]);

        $team->update(array_filter($data, 'filled'));
        $this->toast(match (true) {
            blank($team->stripe_secret) => 'Webhook signing secret saved. Add the Stripe API key to finish setup.',
            blank($team->stripe_webhook_secret) => 'Stripe API key saved. Add the webhook signing secret to finish setup.',
            default => 'Both Stripe credentials are saved. Test a payment to verify the connection.',
        });

        return back();
    }

    /** Suggested tax from the business's province, for the settings page. */
    public static function suggestedTax(?string $province): string
    {
        return Taxes::defaultFor($province);
    }
}
