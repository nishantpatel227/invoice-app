<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\RecurringProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Makes the same invoice on a schedule (weekly, monthly, quarterly, yearly), and can email it. */
class RecurringProfile extends Model
{
    /** @use HasFactory<RecurringProfileFactory> */
    use HasFactory;

    public const FREQUENCIES = ['week' => 'Every week', 'month' => 'Every month', 'quarter' => 'Every 3 months', 'year' => 'Every year'];

    protected $fillable = ['team_id', 'client_id', 'user_id', 'name', 'template', 'frequency', 'next_run_on', 'anchor_day', 'ends_on', 'auto_send', 'is_active'];

    protected $casts = [
        'template' => 'array',
        'next_run_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
        'auto_send' => 'boolean',
        'is_active' => 'boolean',
    ];

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function lastInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'last_invoice_id');
    }

    /** The run after $from. Month-ends stay sensible (Jan 31 → Feb 28 → Mar 31). */
    public function nextDateAfter(CarbonImmutable $from): CarbonImmutable
    {
        if ($this->frequency === 'week') {
            return $from->addWeek();
        }

        $next = match ($this->frequency) {
            'quarter' => $from->addMonthsNoOverflow(3),
            'year' => $from->addYearNoOverflow(),
            default => $from->addMonthNoOverflow(),
        };

        return $next->setDay(min($this->anchor_day ?? $from->day, $next->daysInMonth));
    }
}
