<?php

namespace Tests\Feature;

use App\Models\Assign_Komplain;
use App\Models\Permintaan_komplain;
use App\Models\User;
use App\Support\HelpdeskTicketRules;
use App\Support\MobileTokenManager;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HelpdeskV2RulesTest extends TestCase
{
    use DatabaseTransactions;

    private function makeTeknisi(string $suffix): User
    {
        return User::create([
            'name' => "Teknisi {$suffix}",
            'username' => "tek_{$suffix}_" . uniqid(),
            'email' => "tek_{$suffix}_" . uniqid() . '@rsab.local',
            'password' => Hash::make('secret123'),
            'role_id' => 1,
            'is_teknisi' => 1,
            'is_active' => 1,
        ]);
    }

    private function makePelapor(): User
    {
        return User::create([
            'name' => 'Pelapor Unit ' . uniqid(),
            'username' => 'unit_' . uniqid(),
            'email' => 'unit_' . uniqid() . '@rsab.local',
            'password' => Hash::make('secret123'),
            'role_id' => 0,
            'is_teknisi' => 0,
            'is_active' => 1,
        ]);
    }

    private function makeKomplain(string $ticketNo, ?Carbon $createdAt = null): Permintaan_komplain
    {
        $ticket = Permintaan_komplain::create([
            'ticket_no' => $ticketNo,
            'unit_kerja' => 'IGD',
            'permintaan' => 'Hardware',
            'pic' => 'Ns. Uji',
            'no_telepon' => '081234567890',
            'kerusakan' => 'Printer Macet',
            'keterangan' => 'Uji otomatis',
            'status_id' => 2,
        ]);

        if ($createdAt !== null) {
            \Illuminate\Support\Facades\DB::table('permintaan_komplains')
                ->where('id', $ticket->id)
                ->update(['created_at' => $createdAt]);
            $ticket->refresh();
        }

        return $ticket;
    }

    public function test_ticket_expires_at_exact_24_hours_and_blocks_actions(): void
    {
        $tech = $this->makeTeknisi('exp');
        $token = MobileTokenManager::issue($tech)['token'];

        $activeTicket = $this->makeKomplain('TEST23H' . rand(100, 999), Carbon::now()->subHours(23)->subMinutes(59));
        $activeEval = HelpdeskTicketRules::evaluateAndEnforceExpiration($activeTicket, true);
        $this->assertFalse($activeEval['is_expired']);
        $this->assertGreaterThan(0, $activeEval['remaining_seconds']);

        $expiredTicket = $this->makeKomplain('TEST24H' . rand(100, 999), Carbon::now()->subHours(24));
        Assign_Komplain::create([
            'permintaan_id' => $expiredTicket->id,
            'user_id' => $tech->id,
            'status' => 1,
            'proses_at' => Carbon::now()->subHours(23),
            'is_end' => 0,
        ]);

        $res = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/v1/admin/komplain/{$expiredTicket->ticket_no}/complete");

        $res->assertStatus(422);
        $this->assertEquals(6, (int) $expiredTicket->fresh()->status_id);
    }

    public function test_only_assigned_technician_can_complete_and_pending_note_required(): void
    {
        $assigned = $this->makeTeknisi('assigned');
        $other = $this->makeTeknisi('other');
        $assignedToken = MobileTokenManager::issue($assigned)['token'];
        $otherToken = MobileTokenManager::issue($other)['token'];

        $ticket = $this->makeKomplain('TESTCMP' . rand(100, 999));
        Assign_Komplain::create([
            'permintaan_id' => $ticket->id,
            'user_id' => $assigned->id,
            'status' => 1,
            'proses_at' => Carbon::now(),
            'is_end' => 0,
        ]);

        // Teknisi non-assign ditolak 403
        $this->withHeader('Authorization', "Bearer {$otherToken}")
            ->postJson("/api/v1/admin/komplain/{$ticket->ticket_no}/complete")
            ->assertStatus(403);

        // Catatan Pending kosong -> 422
        $this->withHeader('Authorization', "Bearer {$assignedToken}")
            ->postJson("/api/v1/admin/komplain/{$ticket->ticket_no}/pending-note", ['catatan' => ''])
            ->assertStatus(422);

        // Catatan Pending valid -> 200, status = 3 (Pending)
        $this->withHeader('Authorization', "Bearer {$assignedToken}")
            ->postJson("/api/v1/admin/komplain/{$ticket->ticket_no}/pending-note", [
                'catatan' => 'Menunggu penggantian kabel LAN dari gudang',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 3);

        // Teknisi ter-assign menekan Selesai -> status = 4 (Selesai / display Menunggu Rating), is_end = 1
        $this->withHeader('Authorization', "Bearer {$assignedToken}")
            ->postJson("/api/v1/admin/komplain/{$ticket->ticket_no}/complete")
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 4)
            ->assertJsonPath('data.display_status', 'Menunggu Rating')
            ->assertJsonPath('data.can_review', true);

        $assign = Assign_Komplain::where('permintaan_id', $ticket->id)->where('user_id', $assigned->id)->firstOrFail();
        $this->assertSame(1, (int) $assign->is_end);
        $this->assertNotNull($assign->selesai_at);
    }

    public function test_on_duty_qr_and_user_profile_persistence(): void
    {
        $tech = $this->makeTeknisi('duty');
        $techToken = MobileTokenManager::issue($tech)['token'];
        $pelapor = $this->makePelapor();
        $pelaporToken = MobileTokenManager::issue($pelapor)['token'];

        $this->withHeader('Authorization', "Bearer {$techToken}")
            ->postJson('/api/v1/admin/on-duty', ['is_on_duty' => true])
            ->assertStatus(200)
            ->assertJsonPath('data.qr.primary_officer.name', $tech->name);

        $qrRes = $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->getJson('/api/v1/qr/on-duty')
            ->assertStatus(200)
            ->assertJsonPath('data.primary_officer.id', $tech->id);

        $this->assertArrayNotHasKey('pelapor', $qrRes->json('data'));
        $payload = json_decode($qrRes->json('data.qr_payload'), true);
        $this->assertEquals('rsab_it_duty', $payload['type']);

        // Pelapor baru belum mengisi profil -> profile_completed = false
        $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->getJson('/api/v1/profile')
            ->assertStatus(200)
            ->assertJsonPath('data.profile_completed', false);

        // Update profil lengkap -> tersimpan persisten dan tetap ada saat dibuka ulang
        $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->putJson('/api/v1/profile', [
                'name' => 'Ns. Rina Updated',
                'jenis_pelapor' => 'Internal',
                'unit_kerja' => 'Instalasi Farmasi',
                'ruangan' => 'Ruang Teratai Lt. 3',
                'no_telepon' => '081234567890',
                'extension' => '1204',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Ns. Rina Updated')
            ->assertJsonPath('data.unit_kerja', 'Instalasi Farmasi')
            ->assertJsonPath('data.ruangan', 'Ruang Teratai Lt. 3')
            ->assertJsonPath('data.no_telepon', '081234567890')
            ->assertJsonPath('data.extension', '1204')
            ->assertJsonPath('data.profile_completed', true);

        // Buka ulang GET /api/v1/profile dan /api/v1/me -> semua data diri tetap persisten
        $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->getJson('/api/v1/profile')
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Ns. Rina Updated')
            ->assertJsonPath('data.unit_kerja', 'Instalasi Farmasi')
            ->assertJsonPath('data.ruangan', 'Ruang Teratai Lt. 3')
            ->assertJsonPath('data.no_telepon', '081234567890')
            ->assertJsonPath('data.extension', '1204')
            ->assertJsonPath('data.profile_completed', true);

        $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->getJson('/api/v1/me')
            ->assertStatus(200)
            ->assertJsonPath('data.profile.unit_kerja', 'Instalasi Farmasi')
            ->assertJsonPath('data.profile.no_telepon', '081234567890')
            ->assertJsonPath('data.profile.profile_completed', true);
    }

    public function test_register_unit_account_forces_non_admin_and_keeps_pelapor_out_of_qr(): void
    {
        $tech = $this->makeTeknisi('qrtech');
        $tech->update(['is_on_duty' => true, 'on_duty_since' => Carbon::now()]);

        $uname = 'unit_reg_' . uniqid();
        $res = $this->postJson('/api/v1/register', [
            'name' => 'Apt. Maya',
            'username' => $uname,
            'email' => "{$uname}@rsab.local",
            'password' => 'rahasia123',
            'jenis_pelapor' => 'Internal',
            'unit_kerja' => 'Instalasi Farmasi',
            'ruangan' => 'Depo Farmasi',
            'no_telepon' => '081299998888',
            'extension' => '210',
            'role_id' => 1,
            'is_teknisi' => 1,
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('data.is_admin', false)
            ->assertJsonPath('data.is_teknisi', 0)
            ->assertJsonPath('data.profile.unit_kerja', 'Instalasi Farmasi')
            ->assertJsonPath('data.profile.ruangan', 'Depo Farmasi')
            ->assertJsonPath('data.profile.no_telepon', '081299998888')
            ->assertJsonPath('data.profile.extension', '210')
            ->assertJsonPath('data.profile.profile_completed', true)
            ->assertJsonPath('data.qr.primary_officer.name', $tech->name);
        $this->assertArrayNotHasKey('pelapor', $res->json('data.qr'));

        // Pastikan profil hasil registrasi tetap ada saat dipanggil lewat /api/v1/profile
        $regToken = (string) $res->json('data.token');
        $this->withHeader('Authorization', "Bearer {$regToken}")
            ->getJson('/api/v1/profile')
            ->assertStatus(200)
            ->assertJsonPath('data.unit_kerja', 'Instalasi Farmasi')
            ->assertJsonPath('data.no_telepon', '081299998888')
            ->assertJsonPath('data.profile_completed', true);
    }
}
