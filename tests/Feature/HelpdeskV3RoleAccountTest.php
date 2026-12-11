<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MobileRoles;
use Database\Seeders\MobileAdminSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HelpdeskV3RoleAccountTest extends TestCase
{
    use DatabaseTransactions;

    public function test_seeded_mobile_admin_is_admin_but_not_technician(): void
    {
        $this->artisan('db:seed', ['--class' => MobileAdminSeeder::class])
            ->assertSuccessful();

        $username = (string) env('MOBILE_ADMIN_USERNAME', 'admin.it');
        $admin = User::where('username', $username)->firstOrFail();

        $this->assertTrue(MobileRoles::isAdmin($admin));
        $this->assertFalse(MobileRoles::isTechnician($admin));
        $this->assertEquals(1, (int) $admin->is_active);
        $this->assertGreaterThan(0, (int) $admin->role_id);

        // Idempoten: seeder dijalankan ulang tidak menduplikasi akun.
        $this->artisan('db:seed', ['--class' => MobileAdminSeeder::class])
            ->assertSuccessful();
        $this->assertEquals(1, User::where('username', $username)->count());
    }

    public function test_login_response_separates_admin_technician_and_reporter(): void
    {
        $password = 'secret123';

        $admin = $this->makeUser('role_admin', 1, 0, $password);
        $technician = $this->makeUser('role_teknisi', 0, 1, $password);
        $reporter = $this->makeUser('role_pelapor', 0, 0, $password);

        $this->postJson('/api/v1/login', [
            'username' => $admin->username,
            'password' => $password,
        ])->assertStatus(200)
            ->assertJsonPath('data.is_admin', true)
            ->assertJsonPath('data.is_teknisi', 0);

        $this->postJson('/api/v1/login', [
            'username' => $technician->username,
            'password' => $password,
        ])->assertStatus(200)
            ->assertJsonPath('data.is_admin', false)
            ->assertJsonPath('data.is_teknisi', 1);

        $this->postJson('/api/v1/login', [
            'username' => $reporter->username,
            'password' => $password,
        ])->assertStatus(200)
            ->assertJsonPath('data.is_admin', false)
            ->assertJsonPath('data.is_teknisi', 0);
    }

    private function makeUser(
        string $username,
        int $roleId,
        int $isTeknisi,
        string $password,
    ): User {
        return User::create([
            'name' => ucfirst($username),
            'username' => $username,
            'email' => $username . '@rsab.local',
            'password' => Hash::make($password),
            'role_id' => $roleId,
            'is_teknisi' => $isTeknisi,
            'is_active' => 1,
        ]);
    }
}
