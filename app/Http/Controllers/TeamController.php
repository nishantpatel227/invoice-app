<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Notifications\TeamInvitationNotification;
use App\Support\EmailQuota;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** The open team: its name, people and invitations. Owners manage; everyone else sees who's on it. */
class TeamController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        $team = $user->currentTeam;
        Gate::authorize('view', $team);

        return Inertia::render('Team/Show', [
            'team' => $team->only('id', 'name', 'personal_team'),
            'members' => $team->users()->orderByRaw("team_user.role = 'owner' desc")->orderBy('name')->get()
                ->map(fn (User $m) => [
                    'id' => $m->id,
                    'name' => $m->name,
                    'email' => $m->email,
                    'role' => $m->pivot->role,
                    'is_you' => $m->id === $user->id,
                    // Over the plan's seat limit: still listed, but can't open the team
                    'has_seat' => $team->hasSeatFor($m),
                ]),
            'invitations' => $user->can('manage', $team)
                ? $team->invitations()->latest()->get(['id', 'email', 'role', 'created_at'])
                : [],
            'roles' => collect(Team::ROLES)->map(fn ($r, $key) => ['key' => $key, ...$r])->values(),
            'assignableRoles' => Team::ASSIGNABLE_ROLES,
            'canManage' => $user->can('manage', $team),
            'canDelete' => $user->can('delete', $team),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:255']);

        $team = $request->user()->ownedTeams()->create(['name' => $data['name'], 'personal_team' => false]);
        $team->users()->attach($request->user(), ['role' => 'owner']);
        $request->user()->switchTeam($team);

        $this->toast("{$team->name} created. Invite your accountant or a teammate.");

        return redirect()->route('team.show');
    }

    public function update(Request $request)
    {
        $team = $request->user()->currentTeam;
        Gate::authorize('manage', $team);

        $old = $team->name;
        $team->update($request->validate(['name' => 'required|string|max:255']));
        if ($old !== $team->name) {
            $this->log($team, "renamed the team from {$old} to {$team->name}");
        }
        $this->toast('Team name saved.');

        return back();
    }

    public function destroy(Request $request)
    {
        $team = $request->user()->currentTeam;
        Gate::authorize('delete', $team);
        $request->validate(['name' => ['required', Rule::in([$team->name])]], ['name.in' => 'Type the team name exactly to confirm.']);

        $name = $team->name;
        $team->purge();
        $this->toast("{$name} deleted.");

        return redirect()->route('dashboard');
    }

    /** Open another team the user belongs to. */
    public function switch(Request $request)
    {
        $team = Team::find($request->validate(['team_id' => 'required|integer'])['team_id']);
        abort_unless($request->user()->switchTeam($team), 403);

        $this->toast("Switched to {$team->name}.");

        return redirect()->route('dashboard');
    }

    public function invite(Request $request)
    {
        $team = $request->user()->currentTeam;
        Gate::authorize('manage', $team);

        $data = $request->validate([
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('team_invitations')->where('team_id', $team->id),
                function ($attribute, $value, $fail) use ($team) {
                    if ($team->users()->where('email', $value)->exists()) {
                        $fail('They’re already on this team.');
                    }
                },
            ],
            'role' => ['required', Rule::in(Team::ASSIGNABLE_ROLES)],
        ], ['email.unique' => 'They’ve already been invited.']);

        if (! $team->hasRoomForAnother()) {
            // Free plan: teammates are a paid feature, so offer the upgrade
            if (! $team->canUse(Feature::Teams)) {
                $this->upgradePrompt(Feature::Teams);

                return back();
            }
            throw ValidationException::withMessages(['email' => $this->seatMessage($team)]);
        }

        EmailQuota::takeOrFail($team, 1, 'email');
        $invitation = $team->invitations()->create([...$data, 'email' => strtolower($data['email'])]);
        $this->sendInvitation($invitation);
        $this->log($team, "invited {$invitation->email} as {$this->roleName($invitation->role)}");
        $this->toast("Invitation sent to {$invitation->email}.");

        return back();
    }

    public function resendInvitation(Request $request, TeamInvitation $invitation)
    {
        Gate::authorize('manage', $invitation->team);

        if (! EmailQuota::take($invitation->team)) {
            $this->toast(EmailQuota::message($invitation->team), 'error');

            return back();
        }
        $this->sendInvitation($invitation);
        $this->toast("Invitation sent again to {$invitation->email}.");

        return back();
    }

    public function cancelInvitation(Request $request, TeamInvitation $invitation)
    {
        Gate::authorize('manage', $invitation->team);

        $invitation->delete();
        $this->log($invitation->team, "cancelled the invitation for {$invitation->email}");
        $this->toast('Invitation cancelled.');

        return back();
    }

    /** From the emailed link: join the team if the invitation is for this account's email. */
    public function acceptInvitation(Request $request, TeamInvitation $invitation)
    {
        $user = $request->user();

        if (strcasecmp($user->email, $invitation->email) !== 0) {
            $this->toast("This invitation is for {$invitation->email}. Sign in with that email to accept it.", 'error');

            return redirect()->route('dashboard');
        }

        $team = $invitation->team;
        // The plan may have changed since the invitation went out (trial ended, people added)
        if (! $user->belongsToTeam($team) && $team->users()->count() >= $team->seatLimit()) {
            $this->toast("{$team->name} has no room for another person on its plan. Ask {$team->owner->name} to upgrade or make room.", 'error');

            return redirect()->route('dashboard');
        }
        if (! $user->belongsToTeam($team)) {
            $team->users()->attach($user, ['role' => $invitation->role]);
            $this->log($team, "joined as {$this->roleName($invitation->role)}");
        }
        $invitation->delete();
        $user->switchTeam($team);

        $this->toast("Welcome to {$team->name}. You’re a".($invitation->role === 'accountant' ? 'n accountant' : ' viewer').'.');

        return redirect()->route('dashboard');
    }

    public function updateMember(Request $request, User $member)
    {
        $team = $request->user()->currentTeam;
        Gate::authorize('manage', $team);
        abort_if($member->id === $team->user_id || ! $member->belongsToTeam($team), 404);

        $data = $request->validate(['role' => ['required', Rule::in(Team::ASSIGNABLE_ROLES)]]);
        $team->users()->updateExistingPivot($member->id, ['role' => $data['role']]);
        $this->log($team, "made {$member->name} {$this->roleName($data['role'])}");
        $this->toast("{$member->name} is now ".($data['role'] === 'accountant' ? 'an accountant' : 'a viewer').'.');

        return back();
    }

    /** Owners remove people; anyone but the owner can leave. */
    public function removeMember(Request $request, User $member)
    {
        $user = $request->user();
        $team = $user->currentTeam;
        $leaving = $member->id === $user->id;

        abort_unless($leaving || $user->can('manage', $team), 403);
        abort_if($member->id === $team->user_id || ! $member->belongsToTeam($team), $leaving ? 403 : 404);

        $team->removeUser($member);
        $this->log($team, $leaving ? 'left the team' : "removed {$member->name} from the team");

        if ($leaving) {
            $this->toast("You left {$team->name}.");

            return redirect()->route('dashboard');
        }

        $this->toast("{$member->name} removed from {$team->name}.");

        return back();
    }

    private function log(Team $team, string $description): void
    {
        activity('team')->performedOn($team)->causedBy(auth()->user())->tap(fn ($a) => $a->team_id = $team->id)->log($description);
    }

    private function seatMessage(Team $team): string
    {
        return "Your plan includes up to {$team->seatLimit()} people, counting you and pending invitations. Remove someone or cancel an invitation to make room.";
    }

    private function roleName(string $role): string
    {
        return $role === 'accountant' ? 'an accountant' : 'a viewer';
    }

    private function sendInvitation(TeamInvitation $invitation): void
    {
        $url = URL::signedRoute('team-invitations.accept', $invitation, now()->addDays(7));

        Notification::route('mail', $invitation->email)->notify(new TeamInvitationNotification($invitation, $url));
    }
}
