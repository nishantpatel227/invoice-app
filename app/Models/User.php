<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;

class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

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

    /** Everyone starts with their own team, holding their invoices and clients. */
    protected static function booted(): void
    {
        static::created(function (User $user) {
            $team = $user->ownedTeams()->create(['name' => $user->name, 'personal_team' => true]);
            $team->users()->attach($user, ['role' => 'owner']);
            $user->forceFill(['current_team_id' => $team->id])->saveQuietly();
        });

        // Teams they own go with them (and their invoices and clients)
        static::deleting(function (User $user) {
            $user->ownedTeams()->get()->each->purge();
        });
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
            'preferences' => 'array',
        ];
    }

    /** Invoices of the team the user has open. */
    public function invoices()
    {
        return $this->hasMany(Invoice::class, 'team_id', 'current_team_id');
    }

    /** Clients of the team the user has open. */
    public function clients()
    {
        return $this->hasMany(Client::class, 'team_id', 'current_team_id');
    }

    /** Estimates of the team the user has open. */
    public function estimates()
    {
        return $this->hasMany(Estimate::class, 'team_id', 'current_team_id');
    }

    public function currentTeam()
    {
        return $this->belongsTo(Team::class, 'current_team_id');
    }

    public function ownedTeams()
    {
        return $this->hasMany(Team::class);
    }

    public function teams()
    {
        return $this->belongsToMany(Team::class)->withPivot('role')->withTimestamps();
    }

    public function personalTeam(): ?Team
    {
        return $this->ownedTeams()->where('personal_team', true)->first();
    }

    public function belongsToTeam(?Team $team): bool
    {
        return $team !== null && $this->teams()->whereKey($team->id)->exists();
    }

    public function switchTeam(?Team $team): bool
    {
        if (! $this->belongsToTeam($team)) {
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

        return $team ? $this->teams->firstWhere('id', $team->id)?->pivot->role : null;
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

    public function loginEvents()
    {
        return $this->hasMany(LoginEvent::class);
    }

    public function devices()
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

    public function socialAccounts()
    {
        return $this->hasMany(SocialAccount::class);
    }
}
