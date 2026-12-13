<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Support\ActivityPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Everything that happened in the open team, newest first. */
class ActivityController extends Controller
{
    private const TYPES = ['all', 'invoice', 'client', 'expense', 'team'];

    public function index(Request $request)
    {
        $user = $request->user();
        $type = in_array($request->query('type'), self::TYPES, true) ? $request->query('type') : 'all';

        $page = Activity::where('team_id', $user->current_team_id)
            ->when($type !== 'all', fn ($q) => $q->where('log_name', $type))
            ->with(['causer', 'subject'])
            ->latest('id')
            ->simplePaginate(40)
            ->withQueryString();

        return Inertia::render('Activity/Index', [
            'type' => $type,
            'entries' => ActivityPresenter::many($page->getCollection(), $user->id),
            'next' => $page->nextPageUrl(),
            'prev' => $page->previousPageUrl(),
        ]);
    }
}
