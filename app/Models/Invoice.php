<?php

namespace App\Models;

use App\Support\BusinessDay;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An invoice. Estimates (App\Models\Estimate) share this table with type = 'estimate'.
 * Stored status: draft, sent or paid (estimates: draft, sent, accepted, declined).
 * What people see (display_status) adds viewed, partly paid and overdue, worked out on the fly.
 */
class Invoice extends Model
{
    use HasFactory, LogsActivity, Prunable, SoftDeletes;

    public const TYPE = 'invoice';

    /** Days a deleted invoice stays in the trash. */
    public const TRASH_DAYS = 30;

    /** What the quantity column can be called, by stored value. */
    public const QUANTITY_LABELS = ['qty' => 'Qty', 'hours' => 'Hours', 'days' => 'Days'];

    protected $table = 'invoices';

    protected $fillable = [
        'team_id', 'user_id', 'client_id', 'from_name', 'to_name', 'to_email', 'to_address', 'invoice_number', 'date', 'due_date',
        'payment_terms', 'po_number', 'ship_to', 'subtotal', 'tax_percent', 'tax_name', 'tax_total', 'tax_breakdown', 'discount', 'discount_type',
        'shipping', 'amount_paid', 'deposit', 'deposit_type', 'total', 'currency', 'quantity_label', 'notes', 'terms', 'status', 'sent_at', 'viewed_at',
        'paid_at', 'valid_until', 'estimate_id', 'converted_invoice_id', 'recurring_profile_id',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'due_date' => 'date:Y-m-d',
        'valid_until' => 'date:Y-m-d',
        'subtotal' => 'float',
        'tax_percent' => 'float',
        'tax_total' => 'float',
        'tax_breakdown' => 'array',
        'discount' => 'float',
        'shipping' => 'float',
        'amount_paid' => 'float',
        'deposit' => 'float',
        'late_fee' => 'float',
        'total' => 'float',
        'sent_at' => 'datetime',
        'viewed_at' => 'datetime',
        'paid_at' => 'datetime',
        'checkout_expires_at' => 'datetime',
        'late_fee_at' => 'datetime',
        'due_soon_sent_at' => 'datetime',
    ];

    protected $hidden = ['public_token', 'checkout_session_id', 'checkout_url', 'checkout_amount', 'checkout_expires_at'];

    /** Sent to the browser with every invoice. */
    protected $appends = ['display_status', 'balance', 'discount_amount', 'deposit_due'];

    protected static function booted(): void
    {
        // Each class only sees its own type: Invoice → invoices, Estimate → estimates
        static::addGlobalScope('type', fn (Builder $q) => $q->where('invoices.type', static::TYPE));

        static::creating(function (Invoice $doc) {
            $doc->type = static::TYPE;
            $doc->public_token ??= Str::random(48);
        });

        // Expenses billed on an invoice in the trash can be billed again; restoring it takes back the ones still free
        static::deleted(function (Invoice $doc) {
            if (! $doc->isForceDeleting()) {
                Expense::whereIn('invoice_item_id', $doc->items()->select('id'))->update(['invoice_item_id' => null]);
            }
        });
        static::forceDeleted(fn (Invoice $doc) => Storage::disk('local')->deleteDirectory($doc->attachmentFolder()));
        static::restored(function (Invoice $doc) {
            foreach ($doc->items()->whereNotNull('expense_id')->get(['id', 'expense_id']) as $line) {
                Expense::whereKey($line->expense_id)->whereNull('invoice_item_id')->update(['invoice_item_id' => $line->id]);
            }
        });
    }

    /** What the history shows: the fields people care about, only when they change. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName(static::TYPE)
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

    // ---- What people see ----

    /**
     * The discount in money: a percentage of the subtotal, or a fixed amount (never more than the subtotal).
     *
     * @return Attribute<float, never>
     */
    protected function discountAmount(): Attribute
    {
        return Attribute::get(fn () => $this->discount_type === 'amount'
            ? round(min(max(0, (float) $this->discount), max(0, (float) $this->subtotal)), 2)
            : round((float) $this->subtotal * max(0, min(100, (float) $this->discount)) / 100, 2));
    }

