<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TeamInvitation extends Model
{
    protected $fillable = ['email', 'role'];

    public function team()
    {
        return $this->belongsTo(Team::class);
    }
}
