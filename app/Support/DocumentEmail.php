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
        // The number, amount and date are in the box under the message, so the default doesn't repeat them (they still work)
        $message = $team?->email_message ?: "Hi {client},\n\nHere is your {type_lower}.\n\nThank you,\n{business}";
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

        $late = self::daysLate($doc);

        return [
            'to' => $doc->billToEmail(),
            'subject' => strtr($subject, $vars),
            'message' => strtr($message, $vars),
            'reminder_subject' => "Reminder: {$label} {$doc->invoice_number} is ".($late ? self::lateLabel($late) : ($doc->due_date ? 'due '.$doc->due_date->format('M j, Y') : 'waiting to be paid')),
            'reminder_message' => strtr("Hi {client},\n\nA friendly reminder that your {type_lower} {when}. If you’ve already paid, thank you, and please ignore this.\n\nThank you,\n{business}", [
                ...$vars, '{when}' => $late ? 'is past due' : 'is waiting to be paid',
            ]),
        ];
    }

    /** Whole days past the due date with something still owed; 0 when it isn't late. */
    public static function daysLate(Invoice $doc): int
    {
        $today = BusinessDay::today();

        return $doc::TYPE === 'invoice' && $doc->balance > 0 && $doc->due_date?->lt($today)
            ? (int) round(abs($doc->due_date->copy()->startOfDay()->diffInDays($today->toDateString())))
            : 0;
    }

    public static function lateLabel(int $days): string
    {
        return $days.' '.($days === 1 ? 'day' : 'days').' overdue';
    }

    /**
     * The message and its sign-off ("Thank you, Ana"), which goes at the very end, after the amount and the button.
     * Only a short last paragraph that opens like a sign-off is moved; anything else stays where it was written.
     *
     * @return array{0: string, 1: string}
     */
    public static function split(string $message): array
    {
        $parts = preg_split('/\n\s*\n/', trim(str_replace("\r\n", "\n", $message))) ?: [];
        $closes = fn (string $part) => mb_strlen($part) <= 90 && substr_count($part, "\n") <= 3
            && preg_match('/^(many thanks|thank you|thanks|(kind |best |warm )?regards|best( wishes)?|all the best|sincerely|yours|cheers|merci|cordialement|gracias|saludos)\b/iu', $part);
        // The name can be a paragraph of its own: "Kind regards," then "Ana"
        foreach ([1, 2] as $take) {
            $end = array_slice($parts, -$take);
            if (count($parts) > $take && $closes($end[0]) && ($take === 1 || (str_ends_with($end[0], ',') && mb_strlen($end[1]) <= 90))) {
                return [implode("\n\n", array_slice($parts, 0, -$take)), implode("\n\n", $end)];
            }
        }

        return [implode("\n\n", $parts), ''];
    }
}
