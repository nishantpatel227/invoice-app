<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAction;
use App\Models\Team;
use App\Models\User;
use App\Notifications\AccountCreated;
use App\Notifications\ChangedBySupport;
use App\Services\StripeBilling;
use App\Support\BusinessDay;
use App\Support\Devices;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Managing users and solving support problems (#201). Every action asks for the admin's password again (the route's
 * password.confirm) and is recorded in admin_actions: who, what, when and why.
 */
class UserActionController extends Controller
{
    public function __construct(private StripeBilling $billing) {}

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
        ]);

        // Nobody knows this password: they choose their own from the email
        $user = User::create([...$data, 'password' => Str::password(40)]);
        $user->notify(new AccountCreated(Password::broker()->createToken($user)));
        AdminAction::record($request->user(), $user, 'Created the account');
        $this->toast("Account created. {$user->email} gets an email to choose a password.");

        return redirect()->route('admin.users.show', $user);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->notAnAdmin($user);
        $reason = $this->reason($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user)],
        ]);
        $old = $user->only('name', 'email');
        $user->fill($data);
        if (! $user->isDirty()) {
            $this->toast('Nothing changed.', 'info');

            return back();
        }

        $detail = collect($user->getDirty())->map(fn ($new, $key) => "{$old[$key]} → {$new}")->implode(', ');
        $newEmail = $user->isDirty('email');
        if ($newEmail) {
            // The old address hears about it, in case someone talked support into it
            Notification::route('mail', $old['email'])->notify(new ChangedBySupport('Support changed the email address you sign in with.'));
            $user->email_verified_at = null;
        }
        $user->save();
        if ($newEmail) {
            $user->sendEmailVerificationNotification();
        }

        AdminAction::record($request->user(), $user, $newEmail ? 'Changed the email address' : 'Changed the name', $reason, $detail);
        $this->toast($newEmail ? 'Saved. The new address gets an email to confirm it.' : 'Saved.');

        return back();
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->notAnAdmin($user);
        $reason = $this->reason($request);
        $request->validate(['typed' => ['required', Rule::in([$user->email])]], ['typed.*' => 'Type the email address exactly to delete this account.']);

        // Stop every subscription first: if Stripe doesn't answer, nothing is deleted, so nobody pays for a deleted account
        foreach ($user->ownedTeams as $team) {
            if ($this->billing->isActive($team)) {
                $this->stripe(function () use ($team) {
                    try {
                        $this->billing->cancelNow($team);
                    } catch (RequestException $e) {
                        throw_unless($e->response->notFound(), $e); // already gone at Stripe
                    }
                    $team->forceFill(['subscription_status' => 'canceled', 'plan' => 'free'])->save();
                }, 'The account wasn’t deleted.');
            }
        }

        AdminAction::record($request->user(), $user, 'Deleted the account', $reason);
        Devices::signOutEverywhere($user);
        $user->delete();
        $this->toast('Account deleted.');

        return redirect()->route('admin.users.index');
    }

    public function sendPasswordReset(Request $request, User $user): RedirectResponse
    {
        $this->notBlocked($user);
        if (Password::sendResetLink(['email' => $user->email]) !== Password::RESET_LINK_SENT) {
            $this->toast('One was sent less than a minute ago. Try again in a minute.', 'error');

            return back();
        }
        AdminAction::record($request->user(), $user, 'Sent a password reset email');
        $this->toast('Password reset email sent.');

        return back();
    }

    public function sendVerification(Request $request, User $user): RedirectResponse
    {
        abort_if($user->hasVerifiedEmail(), 404);
        $this->notBlocked($user);
        $user->sendEmailVerificationNotification();
        AdminAction::record($request->user(), $user, 'Sent the confirmation email again');
        $this->toast('Confirmation email sent.');

        return back();
    }

    public function signOut(Request $request, User $user): RedirectResponse
    {
        $this->notAnAdmin($user);
        $reason = $this->reason($request);
        Devices::signOutEverywhere($user);
        AdminAction::record($request->user(), $user, 'Signed them out everywhere', $reason);
        $this->toast('Signed out of every device.');

        return back();
    }

    public function resetTwoFactor(Request $request, User $user): RedirectResponse
    {
        $this->notAnAdmin($user);
        abort_unless($user->hasEnabledTwoFactorAuthentication(), 404);
        $reason = $this->reason($request);
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        Devices::signOutEverywhere($user);
        $user->notify(new ChangedBySupport('Support turned off two-factor sign-in. You can sign in with your password and turn it on again in your profile.'));
        AdminAction::record($request->user(), $user, 'Turned off two-factor sign-in', $reason);
        $this->toast('Two-factor sign-in is off. They can set it up again in their profile.');

        return back();
    }

    public function block(Request $request, User $user): RedirectResponse
    {
        $this->notAnAdmin($user);
        $this->notBlocked($user);
        $reason = $this->reason($request);
        $user->forceFill(['blocked_at' => now()])->save();
        Devices::signOutEverywhere($user);
        AdminAction::record($request->user(), $user, 'Blocked the account', $reason);
        $this->toast('Blocked. They’re signed out and can’t sign in.');

        return back();
    }

    public function unblock(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isBlocked(), 404);
        $reason = $this->reason($request);
        $user->forceFill(['blocked_at' => null])->save();
        AdminAction::record($request->user(), $user, 'Unblocked the account', $reason);
        $this->toast('Unblocked. They can sign in again.');

        return back();
    }

    public function role(Request $request, User $user, Team $team): RedirectResponse
    {
        abort_if($team->user_id === $user->id || ! $user->belongsToTeam($team), 404);
        $reason = $this->reason($request);
        $role = $request->validate(['role' => ['required', Rule::in(Team::ASSIGNABLE_ROLES)]])['role'];
        $team->users()->updateExistingPivot($user->id, ['role' => $role]);
        $label = Team::ROLES[$role]['label'];
        AdminAction::record($request->user(), $user, "Changed their role to {$label}", $reason, $this->business($team, $user));
        $this->toast("Their role is now {$label}.");

        return back();
    }

    /** Pro without paying, for good or up to and including a day. */
    public function givePro(Request $request, User $user, Team $team): RedirectResponse
    {
        $this->ownedBy($team, $user);
        $this->refuseIf($this->billing->isActive($team), 'They already pay for Pro. Cancel that first.');
        $reason = $this->reason($request);
        $until = $this->lastDay($request, required: false);
        $team->forceFill(['plan' => 'paid', 'free_pro_until' => $until])->save();
        AdminAction::record($request->user(), $user, 'Gave Pro for free'.($until ? ' until '.$this->label($until) : ', with no end date'), $reason, $this->business($team, $user));
        $this->toast('They have Pro for free'.($until ? ' until '.$this->label($until) : '').'.');

        return back();
    }

    public function takeProBack(Request $request, User $user, Team $team): RedirectResponse
    {
        $this->ownedBy($team, $user);
        abort_unless($team->hasFreePro(), 404);
        $reason = $this->reason($request);
        $team->forceFill(['plan' => 'free', 'free_pro_until' => null])->save();
        AdminAction::record($request->user(), $user, 'Took back free Pro', $reason, $this->business($team, $user));
        $this->toast('Free Pro has ended.');

        return back();
    }

    /** Start or extend the trial, up to and including a day. */
    public function trial(Request $request, User $user, Team $team): RedirectResponse
    {
        $this->ownedBy($team, $user);
        $this->refuseIf($team->plan === 'paid', 'They have Pro already, so a trial would change nothing.');
        $reason = $this->reason($request);
        $until = $this->lastDay($request, required: true);
        // The reminder emails go out again for the new end date
        $team->forceFill(['trial_ends_at' => $until, 'trial_reminder_sent_at' => null, 'trial_ended_sent_at' => null])->save();
        AdminAction::record($request->user(), $user, 'Set the trial to end '.$this->label($until), $reason, $this->business($team, $user));
        $this->toast('Their trial now ends '.$this->label($until).'.');

        return back();
    }

    public function cancelPlan(Request $request, User $user, Team $team): RedirectResponse
    {
        $this->ownedBy($team, $user);
        abort_unless($this->billing->isActive($team) && ! $team->subscription_cancels, 404);
        $reason = $this->reason($request);
        $this->stripe(fn () => $this->billing->cancelAtPeriodEnd($team, true));
        AdminAction::record($request->user(), $user, 'Cancelled Pro at the end of the paid period', $reason, $this->business($team, $user));
        $this->toast('Cancelled. They keep Pro until '.$this->label($team->subscription_renews_at).'.');

        return back();
    }

    public function resumePlan(Request $request, User $user, Team $team): RedirectResponse
    {
        $this->ownedBy($team, $user);
        abort_unless($this->billing->isActive($team) && $team->subscription_cancels, 404);
        $reason = $this->reason($request);
        $this->stripe(fn () => $this->billing->cancelAtPeriodEnd($team, false));
        AdminAction::record($request->user(), $user, 'Resumed Pro', $reason, $this->business($team, $user));
        $this->toast('Pro will carry on renewing.');

        return back();
    }

    private function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Say why, for your records.'])['reason'];
    }

    /** The end of the chosen day, where the admin is. */
    private function lastDay(Request $request, bool $required): ?Carbon
    {
        $today = BusinessDay::today();
        $day = $request->validate([
            'until' => [$required ? 'required' : 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->addYears(5)->toDateString()],
        ], ['until.required' => 'Choose a day.', 'until.*' => 'Choose a day from today up to 5 years ahead.'])['until'] ?? null;

        return $day ? Carbon::parse($day, BusinessDay::zone())->endOfDay()->startOfSecond()->utc() : null;
    }

    private function label(?Carbon $at): string
    {
        return $at ? $at->copy()->setTimezone(BusinessDay::zone())->format('M j, Y') : 'the end of the period';
    }

    /** Named after the person until setup: then there's nothing to add. */
    private function business(Team $team, User $user): ?string
    {
        return $team->name === $user->name ? null : $team->name;
    }

    private function ownedBy(Team $team, User $user): void
    {
        abort_unless($team->user_id === $user->id, 404);
    }

    /** The admin's own account is managed in Profile, so nobody locks themselves out from here. */
    private function notAnAdmin(User $user): void
    {
        $this->refuseIf($user->isListedAdmin(), 'This is an admin account. Change it in your profile.');
    }

    private function notBlocked(User $user): void
    {
        $this->refuseIf($user->isBlocked(), 'This account is blocked.');
    }

    private function refuseIf(bool $refuse, string $why): void
    {
        if ($refuse) {
            $this->toast($why, 'error');
            throw new HttpResponseException(back());
        }
    }

    /** Change something at Stripe, or stop with nothing changed. */
    private function stripe(callable $change, string $otherwise = 'Nothing changed.'): void
    {
        try {
            $change();
        } catch (\Throwable $e) {
            report($e);
            $this->toast("Stripe didn’t answer. {$otherwise} Try again in a minute.", 'error');
            throw new HttpResponseException(back());
        }
    }
}
