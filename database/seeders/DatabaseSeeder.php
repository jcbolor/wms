<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database with local development data.
     *
     * The sign-in user gets UserFactory's default password.
     */
    public function run(): void
    {
        $customer = Customer::factory()->create([
            'code' => 'DEMO',
            'name' => 'Demo Customer',
        ]);

        User::factory()->for($customer)->create([
            'name' => 'Demo Admin',
            'email' => 'admin@warepro.test',
        ]);
    }
}
