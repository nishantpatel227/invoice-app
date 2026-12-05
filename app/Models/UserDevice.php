<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** A browser someone signed in on, tied to it by a long-lived device cookie. */
class UserDevice extends Model
{
    use MassPrunable;

    /** Devices unused for 90 days are forgotten (signing in again adds them back). */
    public function prunable(): Builder
    {
        return static::where('last_active_at', '<=', now()->subDays(90));
    }

    protected $fillable = ['device_id', 'user_agent', 'ip_address', 'last_active_at', 'signed_out_at'];

    protected function casts(): array
    {
        return ['last_active_at' => 'datetime', 'signed_out_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
