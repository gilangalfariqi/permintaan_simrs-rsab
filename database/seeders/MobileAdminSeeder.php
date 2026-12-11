<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class MobileAdminSeeder extends Seeder
{
    /**
     * Akun Admin IT untuk pengembangan lokal/pengujian mobile.
     *
     * Di produksi, admin memakai akun web RSAB yang sudah ada (role_id > 0);
     * seeder ini sengaja tidak berjalan di environment lain agar tidak
     * membuat akun dengan password default di server live.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $username = (string) env('MOBILE_ADMIN_USERNAME', 'admin.it');
        $password = (string) env('MOBILE_ADMIN_PASSWORD', 'Admin@12345');

        $admin = User::firstOrCreate(
            ['username' => $username],
            [
                'name' => 'Admin IT',
                'email' => env('MOBILE_ADMIN_EMAIL', 'admin.it@rsab.local'),
                'password' => Hash::make($password),
                'role_id' => 1,
                'is_teknisi' => 0,
                'is_active' => 1,
            ],
        );

        // Pastikan akun yang sudah ada tetap memenuhi syarat Admin IT mobile.
        if ((int) $admin->role_id <= 0 || (int) $admin->is_active !== 1) {
            $admin->forceFill([
                'role_id' => 1,
                'is_active' => 1,
                'is_teknisi' => 0,
            ])->save();
        }
    }
}
