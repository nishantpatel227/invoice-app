<?php

namespace App\Http\Middleware;

use App\Enums\Feature;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware `feature:<name>`: the open team's plan must include the feature.
 * Pages and forms go back with a message; JSON requests (autosave) get a 403.
 */
class EnsureTeamCanUse
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $feature = Feature::from($feature);
        $team = $request->user()?->currentTeam;

        if ($team?->canUse($feature)) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(403, $feature->upgradeMessage());
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => $feature->upgradeMessage()]);

        return redirect()->back(fallback: route('dashboard'));
    }
}
