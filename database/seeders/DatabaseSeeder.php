<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Create / Update Admin accounts
        User::updateOrCreate(
            ['email' => 'admin@shop.com'],
            [
                'name' => 'ESTY Admin',
                'password' => Hash::make('admin123'),
                'role' => 'admin',
                'email_verified_at' => now(),
            ]
        );

        User::updateOrCreate(
            ['email' => 'admin@gmail.com'],
            [
                'name' => 'ESTY Admin',
                'password' => Hash::make('admin123'),
                'role' => 'admin',
                'email_verified_at' => now(),
            ]
        );

        // 2. Create / Update Demo Customer account
        User::firstOrCreate(
            ['email' => 'customer@shop.com'],
            [
                'name' => 'John Customer',
                'password' => Hash::make('password'),
                'role' => 'customer',
                'email_verified_at' => now(),
            ]
        );

        if (User::where('role', 'customer')->count() < 6) {
            User::factory(5)->create([
                'role' => 'customer',
            ]);
        }

        // 3. Seed Demo Catalog & Homepage Content
        $this->call([
            ProductSeeder::class,
            HomepageSeeder::class,
        ]);
    }
}
