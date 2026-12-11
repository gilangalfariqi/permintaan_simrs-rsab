<?php

namespace Tests\Feature;

use App\Models\Permintaan_komplain;
use App\Models\User;
use App\Support\MobileTokenManager;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HelpdeskAdminReliabilityTest extends TestCase
{
    use DatabaseTransactions;

    private function authHeader(User $user): array
    {
        $issued = MobileTokenManager::issue($user);
        return ['Authorization' => 'Bearer ' . $issued['token']];
    }

    public function test_admin_can_export_monthly_csv_and_non_admin_is_blocked(): void
    {
        $admin = User::where('role_id', '>', 0)->firstOrFail();
        $pelapor = User::where('role_id', 0)->where('is_teknisi', 0)->first()
            ?? User::factory()->create(['role_id' => 0, 'is_teknisi' => 0]);
        $bulan = Carbon::now()->format('Y-m');

        // Pelapor (non-staf) diblokir 403; staf Admin/Teknisi selaras Web RSAB diizinkan.
        $this->withHeaders($this->authHeader($pelapor))
            ->getJson("/api/v1/admin/reports/export?bulan={$bulan}")
            ->assertStatus(403);

        $res = $this->withHeaders($this->authHeader($admin))
            ->getJson("/api/v1/admin/reports/export?bulan={$bulan}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.bulan', $bulan);

        $csv = (string) $res->json('data.csv_content');
        $this->assertStringContainsString('No Tiket,Tanggal,Unit Kerja', $csv);
    }

    public function test_admin_sla_alerts_detects_tickets_under_4_hours(): void
    {
        $admin = User::where('role_id', '>', 0)->firstOrFail();

        $urgent = Permintaan_komplain::create([
            'ticket_no' => 'K99SLA001',
            'unit_kerja' => 'IGD',
            'permintaan' => 'Komplain',
            'pic' => 'Dr. Urgent',
            'kerusakan' => 'PC IGD Hang',
            'keterangan' => 'Urgent SLA test',
            'no_telepon' => '081234567890',
            'status_id' => 1,
            'expires_at' => Carbon::now()->addMinutes(45),
        ]);
        \Illuminate\Support\Facades\DB::table('permintaan_komplains')
            ->where('id', $urgent->id)
            ->update(['created_at' => Carbon::now()->subHours(23)->subMinutes(15)]);

        $res = $this->withHeaders($this->authHeader($admin))
            ->getJson('/api/v1/admin/sla-alerts?threshold_minutes=240')
            ->assertOk()
            ->assertJsonPath('success', true);

        $tickets = collect($res->json('data.items'))->pluck('ticket_no')->all();
        $this->assertContains($urgent->ticket_no, $tickets);
        $this->assertGreaterThanOrEqual(1, (int) $res->json('data.critical_count'));
    }

    public function test_admin_can_view_teknisi_shift_and_announcements_graceful_fallback(): void
    {
        $admin = User::where('role_id', '>', 0)->firstOrFail();
        $pelapor = User::where('role_id', 0)->where('is_teknisi', 0)->first()
            ?? User::factory()->create(['role_id' => 0, 'is_teknisi' => 0]);

        $this->withHeaders($this->authHeader($admin))
            ->getJson('/api/v1/admin/teknisi-shift')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['on_duty_count', 'total_teknisi', 'items']]);

        // Tabel helpdesk_announcements telah di-drop agar skema 100% selaras gitea/main;
        // endpoint tetap merespons 200 [] secara aman (pengumuman memakai Firestore).
        $this->withHeaders($this->authHeader($pelapor))
            ->getJson('/api/v1/announcements/active')
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    public function test_admin_can_view_audit_logs_and_reset_user_password(): void
    {
        $admin = User::where('role_id', '>', 0)->firstOrFail();
        $target = User::where('is_teknisi', 1)->where('role_id', 0)->firstOrFail();

        $this->withHeaders($this->authHeader($admin))
            ->getJson('/api/v1/admin/audit-logs?limit=20')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->withHeaders($this->authHeader($admin))
            ->postJson("/api/v1/admin/users/{$target->id}/reset-password", [
                'new_password' => 'RsabBaru2026!',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $target->refresh();
        $this->assertTrue(Hash::check('RsabBaru2026!', $target->password));
    }

    public function test_password_reset_revokes_existing_user_tokens_immediately(): void
    {
        $admin = User::where('role_id', '>', 0)->firstOrFail();
        $target = User::where('is_teknisi', 1)->where('role_id', 0)->firstOrFail();

        $oldHeader = $this->authHeader($target);
        $this->withHeaders($oldHeader)->getJson('/api/v1/me')->assertOk();

        // Reset password oleh Admin harus langsung mencabut token lama
        $this->withHeaders($this->authHeader($admin))
            ->postJson("/api/v1/admin/users/{$target->id}/reset-password", [
                'new_password' => 'ResetAman2026!',
            ])
            ->assertOk();

        $this->withHeaders($oldHeader)->getJson('/api/v1/me')->assertStatus(401);

        // Token baru setelah reset tetap valid
        $newHeader = $this->authHeader($target);
        $this->withHeaders($newHeader)->getJson('/api/v1/me')->assertOk();
    }

    public function test_csv_export_neutralizes_formula_injection_and_admin_users_supports_filters(): void
    {
        $admin = User::where('role_id', '>', 0)->firstOrFail();
        $bulan = Carbon::now()->format('Y-m');

        Permintaan_komplain::create([
            'ticket_no' => 'K99CSV001',
            'unit_kerja' => 'Farmasi',
            'permintaan' => 'Komplain',
            'pic' => '=HYPERLINK("http://evil")',
            'kerusakan' => '+SUM(A1:A2)',
            'keterangan' => 'Uji sanitasi CSV formula',
            'no_telepon' => '081234567899',
            'status_id' => 1,
        ]);

        $res = $this->withHeaders($this->authHeader($admin))
            ->getJson("/api/v1/admin/reports/export?bulan={$bulan}")
            ->assertOk();

        $csv = (string) $res->json('data.csv_content');
        $this->assertStringContainsString("'=HYPERLINK(", $csv);
        $this->assertStringContainsString("'+SUM(A1:A2)", $csv);

        $usersRes = $this->withHeaders($this->authHeader($admin))
            ->getJson('/api/v1/admin/users?role=teknisi&limit=5')
            ->assertOk()
            ->assertJsonPath('success', true);

        foreach ($usersRes->json('data') as $u) {
            $this->assertSame(1, (int) $u['is_teknisi']);
            $this->assertSame(0, (int) ($u['role_id'] ?? 0));
        }
    }
}
