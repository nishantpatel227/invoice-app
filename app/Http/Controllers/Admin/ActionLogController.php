<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAction;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Every change made in the admin area, also for accounts that are gone (#201). */
class ActionLogController extends Controller
{
    public function __invoke(Request $request)
    {
        $page = AdminAction::latest('id')->paginate(30);
        $exists = User::whereKey($page->pluck('user_id'))->pluck('id')->flip();

        return Inertia::render('Admin/Changes', [
            'changes' => $page->through(fn (AdminAction $a) => [...$a->toRow($request->user()), 'exists' => $exists->has($a->user_id)]),
        ]);
    }
}
