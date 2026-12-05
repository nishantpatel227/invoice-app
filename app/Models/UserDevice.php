<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A browser someone signed in on, tied to it by a long-lived device cookie.
 *
 * @property Carbon|null $last_active_at
 * @property Carbon|null $signed_out_at
 */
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

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
