<?php

namespace App\Http\Middleware;

use App\Enums\Feature;
use App\Support\BusinessDay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        // Safety net: never leave someone on a team they're no longer part of
        if ($user && $user->teamRole() === null) {
            $user->switchTeam($user->personalTeam() ?? $user->teams()->first());
        }

        BusinessDay::use($user?->currentTeam);

        return [
            ...parent::share($request),
            // So the browser's "today" is the business's too; none on public pages
            'timezone' => fn () => $user || Context::getHidden('timezone') ? BusinessDay::zone() : null,
            'auth' => [
                'user' => $user?->only('id', 'name', 'email', 'email_verified_at'),
                // Day / Night / Match device, saved on the account (ThemePreferenceController)
                'theme' => $user ? $user->themePreference() : null,
                'team' => $user?->currentTeam ? [
                    ...$user->currentTeam->only('id', 'name', 'personal_team'),
                    'role' => $user->teamRole(),
                ] : null,
                // Teams they can open (one over its seat limit is left out until there's room)
                'teams' => $user ? $user->teams->filter(fn ($t) => $t->hasSeatFor($user))->sortBy('name')->map(fn ($t) => [
                    'id' => $t->id, 'name' => $t->name, 'role' => $t->pivot->role,
                ])->values() : [],
                // What the interface shows: viewers get no create, edit or delete controls
                'can' => [
                    'edit' => (bool) $user?->canEditTeamData(),
                    'manageTeam' => (bool) $user?->ownsTeam($user->currentTeam),
                ],
                // The open team's plan: which paid features are on, the trial and seats (config/plans.php)
                'plan' => $user?->currentTeam?->planSummary(),
            ],
            // For the upgrade dialog: what the paid plan adds and what it costs (config/plans.php)
            'paidPlan' => fn () => $user ? [
                'prices' => config('plans.prices'),
                'currency' => config('plans.currency'),
                'seats' => (int) config('plans.plans.paid.seats'),
                'features' => collect(Feature::cases())->mapWithKeys(fn (Feature $f) => [$f->value => ['label' => $f->label(), 'description' => $f->description()]]),
            ] : null,
            'appVersion' => config('app.version'),
            // Minutes of inactivity before sign-out; none for "keep me signed in"
            'idleMinutes' => $user && ! $request->session()->get('auth.remembered') ? (int) config('session.lifetime') : null,
            // Badge on the Invoices nav item and tab
            'overdueCount' => fn () => $request->user()?->invoices()->overdue()->count() ?? 0,
        ];
    }
}
