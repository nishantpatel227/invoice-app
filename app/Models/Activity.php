<?php

namespace App\Models;

use Spatie\Activitylog\Models\Activity as BaseActivity;

/**
 * An entry in a team's history. Tagged with the team so each team only sees its own.
 *
 * @property int|null $team_id
 */
class Activity extends BaseActivity
{
    protected static function booted(): void
    {
        static::creating(function (Activity $activity) {
            $activity->team_id ??= $activity->subject?->getAttribute('team_id')
                ?? ($activity->subject instanceof Team ? $activity->subject->id : null)
                ?? $activity->causer?->getAttribute('current_team_id');
        });
    }
}
