<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/** Makes the same invoice on a schedule (weekly, monthly, quarterly, yearly), and can email it. */
class RecurringProfile extends Model
{
    public const FREQUENCIES = ['week' => 'Every week', 'month' => 'Every month', 'quarter' => 'Every 3 months', 'year' => 'Every year'];

    protected $fillable = ['team_id', 'client_id', 'user_id', 'name', 'template', 'frequency', 'next_run_on', 'ends_on', 'auto_send', 'is_active'];

    protected $casts = [
        'template' => 'array',
        'next_run_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
        'auto_send' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function lastInvoice()
    {
        return $this->belongsTo(Invoice::class, 'last_invoice_id');
    }

    /** The run after $from. Month-ends stay sensible (Jan 31 → Feb 28). */
    public function nextDateAfter(CarbonImmutable $from): CarbonImmutable
    {
        return match ($this->frequency) {
            'week' => $from->addWeek(),
            'quarter' => $from->addMonthsNoOverflow(3),
            'year' => $from->addYearNoOverflow(),
            default => $from->addMonthNoOverflow(),
        };
    }
}
