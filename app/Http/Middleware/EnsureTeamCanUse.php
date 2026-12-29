<?php

namespace App\Http\Middleware;

use App\Enums\Feature;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware `feature:<name>`: the open team's plan must include the feature, or (saving a client or product
 * on the free plan) have room for one more.
 * Pages and forms go back and open the upgrade dialog; JSON requests (autosave) get a 403.
 */
class EnsureTeamCanUse
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $feature = Feature::from($feature);
        $team = $request->user()?->currentTeam;

        if ($team?->hasRoomFor($feature)) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(403, $feature->upgradeMessage());
        }

        // The page opens the upgrade dialog (UpgradeDialog.vue) instead of showing an error
        Inertia::flash('upgrade', ['feature' => $feature->value, 'message' => $feature->upgradeMessage()]);

        // Back to the page they came from, unless that's this one: refreshing it once the trial ended would loop forever
        $from = (string) $request->headers->get('referer');

        return redirect()->to($from === '' || Str::before($from, '?') === $request->url() ? route('dashboard') : $from);
    }
}
