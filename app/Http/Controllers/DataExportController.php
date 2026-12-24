<?php

namespace App\Http\Controllers;

use App\Models\Team;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * "Download my data" on Profile: one JSON file with the account and everything in the teams this person owns.
 * Teams they were invited to belong to someone else, so only their name and role are listed.
 * Secrets (passwords, 2FA, Stripe keys, private links) are never included.
 */
class DataExportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        $data = [
            'exported_at' => now()->toIso8601String(),
            'account' => [
                ...$user->only('name', 'email'),
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'created_at' => $user->created_at?->toIso8601String(),
                'two_factor_enabled' => $user->hasEnabledTwoFactorAuthentication(),
                'passkeys' => $user->passkeys()->get(['name', 'created_at', 'last_used_at']),
                'social_sign_ins' => $user->socialAccounts()->get(['provider', 'email', 'created_at']),
            ],
            'sign_ins' => $user->loginEvents()->latest('id')->get(['event', 'method', 'ip_address', 'user_agent', 'created_at']),
            'devices' => $user->devices()->latest('last_active_at')->get(['user_agent', 'ip_address', 'last_active_at', 'signed_out_at']),
            'teams_you_own' => $user->ownedTeams()->get()->map(fn (Team $team) => $this->team($team)),
            'teams_you_belong_to' => $user->teams()->where('teams.user_id', '!=', $user->id)->get()
                ->map(fn (Team $t) => ['name' => $t->name, 'role' => $t->pivot->role]),
        ];

        return response(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="involeaf-data-'.now()->format('Y-m-d').'.json"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** @return array<string, mixed> */
    private function team(Team $team): array
    {
        return [
            ...collect($team->toArray())->except('id', 'user_id', 'logo_path')->all(),
            'members' => $team->users()->get()->map(fn ($u) => ['name' => $u->name, 'email' => $u->email, 'role' => $u->pivot->role]),
            'clients' => $team->clients()->get(),
            'products' => $team->products()->get(),
            'expenses' => $team->expenses()->get(),
            'invoices' => $team->invoices()->with('items', 'payments', 'attachments')->get(),
            'estimates' => $team->estimates()->with('items')->get(),
            'payments' => $team->payments()->get(),
            'recurring_invoices' => $team->recurringProfiles()->get(),
        ];
    }
}
