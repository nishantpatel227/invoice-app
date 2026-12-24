<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** A one-time fee on an overdue invoice. It's part of the total, has no tax, and has its own line. */
class LateFees
{
    /** What the team's settings come to on this invoice; 0 when no fee is set up. */
    public static function suggested(Invoice $invoice): float
    {
        $team = $invoice->team;
        $fee = (float) $team?->late_fee;

        return round($team?->late_fee_type === 'amount' ? $fee : $invoice->balance * $fee / 100, 2);
    }

    /** False when it can't have one: not overdue, already charged, or too large to store. */
    public function charge(Invoice $invoice, float $amount, ?User $by = null): bool
    {
        return DB::transaction(function () use ($invoice, $amount, $by) {
            $doc = Invoice::overdue()->lockForUpdate()->find($invoice->id);
            $amount = round($amount, 2);
            if (! $doc || $doc->late_fee > 0 || $amount <= 0 || $doc->total + $amount > InvoiceWriter::MAX_AMOUNT) {
                return false;
            }
            $this->set($doc, $amount);
            $this->log($doc, 'added a late fee of '.Money::format($amount, $doc->currency).' to '.$doc->invoice_number, $by);

            return true;
        });
    }

    /** It stays off: the daily job only charges invoices that never had one. */
    public function remove(Invoice $invoice, User $by): bool
    {
        return DB::transaction(function () use ($invoice, $by) {
            $doc = Invoice::where('status', '!=', 'paid')->lockForUpdate()->find($invoice->id);
            if (! $doc || $doc->late_fee <= 0) {
                return false;
            }
            $fee = $doc->late_fee;
            $this->set($doc, 0);
            $this->log($doc, 'removed the late fee of '.Money::format($fee, $doc->currency).' from '.$doc->invoice_number, $by);

            return true;
        });
    }

    private function set(Invoice $doc, float $fee): void
    {
        activity()->withoutLogs(function () use ($doc, $fee) {
            $doc->forceFill([
                'total' => round($doc->total - $doc->late_fee + $fee, 2),
                'late_fee' => $fee,
                'late_fee_at' => $doc->late_fee_at ?? now(),
            ])->save();
            // Without the fee, what's been paid may cover it
            if ($doc->payments()->exists()) {
                $doc->refreshPayments();
            }
        });
    }

    private function log(Invoice $doc, string $text, ?User $by): void
    {
        $log = activity('invoice')->performedOn($doc)->event('billed');
        $by ? $log->causedBy($by) : $log->withProperties(['actor' => config('app.name')]);
        $log->log($text);
    }
}