    /** @return Attribute<float, never> */
    protected function balance(): Attribute
    {
        return Attribute::get(fn () => round(max(0, (float) $this->total - (float) $this->amount_paid), 2));
    }

    /**
     * What's left of the deposit: a percentage of the total (without a late fee), or a fixed amount. 0 when there isn't
     * one, it's been paid, it would be everything owed anyway, or the due date has passed and the lot is due.
     * Same rule as depositDue() in resources/js/lib/totals.ts.
     *
     * @return Attribute<float, never>
     */
    protected function depositDue(): Attribute
    {
        return Attribute::get(function () {
            $deposit = max(0, (float) $this->deposit);
            if ($deposit <= 0 || $this->due_date?->lt(BusinessDay::today())) {
                return 0.0;
            }
            $asked = $this->deposit_type === 'amount' ? $deposit : ((float) $this->total - (float) $this->late_fee) * min(100, $deposit) / 100;
            $due = round(max(0, $asked - (float) $this->amount_paid), 2);

            return $due < $this->balance ? $due : 0.0;
        });
    }

    /** What to ask for today: the deposit while it's owed, otherwise the balance. */
    public function amountDueNow(): float
    {
        return $this->deposit_due ?: $this->balance;
    }

    /**
     * paid › overdue › partly paid › viewed › sent › draft.
     *
     * @return Attribute<string, never>
     */
    protected function displayStatus(): Attribute
    {
        return Attribute::get(function () {
            if ($this->status !== 'sent') {
                return $this->status;
            }
            if ($this->due_date && $this->due_date->lt(BusinessDay::today())) {
                return 'overdue';
            }
            if ($this->amount_paid > 0) {
                return 'partial';
            }

            return $this->viewed_at ? 'viewed' : 'sent';
        });
    }

