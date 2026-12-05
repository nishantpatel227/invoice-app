<?php

namespace App\Models;

use App\Support\UserAgent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoginEvent extends Model
{
    use MassPrunable;

    /** Sign-in history is kept for 180 days. */
    public function prunable(): Builder
    {
        return static::where('created_at', '<=', now()->subDays(180));
    }

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'email', 'event', 'method', 'ip_address', 'user_agent', 'device_id'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function toTimelineArray(): array
    {
        return [
            'id' => $this->id,
            'event' => $this->event,
            'method' => $this->method,
            'device' => UserAgent::describe($this->user_agent),
            'ip' => $this->ip_address,
            'at' => $this->created_at->toIso8601String(),
        ];
    }
}
