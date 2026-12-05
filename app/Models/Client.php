<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property-read int|null $overdue_count From withCount on the clients list
 * @property-read float|string|null $outstanding From a sum on the clients list
 * @property-read float|string|null $collected From a sum on the clients list
 */
class Client extends Model
{
    use HasFactory, LogsActivity, Prunable, SoftDeletes;

    protected static function booted(): void
    {
        static::creating(fn (Client $c) => $c->portal_token ??= Str::random(48));
    }

    /** The client's own page: every invoice and estimate sent to them. */
    public function portalUrl(): string
    {
        if (! $this->portal_token) {
            $this->forceFill(['portal_token' => Str::random(48)])->saveQuietly();
        }

        return route('portal.client', $this->portal_token);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('client')
            ->logOnly(['name', 'company_name', 'email', 'currency', 'is_active'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /** Emptied from the trash after Invoice::TRASH_DAYS. Their invoices stay, without a client. */
    public function prunable(): Builder
    {
        return static::onlyTrashed()->where('deleted_at', '<=', now()->subDays(Invoice::TRASH_DAYS));
    }

    protected $fillable = [
        'team_id',
        'user_id',
        'type',
        'name',
        'company_name',
        'contact_person',
        'email',
        'phone_personal',
        'phone_business',
        'phone_extension',
        'billing_address_line1',
        'billing_address_line2',
        'billing_city',
        'billing_state',
        'billing_postal_code',
        'billing_country',
        'shipping_address_line1',
        'shipping_address_line2',
        'shipping_city',
        'shipping_state',
        'shipping_postal_code',
        'shipping_country',
        'tax_number',
        'currency',
        'notes',
        'receive_email',
        'is_active',
    ];

    protected $hidden = ['portal_token'];

    protected $casts = [
        'receive_email' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function ($q) use ($term) {
            $q->where('name', 'like', "%{$term}%")
                ->orWhere('company_name', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")
                ->orWhere('contact_person', 'like', "%{$term}%");
        });
    }

    /** One line for lists: "Toronto, ON". */
    public function getCityLineAttribute(): string
    {
        return collect([$this->billing_city, $this->billing_state])->filter()->implode(', ');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
