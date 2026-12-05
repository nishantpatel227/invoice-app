<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Money received against an invoice. Several make a partial payment; enough of them mark it paid. */
class Payment extends Model
{
    public const METHODS = [
        'etransfer' => 'Interac e-Transfer', 'cheque' => 'Cheque', 'cash' => 'Cash', 'card' => 'Card',
        'bank' => 'Bank transfer', 'stripe' => 'Card (online)', 'other' => 'Other',
    ];

    protected $fillable = ['team_id', 'invoice_id', 'user_id', 'amount', 'paid_at', 'method', 'reference', 'notes', 'stripe_session_id'];

    protected $casts = ['amount' => 'float', 'paid_at' => 'date:Y-m-d'];

    protected static function booted(): void
    {
        static::saved(fn (Payment $p) => $p->invoice?->refreshPayments());
        static::deleted(fn (Payment $p) => $p->invoice?->refreshPayments());
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class)->withTrashed();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