    /** "Sent" means money is still owed: payments that cover the total mark it paid. */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->where('status', 'sent')->whereDate('due_date', '<', BusinessDay::today());
    }

    /** Filter by the status the user sees, including the calculated ones. */
    public function scopeDisplayStatus(Builder $query, ?string $status): Builder
    {
        return match ($status) {
            'overdue' => $this->scopeOverdue($query),
            'sent' => $query->where('status', 'sent')->where(fn ($q) => $q->whereNull('due_date')->orWhereDate('due_date', '>=', BusinessDay::today())),
            'partial' => $query->where('status', 'sent')->where('amount_paid', '>', 0),
            'unpaid' => $query->where('status', 'sent'),
            'draft', 'paid' => $query->where('status', $status),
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
                ->orWhere('to_name', 'like', "%{$term}%")
                ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$term}%")->orWhere('company_name', 'like', "%{$term}%"));
        });
    }

    // ---- Who it's billed to: the saved client, or the name and address typed on it ----

    public function billToName(): ?string
    {
        return $this->client_id ? $this->client?->name : $this->to_name;
    }

    public function billToEmail(): ?string
    {
        return ($this->client_id ? $this->client?->email : $this->to_email) ?: null;
    }

    /** Who to greet in emails: the client's contact person, else the name. */
    public function billToGreeting(): ?string
    {
        return $this->client_id ? ($this->client?->contact_person ?: $this->client?->name) : $this->to_name;
    }

    /**
     * Name and address lines for the PDF and portal.
     *
     * @return array{name: ?string, lines: array<int, string>, email: ?string}
     */
    public function billTo(): array
    {
        if (! $this->client_id) {
            return [
                'name' => $this->to_name,
                'lines' => collect(preg_split('/\R/', (string) $this->to_address))->map(fn ($l) => trim($l))->filter()->values()->all(),
                'email' => $this->to_email ?: null,
            ];
        }

        $c = $this->client;

        return [
            'name' => $c?->name,
            'lines' => collect([
                $c?->company_name && $c->company_name !== $c->name ? $c->company_name : null,
                $c?->billing_address_line1, $c?->billing_address_line2,
                trim(collect([$c?->billing_city ? $c->billing_city.($c->billing_state ? ',' : '') : null, $c?->billing_state, $c?->billing_postal_code])->filter()->implode(' ')),
                $c?->billing_country && strcasecmp($c->billing_country, 'Canada') !== 0 ? $c->billing_country : null,
            ])->filter()->values()->all(),
            'email' => $c?->email ?: null,
        ];
    }

    // ---- Relations ----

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

    /** @return HasMany<InvoiceItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class, 'invoice_id')->orderBy('position')->orderBy('id');
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        // Still shows the client's name when the client is in the trash
        return $this->belongsTo(Client::class)->withTrashed();
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'invoice_id')->orderBy('paid_at')->orderBy('id');
    }

    /** @return HasMany<InvoiceAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(InvoiceAttachment::class, 'invoice_id')->orderBy('id');
    }

    public function attachmentFolder(): string
    {
        return "attachments/{$this->team_id}/{$this->id}";
    }

    /** @return BelongsTo<Estimate, $this> */
    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class, 'estimate_id');
    }

    // ---- Money ----

    /**
     * After a payment is added or removed: amount paid, and paid / back to sent.
     * A draft that gets a payment counts as sent.
     */
    public function refreshPayments(): void
    {
        $paid = round((float) $this->payments()->sum('amount'), 2);
        $this->amount_paid = $paid;

        if ($this->total > 0 && $paid >= $this->total) {
            $this->status = 'paid';
            $this->paid_at ??= now();
            $this->sent_at ??= now();
        } elseif ($this->status === 'paid' || ($this->status === 'draft' && $paid > 0)) {
            $this->status = 'sent';
            $this->paid_at = null;
            $this->sent_at ??= now();
        }

        $this->save();
    }

    public function publicUrl(): string
    {
        if (! $this->public_token) {
            $this->forceFill(['public_token' => Str::random(48)])->saveQuietly();
        }

        return route('portal.document', $this->public_token);
    }

    /**
     * The invoice's stable pay link, for the PDF and email: it opens Stripe Checkout for what's owed at the moment
     * it's clicked, or the invoice page with a note when it can't be paid online (PortalController::payLink).
     */
    public function payUrl(): string
    {
        $this->publicUrl(); // makes the token if there isn't one

        return route('portal.pay-link', $this->public_token);
    }

    /** Sent, something left to pay, and the business takes card payments on a plan that includes them. */
    public function canBePaidOnline(): bool
    {
        return static::TYPE === 'invoice' && $this->status === 'sent' && $this->balance > 0 && (bool) $this->team?->takesOnlinePayments();
    }

    /** "Invoice" or "Estimate", for emails and PDFs. */
    public function label(): string
    {
        return static::TYPE === 'estimate' ? 'Estimate' : 'Invoice';
    }

    /**
     * The next free number for a team, from its prefix and padding: INV-00028, or INV-2026-0028 with {YYYY}.
     * One above the highest number with the same prefix, counting the trash, and invoices and estimates together
     * (a number can only be used once).
     */
    public static function nextNumberFor(?int $teamId): string
    {
        $team = $teamId ? Team::find($teamId) : null;
        $prefix = str_replace('{YYYY}', BusinessDay::today()->format('Y'), (string) ($team?->{static::TYPE.'_prefix'} ?? (static::TYPE === 'estimate' ? 'EST-' : 'INV-')));
        $padding = (int) ($team?->number_padding ?? 5);

        $highest = self::withoutGlobalScope('type')->withTrashed()->where('team_id', $teamId)
            ->where('invoice_number', 'like', str_replace(['%', '_'], ['\%', '\_'], $prefix).'%')
            ->pluck('invoice_number')
            ->map(fn ($n) => preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/', (string) $n, $m) ? (int) $m[1] : 0)
            ->max() ?? 0;

        return $prefix.str_pad((string) ($highest + 1), $padding, '0', STR_PAD_LEFT);
    }
}
