<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Client;
use App\Models\Estimate;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Team;
use Illuminate\Support\Collection;

/** Turns history entries into sentences: "Sam marked INV-00031 paid". */
class ActivityPresenter
{
    private const LABELS = [
        'invoice_number' => 'Number', 'total' => 'Total', 'client_id' => 'Client', 'date' => 'Issued',
        'due_date' => 'Due', 'currency' => 'Currency', 'name' => 'Name', 'company_name' => 'Company',
        'email' => 'Email', 'is_active' => 'Active', 'vendor' => 'Vendor', 'amount' => 'Amount',
    ];

    /** Events whose description is already the sentence ("emailed INV-00031 to sam@…"). */
    private const SENTENCES = ['payment', 'emailed', 'reminded', 'viewed', 'accepted', 'declined', 'converted', 'recurring', 'billed'];

    /** @param  Collection<int, Activity>  $activities */
    public static function many(Collection $activities, ?int $viewerId = null): array
    {
        // Client names for "Client: A → B", in one query
        $clientIds = $activities->flatMap(fn ($a) => [
            data_get($a->properties, 'attributes.client_id'), data_get($a->properties, 'old.client_id'),
        ])->filter()->unique();
        $clients = $clientIds->isEmpty() ? collect() : Client::withTrashed()->whereIn('id', $clientIds)->pluck('name', 'id');

        return $activities->map(fn ($a) => self::one($a, $viewerId, $clients))->all();
    }

    private static function one(Activity $a, ?int $viewerId, Collection $clients): array
    {
        $subject = $a->subject;
        $attrs = (array) data_get($a->properties, 'attributes', []);
        $old = (array) data_get($a->properties, 'old', []);
        $vendor = $subject instanceof Expense ? $subject->vendor : ($a->log_name === 'expense' ? ($attrs['vendor'] ?? null) : null);
        $name = match (true) {
            $subject instanceof Invoice => $subject->invoice_number,
            $subject instanceof Client => $subject->name,
            $subject instanceof Team => $subject->name,
            $a->log_name === 'expense' => $vendor ? "the {$vendor} expense" : 'an expense',
            default => $attrs['invoice_number'] ?? $attrs['name'] ?? 'something',
        };

        [$text, $kind] = match (true) {
            $a->log_name === 'team' => [$a->description, 'team'],
            // Written as a full phrase when logged: payments, emails, client views and replies, recurring
            in_array($a->event, self::SENTENCES, true) => [$a->description, $a->event],
            $a->description === 'edited the draft' => ["edited the draft of {$name}", 'updated'],
            $a->event === 'created' && $a->log_name === 'client' => ["added client {$name}", 'created'],
            $a->event === 'created' && $a->log_name === 'expense' => [$vendor ? "added an expense from {$vendor}" : 'added an expense', 'created'],
            $a->event === 'created' => ["created {$name}", 'created'],
            $a->event === 'deleted' => ['moved '.($a->log_name === 'client' ? 'client ' : '')."{$name} to the trash", 'deleted'],
            $a->event === 'restored' => ["restored {$name}", 'restored'],
            $a->event === 'updated' && isset($attrs['status']) => ["marked {$name} {$attrs['status']}", 'status'],
            default => ["updated {$name}", 'updated'],
        };

        $changes = [];
        if ($a->event === 'updated') {
            foreach ($attrs as $key => $to) {
                if ($key === 'status' || ! array_key_exists($key, self::LABELS) || ($old[$key] ?? null) == $to) {
                    continue;
                }
                $from = $old[$key] ?? null;
                $changes[] = [
                    'label' => self::LABELS[$key],
                    'kind' => match ($key) {
                        'total', 'amount' => 'money', 'date', 'due_date' => 'date', default => 'text'
                    },
                    'from' => $key === 'client_id' ? ($clients[$from] ?? null) : $from,
                    'to' => $key === 'client_id' ? ($clients[$to] ?? null) : $to,
                    'currency' => $attrs['currency'] ?? ($subject instanceof Invoice ? $subject->currency : null),
                ];
            }
        }

        $link = match (true) {
            $subject instanceof Estimate && ! $subject->trashed() => route('estimates.show', $subject->id),
            $subject instanceof Invoice && ! $subject->trashed() => route('invoices.show', $subject->id),
            $subject instanceof Client && ! $subject->trashed() => route('clients.show', $subject->id),
            $subject instanceof Team => route('team.show'),
            $subject instanceof Expense && ! $subject->trashed() => route('expenses.index'),
            default => null,
        };

        return [
            'id' => $a->id,
            // Clients (portal, online payment) and the app itself (automatic reminders) aren't users
            'who' => $a->causer?->getAttribute('name') ?? data_get($a->properties, 'actor') ?? 'Someone',
            // "client" (portal, online payment) or "automatic" (reminders, recurring); null for people on the team
            'external' => $a->causer || data_get($a->properties, 'actor') === null ? null
                : (data_get($a->properties, 'actor') === config('app.name') ? 'automatic' : 'client'),
            'is_you' => $viewerId !== null && $a->causer_id === $viewerId,
            'text' => $text,
            'kind' => $kind,
            'type' => $a->log_name,
            'changes' => $changes,
            'link' => $link,
            'at' => $a->created_at->toIso8601String(),
        ];
    }
}
