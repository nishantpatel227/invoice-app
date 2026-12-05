<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Team extends Model
{
    use HasFactory;

    /** What each role may do. Owner is the person who created the team. */
    public const ROLES = [
        'owner' => ['label' => 'Owner', 'description' => 'Everything, including people and team settings.'],
        'accountant' => ['label' => 'Accountant', 'description' => 'Create, edit, send and delete invoices and clients.'],
        'viewer' => ['label' => 'Viewer', 'description' => 'See invoices, clients and reports. Can’t change anything.'],
    ];

    /** Roles an owner can give to someone else. */
    public const ASSIGNABLE_ROLES = ['accountant', 'viewer'];

    protected $fillable = ['name', 'personal_team'];

    protected function casts(): array
    {
        return ['personal_team' => 'boolean'];
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function users()
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    public function invitations()
    {
        return $this->hasMany(TeamInvitation::class);
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function clients()
    {
        return $this->hasMany(Client::class);
    }

    /** Remove someone; if this was the team they had open, they land back on their own. */
    public function removeUser(User $user): void
    {
        $this->users()->detach($user);

        if ($user->current_team_id === $this->id) {
            $user->switchTeam($user->personalTeam());
        }
    }

    /** Delete the team with its invoices and clients; members fall back to their own team. */
    public function purge(): void
    {
        DB::transaction(function () {
            $members = $this->users()->get();
            $this->users()->detach();

            foreach ($members as $member) {
                if ($member->current_team_id === $this->id) {
                    $member->forceFill(['current_team_id' => $member->personalTeam()?->id])->save();
                }
            }

            $this->delete();
        });
    }
}
