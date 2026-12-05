<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * A demo account with realistic clients and six months of invoices.
 * Sign in as demo@invoflow.test / password.  Run: php artisan db:seed --class=DemoSeeder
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
            // Start fresh: deleting the users removes their teams, invoices and clients
            User::whereIn('email', ['demo@invoflow.test', 'sam@invoflow.test'])->get()->each->delete();

            $user = User::create([
                'name' => 'Alex Martin Design',
                'email' => 'demo@invoflow.test',
                'password' => 'password',
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            // A teammate and a pending invitation, to show the team page
            $sam = User::create(['name' => 'Sam Rivera', 'email' => 'sam@invoflow.test', 'password' => 'password']);
            $sam->forceFill(['email_verified_at' => now()])->save();
            $team = $user->currentTeam;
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
                    $this->invoice($user, $clients->random(), $number++, $date, $due, $status);
                }
            }
        });
    }

    private function invoice(User $user, Client $client, int $number, $date, $due, string $status): void
    {
        $lines = collect(self::WORK)->shuffle()->take(mt_rand(1, 3));
        $subtotal = $lines->sum(fn ($l) => $l[1] * $l[2]);
        $tax = $client->currency === 'USD' ? 0 : ($client->billing_state === 'ON' ? 13 : 5);
        $total = round($subtotal * (1 + $tax / 100), 2);

        $invoice = Invoice::create([
            'user_id' => $user->id,
            'team_id' => $user->current_team_id,
            'client_id' => $client->id,
            'from_name' => $user->name,
            'invoice_number' => 'INV-'.str_pad((string) $number, 5, '0', STR_PAD_LEFT),
            'date' => $date->toDateString(),
            'due_date' => $due->toDateString(),
            'payment_terms' => 'Net '.(int) $date->diffInDays($due),
            'subtotal' => $subtotal,
            'tax_percent' => $tax,
            'discount' => 0,
            'shipping' => 0,
            'total' => $total,
            'currency' => $client->currency,
            'notes' => 'Thank you for your business!',
            'terms' => 'Payment by e-transfer to alex@example.com.',
            'status' => $status,
        ]);

        foreach ($lines as [$description, $quantity, $rate]) {
            $invoice->items()->create(['description' => $description, 'quantity' => $quantity, 'rate' => $rate, 'amount' => $quantity * $rate]);
        }
    }
}
