<?php

namespace App\Console\Commands;

use App\Mail\DocumentMail;
use App\Models\Invoice;
use App\Models\InvoiceReminder;
use App\Support\DocumentEmail;
use App\Support\EmailQuota;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;

/**
 * Emails clients about overdue invoices on each team's schedule (by default 3, 10 and 30 days late), and, if the team
 * wants it, once before the due date.
 * Each step goes out once per invoice; a step that was missed (the server was off) still goes, but only the latest one.
 */
class SendOverdueReminders extends Command
{
    protected $signature = 'invoices:send-reminders {--dry-run : List what would be sent}';

    protected $description = 'Email reminders for invoices that are overdue or nearly due';

    public function handle(): int
    {
        $sent = 0;

        $this->remindable()->overdue()->chunkById(100, function ($invoices) use (&$sent) {
            foreach ($invoices as $invoice) {
                $late = (int) $invoice->due_date->diffInDays(today());
                $step = collect($invoice->team->reminderSchedule())->filter(fn ($d) => $d <= $late)->max();
                if (! $step || InvoiceReminder::where('invoice_id', $invoice->id)->where('days_overdue', '>=', $step)->exists()) {
                    continue;
                }
                if ($this->remind($invoice, "{$late} days late")) {
                    InvoiceReminder::create(['invoice_id' => $invoice->id, 'days_overdue' => $step, 'sent_at' => now()]);
                    $sent++;
                }
            }
        });

        // One friendly reminder before the due date, unless the invoice itself only went out in those last days
        $this->remindable()->where('status', 'sent')->whereNull('due_soon_sent_at')
            ->whereDate('due_date', '>=', today())->whereDate('due_date', '<=', today()->addDays(30))
            ->whereHas('team', fn ($q) => $q->whereNotNull('reminder_before_days'))
            ->chunkById(100, function ($invoices) use (&$sent) {
                foreach ($invoices as $invoice) {
                    $from = $invoice->due_date->copy()->subDays($invoice->team->reminder_before_days);
                    if ($from->isFuture() || $invoice->balance <= 0 || $invoice->sent_at?->gte($from)) {
                        continue;
                    }
                    if ($this->remind($invoice, "due {$invoice->due_date->toDateString()}")) {
                        $invoice->forceFill(['due_soon_sent_at' => now()])->saveQuietly();
                        $sent++;
                    }
                }
            });

        $this->info("{$sent} ".str('reminder')->plural($sent).' sent.');

        return self::SUCCESS;
    }

    /** @return Builder<Invoice> */
    private function remindable(): Builder
    {
        return Invoice::query()
            // Automatic reminders are a paid feature
            ->whereHas('team', fn ($q) => $q->where('reminders_enabled', true)->withPaidFeatures())
            // Someone to send it to: the saved client's email, or the one typed on the invoice
            ->where(fn ($q) => $q->whereHas('client', fn ($c) => $c->whereNotNull('email')->where('email', '!=', ''))
                ->orWhere(fn ($q) => $q->whereNull('client_id')->whereNotNull('to_email')->where('to_email', '!=', '')))
            ->with(['team', 'client']);
    }

    /** True once it's on its way. */
    private function remind(Invoice $invoice, string $when): bool
    {
        $this->line("{$invoice->invoice_number} ({$invoice->team->name}): {$when} → {$invoice->billToEmail()}");
        if ($this->option('dry-run')) {
            return false;
        }

        // Owner hasn't confirmed their email address yet: nothing goes out until they do
        if (! $invoice->team->owner?->hasVerifiedEmail()) {
            $this->warn("  skipped: {$invoice->team->name}'s owner hasn't confirmed their email address");

            return false;
        }

        // Over the team's daily email limit: try again tomorrow
        if (! EmailQuota::take($invoice->team)) {
            $this->warn("  skipped: {$invoice->team->name} reached today's email limit");

            return false;
        }

        $mail = DocumentEmail::defaults($invoice);
        Mail::to($invoice->billToEmail())->queue(new DocumentMail($invoice, $mail['reminder_subject'], $mail['reminder_message'], true, true));
        activity('invoice')->performedOn($invoice)->event('reminded')->withProperties(['to' => $invoice->billToEmail(), 'actor' => config('app.name')])
            ->log("sent an automatic reminder for {$invoice->invoice_number} to {$invoice->billToEmail()}");

        return true;
    }
}
