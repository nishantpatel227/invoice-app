<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\RecurringProfile;
use App\Models\User;
use App\Services\RecurringRunner;
use App\Support\InvoiceTotals;
use App\Support\Money;
use App\Support\Taxes;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * A demo account with realistic clients and six months of invoices.
 * Sign in as demo@involeaf.test / password.  Run: php artisan db:seed --class=DemoSeeder
 * Running it again resets the demo account only.
 */
class DemoSeeder extends Seeder
{
    private const CLIENTS = [
        ['Harbour Dental', 'business', 'Halifax', 'NS', 'CAD', 'Dr. Priya Shah'],
        ['Maple & Co.', 'business', 'Toronto', 'ON', 'CAD', 'Jordan Lee'],
        ['Northwind Studio', 'business', 'Vancouver', 'BC', 'CAD', 'Sam Okafor'],
        ['Pine Ridge Inc.', 'business', 'Seattle', 'WA', 'USD', 'Morgan Diaz'],
        ['Lakeside Bakery', 'business', 'Kelowna', 'BC', 'CAD', 'Ana Ribeiro'],
        ['Cedar & Stone Architects', 'business', 'Calgary', 'AB', 'CAD', 'Chris Wong'],
        ['Élise Tremblay', 'individual', 'Montréal', 'QC', 'CAD', null],
        ['Blue Fern Yoga', 'business', 'Ottawa', 'ON', 'CAD', 'Riley Chen'],
    ];

    private const WORK = [
        ['Brand identity design', 1, 2400], ['Website design: homepage and 4 pages', 1, 3200],
        ['Monthly retainer', 1, 1500], ['Logo refresh', 1, 850], ['Photo editing', 12, 45],
        ['Social media templates', 8, 60], ['Consulting call', 2, 150], ['Print layout: brochure', 1, 640],
        ['Design hours', 10, 95], ['Packaging mock-ups', 3, 220],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            // The generated invoices shouldn't each show up as history; history() adds a realistic few
            activity()->disableLogging();

            // Start fresh: deleting the users removes their teams, invoices and clients
            User::whereIn('email', ['demo@involeaf.test', 'sam@involeaf.test'])->get()->each->delete();

            $user = User::create([
                'name' => 'Alex Martin Design',
                'email' => 'demo@involeaf.test',
                'password' => 'password',
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            // A teammate and a pending invitation, to show the team page
            $sam = User::create(['name' => 'Sam Rivera', 'email' => 'sam@involeaf.test', 'password' => 'password']);
            $sam->forceFill(['email_verified_at' => now()])->save();
            $team = $user->currentTeam;
            $team->update([
                'business_email' => 'hello@alexmartin.design', 'phone' => '416-555-0142', 'website' => 'alexmartin.design',
                'address_line1' => '220 King Street West', 'address_line2' => 'Suite 410', 'city' => 'Toronto', 'province' => 'ON',
                'postal_code' => 'M5H 1K4', 'country' => 'Canada', 'tax_number' => '784512369 RT0001',
                'default_terms_days' => 14, 'default_terms' => 'Payment by Interac e-Transfer to hello@alexmartin.design.',
                'reminders_enabled' => true, 'reminder_days' => [3, 10, 30],
                // The demo shows every feature, so it's on the paid plan rather than a trial that runs out
                'plan' => 'paid', 'trial_ends_at' => null,
            ]);
            foreach ([
                ['Design hours', 'Design work, billed by the hour', 95, 'hour'], ['Monthly retainer', 'Up to 16 hours of design a month', 1500, 'month'],
                ['Logo refresh', null, 850, 'project'], ['Consulting call', '60-minute video call', 150, 'hour'],
                ['Photo editing', 'Colour correction and retouching', 45, 'item'], ['Website design', 'Homepage and up to 4 pages', 3200, 'project'],
            ] as [$name, $desc, $price, $unit]) {
                Product::create(['team_id' => $team->id, 'name' => $name, 'description' => $desc, 'unit_price' => $price, 'unit' => $unit]);
            }
            $team->users()->attach($sam, ['role' => 'accountant']);
            $sam->switchTeam($team);
            $team->invitations()->create(['email' => 'priya@example.com', 'role' => 'viewer']);

            $clients = collect(self::CLIENTS)->map(fn ($c, $i) => Client::create([
                'user_id' => $user->id,
                'team_id' => $team->id,
                'type' => $c[1],
                'name' => $c[0],
                'company_name' => $c[1] === 'business' ? $c[0] : null,
                'contact_person' => $c[5],
                'email' => 'billing'.($i + 1).'@example.com',
                'billing_address_line1' => (100 + $i * 37).' Main Street',
                'billing_city' => $c[2],
                'billing_state' => $c[3],
                'billing_postal_code' => $c[4] === 'USD' ? '98101' : 'A1B 2C3',
                'billing_country' => $c[4] === 'USD' ? 'United States' : 'Canada',
                'currency' => $c[4],
                'receive_email' => true,
                'is_active' => true,
            ]));

            mt_srand(42);
            $number = 1;
            for ($monthsAgo = 6; $monthsAgo >= 0; $monthsAgo--) {
                $perMonth = $monthsAgo === 0 ? 3 : mt_rand(4, 6);
                for ($n = 0; $n < $perMonth; $n++) {
                    $date = today()->subMonths($monthsAgo)->startOfMonth()->addDays(mt_rand(0, 25));
                    if ($date->isFuture()) {
                        $date = today()->subDays(mt_rand(0, 3));
                    }
                    $due = $date->copy()->addDays([7, 14, 14, 30][mt_rand(0, 3)]);
                    $status = match (true) {
                        $monthsAgo >= 3 => 'paid',
                        $monthsAgo >= 1 => mt_rand(1, 10) <= 7 ? 'paid' : 'sent',
                        default => ['draft', 'sent', 'sent'][$n % 3],
                    };
                    $invoice = $this->invoice($user, $clients->random(), $number++, $date, $due, $status);
                    if ($status === 'paid') {
                        $this->pay($invoice, $invoice->total, $date->copy()->addDays(mt_rand(2, 20))->min(today()));
                    } elseif ($status === 'sent' && $monthsAgo >= 1) {
                        $invoice->forceFill(['viewed_at' => $date->copy()->addDay()])->saveQuietly();
                    }
                }
            }

            // One partly paid, one paid online
            $open = Invoice::where('team_id', $team->id)->where('status', 'sent')->orderBy('date')->get();
            if ($partial = $open->first()) {
                $this->pay($partial, round($partial->total * 0.4, 2), $partial->date->copy()->addDays(5), 'cheque', 'Cheque #1043');
            }
            $this->estimates($user, $clients, $number);
            $this->recurring($user, $clients->firstWhere('name', 'Maple & Co.'), $number + 10);

            activity()->enableLogging();
            $this->history($user, $sam);
        });
    }

