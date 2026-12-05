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
        $message = $team?->email_message ?: "Hi {client},\n\nHere is {type_lower} {number} for {amount}{due}.\n\nThank you,\n{business}";
        $vars = [
            '{type}' => $label,
            '{type_lower}' => strtolower($label),
            '{number}' => $doc->invoice_number,
            '{business}' => $team?->name ?? $doc->from_name,
            '{client}' => $doc->client?->contact_person ?: $doc->client?->name ?: 'there',
            '{amount}' => Money::format($doc->balance ?: $doc->total, $doc->currency),
            '{due}' => $doc instanceof Estimate
                ? ($doc->valid_until ? ', valid until '.$doc->valid_until->format('M j, Y') : '')
                : ($doc->due_date ? ', due '.$doc->due_date->format('M j, Y') : ''),
        ];

        return [
            'to' => $doc->client?->email,
            'subject' => strtr($subject, $vars),
            'message' => strtr($message, $vars),
            'reminder_subject' => "Reminder: {$label} {$doc->invoice_number} is overdue",
            'reminder_message' => strtr("Hi {client},\n\nA friendly reminder that {type_lower} {number} for {amount} was due {due_short}. If you’ve already paid, thank you, and please ignore this.\n\nThank you,\n{business}", [
                ...$vars, '{due_short}' => $doc->due_date?->format('M j, Y') ?? 'recently',
            ]),
        ];
    }
}
