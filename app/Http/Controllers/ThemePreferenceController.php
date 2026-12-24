<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Day, night or "match device", saved on the account so it follows the person to every device. */
class ThemePreferenceController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $data = $request->validate(['theme' => ['required', 'string', Rule::in(User::THEMES)]]);

        $request->user()->rememberPreference('theme', $data['theme']);

        return response()->noContent();
    }
}
