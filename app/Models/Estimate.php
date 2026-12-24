<?php

namespace App\Models;

use App\Support\BusinessDay;
use Database\Factories\EstimateFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A quote the client can accept, then turned into an invoice with one click.
 * Same table, lines, editor and PDF as invoices; valid_until replaces the due date.
 * Status: draft, sent, accepted, declined. Shown as expired once valid_until passes unanswered,
 * and as converted once it became an invoice.
 */
class Estimate extends Invoice
{
    use HasFactory;

    public const TYPE = 'estimate';

    public const STATUSES = ['draft', 'sent', 'accepted', 'declined'];

    protected function displayStatus(): Attribute
    {
        return Attribute::get(function () {
            if ($this->converted_invoice_id) {
                return 'converted';
            }
            if ($this->status === 'sent' && $this->valid_until && $this->valid_until->lt(BusinessDay::today())) {
                return 'expired';
            }

            return $this->status;
        });
    }

    /** @return BelongsTo<Invoice, $this> */
    public function convertedInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'converted_invoice_id');
    }

    protected static function newFactory()
    {
        return EstimateFactory::new();
    }
}
