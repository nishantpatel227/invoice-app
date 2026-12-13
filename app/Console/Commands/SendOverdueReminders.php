<?php

namespace App\Console\Commands;

use App\Mail\DocumentMail;
use App\Models\Invoice;
use App\Models\InvoiceReminder;
use App\Support\DocumentEmail;
use App\Support\EmailQuota;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Emails clients about overdue invoices on each team's schedule (by default 3, 10 and 30 days late).
 * Each step goes out once per invoice; a step that was missed (the server was off) still goes, but only the latest one.
 */
class SendOverdueReminders extends Command
{
    protected $signature = 'invoices:send-reminders {--dry-run : List what would be sent}';

    protected $description = 'Email reminders for overdue invoices';

    public function handle(): int
    {
        $sent = 0;

        Invoice::query()->overdue()
            // Automatic reminders are a paid feature
            ->whereHas('team', fn ($q) => $q->where('reminders_enabled', true)->withPaidFeatures())
            // Someone to send it to: the saved client's email, or the one typed on the invoice
            ->where(fn ($q) => $q->whereHas('client', fn ($c) => $c->whereNotNull('email')->where('email', '!=', ''))
                ->orWhere(fn ($q) => $q->whereNull('client_id')->whereNotNull('to_email')->where('to_email', '!=', '')))
            ->with(['team', 'client'])
            ->chunkById(100, function ($invoices) use (&$sent) {
                foreach ($invoices as $invoice) {
                    $late = (int) $invoice->due_date->diffInDays(today());
                    $step = collect($invoice->team->reminderSchedule())->filter(fn ($d) => $d <= $late)->max();
                    if (! $step) {
                        continue;
                    }

                    $already = InvoiceReminder::where('invoice_id', $invoice->id)->where('days_overdue', '>=', $step)->exists();
                    if ($already) {
                        continue;
                    }

                    $this->line("{$invoice->invoice_number} ({$invoice->team->name}): {$late} days late → {$invoice->billToEmail()}");
                    if ($this->option('dry-run')) {
                        continue;
                    }

                    // Owner hasn't confirmed their email address yet: nothing goes out until they do
                    if (! $invoice->team->owner?->hasVerifiedEmail()) {
                        $this->warn("  skipped: {$invoice->team->name}'s owner hasn't confirmed their email address");

                        continue;
                    }

                    // Over the team's daily email limit: try again tomorrow
                    if (! EmailQuota::take($invoice->team)) {
                        $this->warn("  skipped: {$invoice->team->name} reached today's email limit");

                        continue;
                    }

                    $mail = DocumentEmail::defaults($invoice);
                    Mail::to($invoice->billToEmail())->queue(new DocumentMail($invoice, $mail['reminder_subject'], $mail['reminder_message'], true, true));
                    InvoiceReminder::create(['invoice_id' => $invoice->id, 'days_overdue' => $step, 'sent_at' => now()]);
                    activity('invoice')->performedOn($invoice)->event('reminded')->withProperties(['to' => $invoice->billToEmail(), 'actor' => config('app.name')])
                        ->log("sent an automatic reminder for {$invoice->invoice_number} to {$invoice->billToEmail()}");
                    $sent++;
                }
            });

        $this->info("{$sent} ".str('reminder')->plural($sent).' sent.');

        return self::SUCCESS;
    }
}
