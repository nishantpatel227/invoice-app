<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * `php artisan migrate --seed` gives a ready-to-explore demo:
     * demo@invoflow.test (owner) and sam@invoflow.test (accountant), password "password".
     */
    public function run(): void
    {
        $this->call(DemoSeeder::class);
    }
}
