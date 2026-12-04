<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use HasFactory;

    protected $fillable = [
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

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [

        'subtotal' => 'float',
        'tax_percent' => 'float',
        'discount' => 'float',
        'shipping' => 'float',
        'total' => 'float', // <-- Add this line
    ];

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
        return $this->belongsTo(Client::class);
    }

    /**
     * The next free invoice number for a user, e.g. INV-00028.
     * Numbers are per user: one above the highest INV-<digits> they already have.
     */
    public static function nextNumberFor(int $userId): string
    {
        $highest = static::where('user_id', $userId)
            ->pluck('invoice_number')
            ->map(fn ($number) => preg_match('/^INV-(\d+)$/', (string) $number, $m) ? (int) $m[1] : 0)
            ->max() ?? 0;

        return 'INV-'.str_pad((string) ($highest + 1), 5, '0', STR_PAD_LEFT);
    }
}
