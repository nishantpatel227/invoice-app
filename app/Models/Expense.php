<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Something the business spent. Billable ones for a client can go on an invoice once, as a line at cost:
 * invoice_item_id is that line. Removing the line, or deleting its invoice, makes the expense unbilled again.
 *
 * @property Carbon $date
 * @property float $amount
 * @property float $tax_amount
 * @property bool $billable
 */
class Expense extends Model
{
    /** @use HasFactory<ExpenseFactory> */
    use HasFactory, LogsActivity, Prunable, SoftDeletes;

    protected $fillable = [
        'team_id', 'user_id', 'client_id', 'date', 'vendor', 'category', 'description',
        'amount', 'tax_amount', 'currency', 'billable', 'receipt_path', 'receipt_name', 'source_expense_id', 'occurrence_on',
    ];

    protected $casts = [
        'date' => 'date',
        'next_run_on' => 'date:Y-m-d',
        'amount' => 'float',
        'tax_amount' => 'float',
        'billable' => 'boolean',
    ];

    protected $hidden = ['receipt_path'];

    public function nextOccurrence(CarbonInterface $after): Carbon
    {
        $base = $this->date->copy();
        if ($after->lt($base)) {
            $after = $base;
        }
        if ($this->frequency === 'week') {
            return $base->copy()->addWeeks(1 + (int) $base->diffInWeeks($after));
        }
        $step = match ($this->frequency) {
            'quarter' => 3,
            'year' => 12,
            default => 1,
        };
        $months = ($after->year - $base->year) * 12 + $after->month - $base->month;
        $offset = max($step, intdiv($months, $step) * $step);
        $next = $base->copy()->addMonthsNoOverflow($offset);

        return $next->gt($after) ? $next : $base->addMonthsNoOverflow($offset + $step);
    }

    protected static function booted(): void
    {
        static::forceDeleted(function (Expense $expense) {
            if ($expense->receipt_path) {
                Storage::disk('local')->delete($expense->receipt_path);
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('expense')
            ->logOnly(['frequency', 'vendor', 'amount', 'date', 'client_id', 'currency'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /** Emptied from the trash after Invoice::TRASH_DAYS, with the receipt. */
    public function prunable(): Builder
    {
        return static::onlyTrashed()->where('deleted_at', '<=', now()->subDays(Invoice::TRASH_DAYS));
    }

    /** Billable for a client and on no invoice yet. */
    public function scopeUnbilled(Builder $query): void
    {
        $query->where('billable', true)->whereNotNull('client_id')->whereNull('invoice_item_id');
    }

    public function isBilled(): bool
    {
        return $this->invoice_item_id !== null;
    }

    public function total(): float
    {
        return round($this->amount + $this->tax_amount, 2);
    }

    /** What the invoice line says: "Hotel Le Germain · 2 nights for the Calgary shoot". */
    public function lineDescription(): string
    {
        return mb_substr(collect([$this->vendor, $this->description])->filter()->implode(' · '), 0, 255);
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

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    /** @return BelongsTo<InvoiceItem, $this> */
    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class);
    }
}