    /** A believable recent history, sign-ins and one invoice in the trash, so those pages aren't empty. */
    private function history(User $user, User $sam): void
    {
        $invoices = Invoice::where('team_id', $user->current_team_id)->whereNull('recurring_profile_id')->whereNull('estimate_id')->orderByDesc('id')->get();
        $at = fn (string $ago) => now()->sub($ago);
        $log = function (User $who, $subject, string $event, string $ago, array $props = [], ?string $description = null) use ($at) {
            $entry = activity($subject instanceof Invoice ? 'invoice' : ($subject instanceof Client ? 'client' : 'team'))
                ->performedOn($subject)->causedBy($who)->event($event)->withProperties($props)
                ->tap(fn ($a) => $a->forceFill(['team_id' => $who->current_team_id, 'created_at' => $at($ago), 'updated_at' => $at($ago)]))
                ->log($description ?? $event);
        };

        [$newest, $second, $third, $fourth] = [$invoices[0], $invoices[1], $invoices[2], $invoices[3]];
        $team = $user->currentTeam;

        $log($user, $team, 'created', '20 days', [], 'invited sam@involeaf.test as an accountant');
        $log($sam, $team, 'created', '19 days', [], 'joined as an accountant');
        $log($user, $fourth, 'updated', '3 days', ['attributes' => ['status' => 'paid'], 'old' => ['status' => 'sent']]);
        $log($sam, $third, 'updated', '2 days', ['attributes' => ['due_date' => $third->due_date->addDays(7)->toDateString(), 'total' => $third->total], 'old' => ['due_date' => $third->due_date->toDateString(), 'total' => round($third->total - 120, 2)]]);
        $log($user, $second, 'created', '1 day', ['attributes' => ['invoice_number' => $second->invoice_number, 'status' => 'draft']]);
        $log($user, $second, 'updated', '23 hours', ['attributes' => ['status' => 'sent'], 'old' => ['status' => 'draft']]);
        $log($user, $second, 'emailed', '23 hours', ['to' => $second->client?->email], "emailed {$second->invoice_number} to {$second->client?->email}");
        activity('invoice')->performedOn($second)->event('viewed')->withProperties(['actor' => $second->client?->name])
            ->tap(fn ($a) => $a->forceFill(['team_id' => $user->current_team_id, 'created_at' => $at('20 hours'), 'updated_at' => $at('20 hours')]))
            ->log("viewed {$second->invoice_number}");
        $second->forceFill(['viewed_at' => $at('20 hours')])->saveQuietly();
        if ($partial = Invoice::where('team_id', $user->current_team_id)->where('status', 'sent')->where('amount_paid', '>', 0)->first()) {
            $log($sam, $partial, 'payment', '6 hours', [], 'recorded a payment of '.Money::format($partial->amount_paid, $partial->currency).' on '.$partial->invoice_number);
        }
        $log($sam, $newest, 'created', '5 hours', ['attributes' => ['invoice_number' => $newest->invoice_number, 'status' => 'draft']]);
        $log($sam, $newest, 'updated', '4 hours', [], 'edited the draft');
        $log($user, $team, 'created', '2 hours', [], 'invited priya@example.com as a viewer');

        // One mistake, waiting in the trash
        $oops = activity()->withoutLogs(fn () => $this->invoice($user, Client::where('team_id', $team->id)->first(), (int) substr(Invoice::nextNumberFor($team->id), 4), today()->subDays(2), today()->addDays(12), 'draft'));
        activity()->withoutLogs(fn () => $oops->delete());
        $log($user, $oops, 'deleted', '50 minutes');
        Invoice::withTrashed()->whereKey($oops->id)->update(['deleted_at' => now()->subMinutes(50)]);

        // Sign-ins: this laptop, a phone, and a failed attempt
        $mac = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
        $iphone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';
        $windows = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36 Edg/130.0';
        foreach ([
            ['signed_in', 'password', $mac, '203.0.113.24', '6 days'],
            ['failed', 'password', $windows, '198.51.100.7', '2 days'],
            ['failed', 'password', $windows, '198.51.100.7', '2 days'],
            ['signed_in', 'passkey', $iphone, '203.0.113.81', '1 day'],
        ] as [$event, $method, $ua, $ip, $ago]) {
            $e = $user->loginEvents()->create(['email' => $user->email, 'event' => $event, 'method' => $method, 'user_agent' => $ua, 'ip_address' => $ip]);
            $e->forceFill(['created_at' => $at($ago)])->save();
        }
        $user->devices()->create(['device_id' => 'demo-iphone', 'user_agent' => $iphone, 'ip_address' => '203.0.113.81', 'last_active_at' => $at('3 hours')]);
    }

