<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * `php artisan migrate --seed` gives a ready-to-explore demo:
     * demo@involeaf.test (owner) and sam@involeaf.test (accountant), password "password".
     */
    public function run(): void
    {
        $this->call(DemoSeeder::class);
    }
}
