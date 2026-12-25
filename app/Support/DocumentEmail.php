<?php

namespace App\Support;

use App\Models\Estimate;
use App\Models\Invoice;

/** The wording of the email for an invoice, estimate or reminder, from the team's templates (Settings › Business). */
class DocumentEmail
{
    public static function defaults(Invoice $doc): array
    {
        $team = $doc->team;
        $label = $doc->label();
        $subject = $team?->email_subject ?: '{type} {number} from {business}';
        // The amount and date are in the box under the message, so the default doesn't repeat them ({amount} and {due} still work)
        $message = $team?->email_message ?: "Hi {client},\n\nHere is {type_lower} {number}.\n\nThank you,\n{business}";
        $vars = [
            '{type}' => $label,
            '{type_lower}' => strtolower($label),
            '{number}' => $doc->invoice_number,
            '{business}' => $team?->name ?? $doc->from_name,
            '{client}' => $doc->billToGreeting() ?: 'there',
            '{amount}' => Money::format($doc->balance ?: $doc->total, $doc->currency),
            '{due}' => $doc instanceof Estimate
                ? ($doc->valid_until ? ', valid until '.$doc->valid_until->format('M j, Y') : '')
                : ($doc->due_date ? ', due '.$doc->due_date->format('M j, Y') : ''),
        ];

        $late = (bool) $doc->due_date?->lt(BusinessDay::today());

        return [
            'to' => $doc->billToEmail(),
            'subject' => strtr($subject, $vars),
            'message' => strtr($message, $vars),
            'reminder_subject' => "Reminder: {$label} {$doc->invoice_number} is ".($late ? 'overdue' : ($doc->due_date ? 'due '.$doc->due_date->format('M j, Y') : 'waiting to be paid')),
            'reminder_message' => strtr("Hi {client},\n\nA friendly reminder that {type_lower} {number} {when}. If you’ve already paid, thank you, and please ignore this.\n\nThank you,\n{business}", [
                ...$vars, '{when}' => $late ? 'is past due' : 'is waiting to be paid',
            ]),
        ];
    }
}
