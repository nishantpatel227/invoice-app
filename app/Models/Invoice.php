<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Invoice extends Model
{
    use HasFactory, LogsActivity, Prunable, SoftDeletes;

    /** Days a deleted invoice stays in the trash. */
    public const TRASH_DAYS = 30;

    /** What the history shows: the fields people care about, only when they change. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('invoice')
            ->logOnly(['invoice_number', 'status', 'total', 'client_id', 'date', 'due_date', 'currency'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /** Emptied from the trash after TRASH_DAYS (php artisan model:prune, scheduled daily). */
    public function prunable(): Builder
    {
        return static::onlyTrashed()->where('deleted_at', '<=', now()->subDays(self::TRASH_DAYS));
    }

    protected function pruning(): void
    {
        $this->items()->delete();
    }

    protected $fillable = [
        'team_id',
        'user_id',
        'from_name',
        'to_name',
        'client_id',
        'invoice_number',
        'date',
        'due_date',
        'payment_terms',
        'po_number',
        'subtotal',
        'tax_percent',
        'discount',
        'shipping',
        'amount_paid',
        'total',
        'currency',
        'notes',
        'terms',
        'status',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'due_date' => 'date:Y-m-d',
        'subtotal' => 'float',
        'tax_percent' => 'float',
        'discount' => 'float',
        'shipping' => 'float',
        'amount_paid' => 'float',
        'total' => 'float',
    ];

    /** Sent to the browser with every invoice: the status the user sees. */
    protected $appends = ['display_status'];

    /**
     * The status shown in the app. Overdue is calculated, not stored:
     * a sent invoice whose due date has passed.
     */
    protected function displayStatus(): Attribute
    {
        return Attribute::get(function () {
            if ($this->status === 'sent' && $this->due_date && $this->due_date->lt(today())) {
                return 'overdue';
            }

            return $this->status;
        });
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->where('status', 'sent')->whereDate('due_date', '<', today());
    }

    /** Filter by the status the user sees, including the calculated "overdue". */
    public function scopeDisplayStatus(Builder $query, ?string $status): Builder
    {
        return match ($status) {
            'overdue' => $query->overdue(),
            'sent' => $query->where('status', 'sent')->where(fn ($q) => $q->whereNull('due_date')->orWhereDate('due_date', '>=', today())),
            'draft', 'paid' => $query->where('status', $status),
            'unpaid' => $query->where('status', 'sent'),
            default => $query,
        };
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function ($q) use ($term) {
            $q->where('invoice_number', 'like', "%{$term}%")
                ->orWhere('po_number', 'like', "%{$term}%")
                ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$term}%")->orWhere('company_name', 'like', "%{$term}%"));
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function client()
    {
        // Still shows the client's name when the client is in the trash
        return $this->belongsTo(Client::class)->withTrashed();
    }

    /**
     * The next free invoice number for a team, e.g. INV-00028.
     * Numbers are per team: one above the highest INV-<digits> it already has.
     */
    public static function nextNumberFor(?int $teamId): string
    {
        $highest = static::withTrashed()->where('team_id', $teamId)
            ->pluck('invoice_number')
            ->map(fn ($number) => preg_match('/^INV-(\d+)$/', (string) $number, $m) ? (int) $m[1] : 0)
            ->max() ?? 0;

        return 'INV-'.str_pad((string) ($highest + 1), 5, '0', STR_PAD_LEFT);
    }
}
