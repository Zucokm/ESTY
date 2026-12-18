<?php

use Illuminate\Database\Migrations\Migration;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $defaultPassword = env('ADMIN_DEFAULT_PASSWORD');
        if (empty($defaultPassword)) {
            return;
        }

        User::firstOrCreate(
            ['email' => 'admin@shop.com'],
            [
                'name' => 'ESTY Admin',
                'password' => Hash::make($defaultPassword),
                'role' => 'admin',
                'email_verified_at' => now(),
            ]
        );

        User::firstOrCreate(
            ['email' => 'admin@gmail.com'],
            [
                'name' => 'ESTY Admin',
                'password' => Hash::make($defaultPassword),
                'role' => 'admin',
                'email_verified_at' => now(),
            ]
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
    }
};
