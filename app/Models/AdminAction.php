<?php

namespace App\Models;

use App\Support\BusinessDay;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One change made in the admin area (#201): who, what, when and why. It stays after the account is deleted, without the
 * person's details (see forget()).
 *
 * @property Carbon $created_at
 */
class AdminAction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['admin_id', 'admin_name', 'user_id', 'user_email', 'summary', 'detail', 'reason'];

    public static function record(User $admin, User $user, string $summary, ?string $reason = null, ?string $detail = null): self
    {
        return self::create([
            'admin_id' => $admin->id,
            'admin_name' => $admin->name,
            'user_id' => $user->id,
            'user_email' => $user->email,
            'summary' => $summary,
            'detail' => $detail ? mb_substr($detail, 0, 1000) : null,
            'reason' => $reason,
        ]);
    }

    /** The account is gone: keep what was done, not who it was. */
    public static function forget(User $user): void
    {
        self::where('user_id', $user->id)->update(['user_email' => null, 'detail' => null]);
    }

    /** @return array<string, mixed> */
    public function toRow(User $viewer): array
    {
        return [
            'id' => $this->id,
            'at' => $this->created_at->copy()->setTimezone(BusinessDay::zone())->format('M j, Y, g:i A'),
            'by' => $this->admin_id === $viewer->id ? 'You' : $this->admin_name,
            'userId' => $this->user_id,
            'email' => $this->user_email,
            'summary' => $this->summary,
            'detail' => $this->detail,
            'reason' => $this->reason,
        ];
    }
}