    private function invoice(User $user, Client $client, int $number, $date, $due, string $status, string $class = Invoice::class): Invoice
    {
        $tax = Taxes::defaultFor($client->billing_state, $client->billing_country, 'none');
        $items = collect(self::WORK)->shuffle()->take(mt_rand(1, 3))
            ->map(fn ($l) => ['description' => $l[0], 'quantity' => $l[1], 'rate' => $l[2], 'tax_code' => $tax])->values()->all();
        $totals = InvoiceTotals::calculate($items, 0, 0);
        $isEstimate = $class === Estimate::class;

        $doc = $class::create([
            'user_id' => $user->id,
            'team_id' => $user->current_team_id,
            'client_id' => $client->id,
            'from_name' => $user->currentTeam->name,
            'invoice_number' => ($isEstimate ? 'EST-' : 'INV-').str_pad((string) $number, 5, '0', STR_PAD_LEFT),
            'date' => $date->toDateString(),
            'due_date' => $isEstimate ? null : $due->toDateString(),
            'valid_until' => $isEstimate ? $due->toDateString() : null,
            'payment_terms' => $isEstimate ? null : 'Net '.(int) $date->diffInDays($due),
            'subtotal' => $totals['subtotal'],
            'tax_percent' => 0,
            'tax_total' => $totals['tax_total'],
            'tax_breakdown' => $totals['taxes'],
            'discount' => 0,
            'shipping' => 0,
            'total' => $totals['total'],
            'currency' => $client->currency,
            'notes' => 'Thank you for your business!',
            'terms' => 'Payment by Interac e-Transfer to hello@alexmartin.design.',
            'status' => $status === 'paid' ? 'sent' : $status, // payments mark it paid
            'sent_at' => $status === 'draft' ? null : $date,
        ]);

        foreach ($items as $n => $item) {
            $doc->items()->create([...$item, 'amount' => $totals['lines'][$n]]);
        }

        return $doc;
    }

