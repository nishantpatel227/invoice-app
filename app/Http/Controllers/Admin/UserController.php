<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAction;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\Team;
use App\Models\User;
use App\Services\StripeBilling;
use App\Support\BusinessDay;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** Who uses InvoLeaf, what they can do and what they pay (#201). UserActionController changes things. Never their invoices or clients: those are theirs. */
class UserController extends Controller
{
    private const SORTS = ['name', 'created_at', 'last_active_at'];

    /** Days left that count as "trial ending soon". */
    private const ENDING_DAYS = 7;

    public function index(Request $request)
    {
        $levels = ['all', 'pro', 'gift', 'trial', 'ending', 'free', 'blocked'];
        $filters = [
            'q' => Str::limit(trim($request->string('q')->value()), 100, ''),
            'level' => in_array($request->query('level'), $levels, true) ? $request->query('level') : 'all',
            'sort' => in_array($request->query('sort'), self::SORTS, true) ? $request->query('sort') : 'created_at',
            'dir' => $request->query('dir') === 'asc' ? 'asc' : 'desc',
        ];

        $users = $this->atLevel(User::query(), $filters['level'])
            ->when($filters['q'] !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->whereLike('name', "%{$filters['q']}%")
                ->orWhereLike('email', "%{$filters['q']}%")
                ->orWhereHas('ownedTeams', fn (Builder $t) => $t->whereLike('name', "%{$filters['q']}%"))))
            ->with('ownedTeams')
            ->withMax('devices as last_active_at', 'last_active_at')
            ->orderBy($filters['sort'], $filters['dir'])
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(function (User $u) {
                $team = $this->mainTeam($u);

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    // Until setup, the business is named after the person: no need to say it twice
                    'business' => $team && $team->name !== $u->name ? $team->name : null,
                    'level' => $team ? $this->level($team) : 'free',
                    'trialEnds' => $team?->onTrial() ? $this->day($team->trial_ends_at) : null,
                    'blocked' => $u->isBlocked(),
                    'joined' => $this->day($u->created_at),
                    'lastActive' => $this->day($u->getAttribute('last_active_at')),
                ];
            });

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'filters' => $filters,
            'counts' => collect($levels)->mapWithKeys(fn ($l) => [$l => $this->atLevel(User::query(), $l)->count()]),
            'newThisMonth' => User::where('created_at', '>=', now(BusinessDay::zone())->startOfMonth()->utc())->count(),
        ]);
    }

    public function show(Request $request, User $user, StripeBilling $billing)
    {
        $user->load('ownedTeams', 'teams.owner', 'socialAccounts')->loadMax('devices as last_active_at', 'last_active_at');
        $customers = $user->ownedTeams->filter(fn (Team $t) => filled($t->stripe_customer_id));

        return Inertia::render('Admin/Users/Show', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'verified' => $user->hasVerifiedEmail(),
                'admin' => $user->isListedAdmin(),
                'blocked' => $this->day($user->blocked_at),
                // What deleting the account would take with it
                'invoices' => Invoice::whereIn('team_id', $user->ownedTeams->modelKeys())->count(),
                'others' => Membership::whereIn('team_id', $user->ownedTeams->modelKeys())->where('user_id', '!=', $user->id)->distinct()->count('user_id'),
                'twoFactor' => $user->hasEnabledTwoFactorAuthentication(),
                'signsInWith' => $user->socialAccounts->pluck('provider')->unique()->map(fn ($p) => ucfirst($p))->values(),
                'joined' => $this->day($user->created_at),
                'lastActive' => $this->day($user->getAttribute('last_active_at')),
            ],
            // Each business once: what they can do there and, when it's theirs, its plan
            'businesses' => $user->teams->sortBy(fn (Team $t) => [$t->user_id !== $user->id, ! $t->personal_team, $t->name])->values()->map(fn (Team $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'role' => Team::ROLES[$t->pivot->role]['label'] ?? $t->pivot->role,
                'can' => Team::ROLES[$t->pivot->role]['description'] ?? '',
                'owner' => $t->user_id === $user->id ? null : $t->owner?->only('id', 'name'),
                'hasSeat' => $t->hasSeatFor($user),
                'level' => $this->level($t),
                'membership' => $t->user_id === $user->id ? $this->membership($t) : null,
            ]),
            'changes' => AdminAction::where('user_id', $user->id)->latest('id')->take(20)->get()->map->toRow($request->user()),
            'hasReceipts' => $customers->isNotEmpty(),
            'receipts' => Inertia::defer(function () use ($customers, $billing) {
                try {
                    return StripeBilling::enabled() ? $customers->flatMap(fn (Team $t) => array_map(fn ($r) => [
                        ...collect($r)->only('id', 'number', 'date', 'paidAt', 'total', 'currency', 'status')->all(),
                        'business' => $t->name,
                        'url' => $this->stripeUrl('invoices/'.$r['id']),
                    ], $billing->receipts($t)))->sortByDesc('date')->values() : [];
                } catch (\Throwable $e) {
                    report($e);

                    return null;
                }
            }),
        ]);
    }

    /** @return array<string, mixed> */
    private function membership(Team $t): array
    {
        $pro = $t->plan === 'paid';

        return [
            'interval' => $pro && ! $t->hasFreePro() ? $t->subscription_interval : null,
            'renews' => $pro && ! $t->hasFreePro() ? $this->day($t->subscription_renews_at) : null,
            'cancels' => $pro && $t->subscription_cancels,
            'active' => app(StripeBilling::class)->isActive($t),
            'freeUntil' => $t->hasFreePro() ? $this->day($t->free_pro_until) : null,
            'onTrial' => $t->onTrial(),
            // Someone who subscribed during the trial has no trial left to end
            'trialEnds' => $pro && $t->trial_ends_at?->isFuture() ? null : $this->day($t->trial_ends_at),
            'people' => $t->users()->count(),
            'seats' => $t->seatLimit(),
            'paymentFailed' => $this->day($t->payment_failed_at),
            'stripeUrl' => $t->stripe_customer_id ? $this->stripeUrl('customers/'.$t->stripe_customer_id) : null,
        ];
    }

    /**
     * People whose best plan, across the businesses they own, is this one.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private function atLevel(Builder $query, string $level): Builder
    {
        $pro = fn (Builder $t) => $t->where('plan', 'paid');
        $paying = fn (Builder $t) => $pro($t)->whereIn('subscription_status', StripeBilling::PAID_STATUSES);
        $trial = fn (Builder $t) => $t->where('trial_ends_at', '>', now());

        return match ($level) {
            'pro' => $query->whereHas('ownedTeams', $paying),
            'gift' => $query->whereHas('ownedTeams', $pro)->whereDoesntHave('ownedTeams', $paying),
            'blocked' => $query->whereNotNull('blocked_at'),
            'trial' => $query->whereDoesntHave('ownedTeams', $pro)->whereHas('ownedTeams', $trial),
            'ending' => $query->whereDoesntHave('ownedTeams', $pro)
                ->whereHas('ownedTeams', fn (Builder $t) => $trial($t)->where('trial_ends_at', '<=', now()->addDays(self::ENDING_DAYS))),
            'free' => $query->whereDoesntHave('ownedTeams', $pro)->whereDoesntHave('ownedTeams', $trial),
            default => $query,
        };
    }

    /** The business that decides someone's level: on Pro first, then on trial, then the one made at sign-up. */
    private function mainTeam(User $user): ?Team
    {
        return $user->ownedTeams->sortByDesc(fn (Team $t) => [$t->plan === 'paid', ! $t->hasFreePro(), $t->onTrial(), $t->personal_team])->first();
    }

    private function level(Team $team): string
    {
        return $team->plan === 'paid' ? ($team->hasFreePro() ? 'gift' : 'pro') : ($team->onTrial() ? 'trial' : 'free');
    }

    /** The calendar day where the admin is. */
    private function day(Carbon|string|null $at): ?string
    {
        return $at ? Carbon::parse($at)->setTimezone(BusinessDay::zone())->toDateString() : null;
    }

    private function stripeUrl(string $path): string
    {
        $test = str_contains((string) config('services.stripe.secret'), '_test_') ? 'test/' : '';

        return "https://dashboard.stripe.com/{$test}{$path}";
    }
}
