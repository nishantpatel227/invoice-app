<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Services\StripeBilling;
use App\Support\PageMeta;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The public pricing page: free vs paid, monthly or yearly, the 30-day trial. */
class PricingController extends Controller
{
    public function __invoke(Request $request)
    {
        return Inertia::render('Pricing', [
            'prices' => config('plans.prices'),
            'currency' => config('plans.currency'),
            'trialDays' => (int) config('plans.trial_days'),
            'seats' => (int) config('plans.plans.paid.seats'),
            'paidFeatures' => collect(Feature::cases())->map(fn (Feature $f) => ['key' => $f->value, 'label' => $f->label(), 'description' => $f->description()])->values(),
            'checkoutEnabled' => StripeBilling::enabled(),
            'contactEmail' => (string) config('app.contact_email'),
            'canManage' => (bool) $request->user()?->ownsTeam($request->user()->currentTeam),
        ])->withViewData(['meta' => PageMeta::page(
            'Invoicing software pricing',
            'Free invoicing forever, or every feature for $'.number_format((float) config('plans.prices.monthly'), 2).' a month. Try Pro free for '.config('plans.trial_days').' days, no card needed.',
            '/pricing',
        )]);
    }
}
