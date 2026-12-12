<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;

abstract class Controller
{
    /**
     * A toast on the next page. $action adds a button, e.g. Undo:
     * ['label' => 'Undo', 'url' => route(...), 'method' => 'post', 'data' => [...]].
     */
    protected function toast(string $message, string $type = 'success', ?array $action = null): void
    {
        Inertia::flash('toast', array_filter(['type' => $type, 'message' => $message, 'action' => $action]));
    }

    /** Open the upgrade dialog on the next page: what the paid plan adds, and how to get it. */
    protected function upgradePrompt(Feature $feature): void
    {
        Inertia::flash('upgrade', ['feature' => $feature->value, 'message' => $feature->upgradeMessage()]);
    }

    /**
     * List filters that stick: a request that sets any of $keys saves them for next time;
     * a bare visit (from the nav, say) gets the saved ones back. Saved per team.
     */
    protected function rememberFilters(Request $request, string $list, array $keys): array
    {
        $user = $request->user();
        $key = "filters.{$user->current_team_id}.{$list}";
        $given = array_filter(Arr::only($request->query(), $keys), fn ($v) => is_string($v) && $v !== '');

        if ($given !== []) {
            $user->rememberPreference($key, $given);

            return $given;
        }

        return (array) $user->preference($key, []);
    }

    /** The Undo button for something just moved to the trash. */
    protected function undoTrash(string $type, array $ids): array
    {
        return ['label' => 'Undo', 'url' => route('trash.restore'), 'method' => 'post', 'data' => ['type' => $type, 'ids' => array_values($ids)]];
    }
}
