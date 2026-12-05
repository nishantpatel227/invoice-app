<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Client extends Model
{
    use HasFactory;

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

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }
}
