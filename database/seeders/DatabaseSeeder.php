<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Creates the first account. Set DEMO_PASSWORD before seeding anywhere other than a laptop.
     */
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => env('DEMO_EMAIL', 'demo@ledgerlens.test')],
            ['name' => 'Demo Accountant', 'password' => env('DEMO_PASSWORD', 'password')],
        );
    }
}
