<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::updateOrCreate(
            ['username' => 'test'],
            [
                'email' => 'test852@gmail.com',
                'is_active' => 1,
                'name' => 'Test Teknisi',
                'password' => Hash::make('123456789'),
                'is_teknisi' => 1,
                'role_id' => 0,
            ]
        );

        // Seed akun Admin IT mobile lokal (aman untuk local/testing saja)
        if (class_exists(MobileAdminSeeder::class)) {
            $this->call(MobileAdminSeeder::class);
        }

        // User::factory()->create([
        //     'name' => 'Test User',
        //     'email' => 'test@example.com',
        // ]);
    }
}
