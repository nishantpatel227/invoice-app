<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One overdue reminder that went out, so each step is sent once. */
class InvoiceReminder extends Model
{
    public $timestamps = false;

    protected $fillable = ['invoice_id', 'days_overdue', 'sent_at'];

    protected $casts = ['sent_at' => 'datetime'];
}
