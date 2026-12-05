<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A Google or Microsoft account linked to a user, for "Sign in with…". */
class SocialAccount extends Model
{
    protected $fillable = ['provider', 'provider_id', 'email'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