    private function pay(Invoice $invoice, float $amount, $on, string $method = 'etransfer', ?string $reference = null): void
    {
        Payment::create([
            'team_id' => $invoice->team_id, 'invoice_id' => $invoice->id, 'user_id' => $invoice->user_id,
            'amount' => $amount, 'paid_at' => $on->toDateString(), 'method' => $method, 'reference' => $reference,
        ]);
        $invoice->refresh();
        if ($invoice->status === 'paid') {
            $invoice->forceFill(['paid_at' => $on])->saveQuietly();
        }
    }

    /** A quote in each state, one already turned into an invoice. */
    private function estimates(User $user, $clients, int $number): void
    {
        $n = 1;
        foreach ([
            ['Blue Fern Yoga', 'sent', 3, true], ['Cedar & Stone Architects', 'draft', 1, false],
            ['Northwind Studio', 'accepted', 20, true], ['Lakeside Bakery', 'declined', 40, true],
        ] as [$name, $status, $daysAgo, $viewed]) {
            $date = today()->subDays($daysAgo);
            $estimate = $this->invoice($user, $clients->firstWhere('name', $name), $n++, $date, $date->copy()->addDays(30), $status, Estimate::class);
            if ($viewed) {
                $estimate->forceFill(['viewed_at' => $date->copy()->addDay()])->saveQuietly();
            }
            if ($status === 'accepted') {
                $invoice = $this->invoice($user, $estimate->client, $number + 5, $date->copy()->addDays(2), $date->copy()->addDays(16), 'paid');
                $invoice->items()->delete();
                foreach ($estimate->items as $item) {
                    $invoice->items()->create($item->only('description', 'quantity', 'rate', 'amount', 'tax_code'));
                }
                $invoice->forceFill(['estimate_id' => $estimate->id, ...$estimate->only('subtotal', 'tax_total', 'tax_breakdown', 'total')])->saveQuietly();
                $this->pay($invoice, $invoice->total, $date->copy()->addDays(9));
                $estimate->forceFill(['converted_invoice_id' => $invoice->id])->saveQuietly();
            }
        }
    }

    /** A monthly retainer, made from its latest invoice. */
    private function recurring(User $user, Client $client, int $number): void
    {
        $date = today()->subMonthNoOverflow()->startOfMonth();
        $invoice = $this->invoice($user, $client, $number, $date, $date->copy()->addDays(14), 'paid');
        $invoice->items()->delete();
        $invoice->items()->create(['description' => 'Monthly retainer', 'quantity' => 1, 'rate' => 1500, 'amount' => 1500, 'tax_code' => 'hst13']);
        $totals = InvoiceTotals::calculate([['quantity' => 1, 'rate' => 1500, 'tax_code' => 'hst13']], 0, 0);
        $invoice->forceFill(['subtotal' => $totals['subtotal'], 'tax_total' => $totals['tax_total'], 'tax_breakdown' => $totals['taxes'], 'total' => $totals['total']])->saveQuietly();
        $this->pay($invoice, $totals['total'], $date->copy()->addDays(6));

        $profile = RecurringProfile::create([
            'team_id' => $user->current_team_id, 'client_id' => $client->id, 'user_id' => $user->id, 'name' => 'Maple & Co. retainer',
            'template' => RecurringRunner::templateFrom($invoice->fresh()), 'frequency' => 'month',
            'next_run_on' => today()->addMonthNoOverflow()->startOfMonth(), 'auto_send' => true, 'is_active' => true, 'invoices_created' => 3,
            'last_invoice_id' => $invoice->id,
        ]);
        $invoice->forceFill(['recurring_profile_id' => $profile->id])->saveQuietly();
    }
}
