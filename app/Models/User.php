<?php

namespace App\Models;

use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;

/**
 * @property-read Membership $pivot The membership row (with role) when loaded through a team/member relation
 * @property Carbon|null $email_verified_at
 */
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /** Day, night, or match the device. */
    public const THEMES = ['light', 'dark', 'system'];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /** The "confirm your email" message goes out through the queue (a failing mail service never fails signing up). */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new QueuedVerifyEmail);
    }

    /** The password reset message goes out through the queue too. */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new QueuedResetPassword($token));
    }

    /** Everyone starts with their own team, holding their invoices and clients. */
    protected static function booted(): void
    {
        static::created(function (User $user) {
            // Everyone starts on the free plan; the trial starts when they ask for it (Team::startTrial)
            $team = $user->ownedTeams()->create(['name' => $user->name, 'personal_team' => true]);
            $team->users()->attach($user, ['role' => 'owner']);
            $user->forceFill(['current_team_id' => $team->id])->saveQuietly();
        });

        // Teams they own go with them (and their invoices and clients)
        static::deleting(function (User $user) {
            $user->ownedTeams()->get()->each->purge();
        });
        static::deleted(fn (User $user) => AdminAction::forget($user));
    }

    /** Blocked in the admin area: signed out on the next click, on every device (TrackDevice). */
    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    /** Named in ADMIN_EMAILS. Opening /admin also needs a confirmed email and two-factor sign-in (EnsureAdmin). */
    public function isListedAdmin(): bool
    {
        return in_array(strtolower($this->email), config('admin.emails'), true);
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'blocked_at' => 'datetime',
            'preferences' => 'array',
        ];
    }

    /**
     * Invoices of the team the user has open.
     *
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'team_id', 'current_team_id');
    }

    /**
     * Clients of the team the user has open.
     *
     * @return HasMany<Client, $this>
     */
    public function clients(): HasMany
    {
        return $this->hasMany(Client::class, 'team_id', 'current_team_id');
    }

    /**
     * Expenses of the team the user has open.
     *
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'team_id', 'current_team_id');
    }

    /**
     * Estimates of the team the user has open.
     *
     * @return HasMany<Estimate, $this>
     */
    public function estimates(): HasMany
    {
        return $this->hasMany(Estimate::class, 'team_id', 'current_team_id');
    }

    /** @return BelongsTo<Team, $this> */
    public function currentTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'current_team_id');
    }

    /** @return HasMany<Team, $this> */
    public function ownedTeams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    /** @return BelongsToMany<Team, $this, Membership, 'pivot'> */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class)->using(Membership::class)->withPivot('role')->withTimestamps();
    }

    public function personalTeam(): ?Team
    {
        return $this->ownedTeams()->where('personal_team', true)->first();
    }

    public function belongsToTeam(?Team $team): bool
    {
        return $team !== null && $this->teams()->whereKey($team->id)->exists();
    }

    /** A member with a seat: past the plan's seat limit, they can't open the team (see Team::seatedUserIds). */
    public function canOpenTeam(?Team $team): bool
    {
        return $this->belongsToTeam($team) && $team->hasSeatFor($this);
    }

    public function switchTeam(?Team $team): bool
    {
        if (! $this->canOpenTeam($team)) {
            return false;
        }

        $this->forceFill(['current_team_id' => $team->id])->save();
        $this->setRelation('currentTeam', $team);
        $this->unsetRelation('teams');

        return true;
    }

    /** owner, accountant or viewer in the open team (null if not a member). */
    public function teamRole(?Team $team = null): ?string
    {
        $team ??= $this->currentTeam;

        $membership = $team ? $this->teams->firstWhere('id', $team->id) : null;

        // No seat (the team is over its plan's limit): no role, so no access
        return $membership && $membership->hasSeatFor($this) ? $membership->pivot->role : null;
    }

    /** Owners and accountants change invoices and clients; viewers only look. */
    public function canEditTeamData(): bool
    {
        return in_array($this->teamRole(), ['owner', 'accountant'], true);
    }

    public function ownsTeam(?Team $team): bool
    {
        return $team !== null && $team->user_id === $this->id;
    }

    /** @return HasMany<LoginEvent, $this> */
    public function loginEvents(): HasMany
    {
        return $this->hasMany(LoginEvent::class);
    }

    /** @return HasMany<UserDevice, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(UserDevice::class);
    }

    /** A remembered setting, e.g. preference('filters.invoices'). */
    public function preference(string $key, mixed $default = null): mixed
    {
        return data_get($this->preferences ?? [], $key, $default);
    }

    public function rememberPreference(string $key, mixed $value): void
    {
        $prefs = $this->preferences ?? [];
        if (data_get($prefs, $key) === $value) {
            return;
        }
        data_set($prefs, $key, $value);
        $this->forceFill(['preferences' => $prefs])->saveQuietly();
    }

    /** 'light', 'dark' or 'system' (match the device, the default). */
    public function themePreference(): string
    {
        $theme = $this->preference('theme');

        return in_array($theme, self::THEMES, true) ? $theme : 'system';
    }

    /** @return HasMany<SocialAccount, $this> */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }
}
