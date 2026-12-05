<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A person's place in a team: the team_user row.
 *
 * @property string $role owner, accountant or viewer
 */
class Membership extends Pivot
{
    protected $table = 'team_user';
}
