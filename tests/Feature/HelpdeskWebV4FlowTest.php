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

class HelpdeskWebV4FlowTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(int $roleId, int $isTeknisi, string $prefix): array
    {
        $suffix = uniqid();
        $user = User::create([
            'name' => "{$prefix} {$suffix}",
            'username' => strtolower($prefix) . "_{$suffix}",
            'email' => strtolower($prefix) . "_{$suffix}@rsab.test",
            'password' => Hash::make('Secret#123'),
            'role_id' => $roleId,
            'is_teknisi' => $isTeknisi,
            'is_active' => 1,
        ]);

        return [$user, MobileTokenManager::issue($user)['token']];
    }

    public function test_multi_technician_ditugaskan_mulai_proses_and_10min_rating_inheritance(): void
    {
        [$admin, $adminToken] = $this->makeUser(1, 0, 'AdminV4');
        [$techA, $tokenA] = $this->makeUser(0, 1, 'TeknisiA');
        [$techB, $tokenB] = $this->makeUser(0, 1, 'TeknisiB');
        [$pelapor, $pelaporToken] = $this->makeUser(0, 0, 'PelaporV4');

        // 1. Pelapor buat komplain (Open = 1)
        $created = $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->postJson('/api/v1/komplain', [
                'permintaan' => 'Jaringan',
                'no_telepon' => '081234567890',
                'kerusakan' => 'Switch lantai 4 down',
                'keterangan' => 'Tidak ada jaringan di poliklinik',
                'unit_kerja_internal' => 'Poliklinik Anak',
                'pic_internal' => $pelapor->name,
            ])
            ->assertStatus(201);
        $ticketNo = (string) $created->json('data.ticket_no');

        // 2. Admin melakukan Penugasan ke 2 teknisi -> status 8 (Ditugaskan), proses_at null untuk keduanya
        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson("/api/v1/admin/komplain/{$ticketNo}/tindak-lanjut", [
                'status_id' => 8,
                'teknisi_ids' => [$techA->id, $techB->id],
                'catatan' => 'Segera cek switch lantai 4',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 8);

        // Keduanya melihat tiket di tab `ditugaskan`
        $listA = $this->withHeader('Authorization', "Bearer {$tokenA}")
            ->getJson('/api/v1/komplain?tab=ditugaskan')
            ->assertStatus(200);
        $this->assertContains($ticketNo, array_column($listA->json('data'), 'ticket_no'));

        $listB = $this->withHeader('Authorization', "Bearer {$tokenB}")
            ->getJson('/api/v1/komplain?tab=ditugaskan')
            ->assertStatus(200);
        $this->assertContains($ticketNo, array_column($listB->json('data'), 'ticket_no'));

        // 3. Teknisi A klik Mulai Proses -> status tiket jadi 2 (Proses), namun B masih di tab Ditugaskan
        $this->withHeader('Authorization', "Bearer {$tokenA}")
            ->postJson("/api/v1/komplain/{$ticketNo}/mulai-proses")
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 2);

        $listBAfterAStart = $this->withHeader('Authorization', "Bearer {$tokenB}")
            ->getJson('/api/v1/komplain?tab=ditugaskan')
            ->assertStatus(200);
        $this->assertContains($ticketNo, array_column($listBAfterAStart->json('data'), 'ticket_no'));

        // 4. Teknisi B juga klik Mulai Proses
        $this->withHeader('Authorization', "Bearer {$tokenB}")
            ->postJson("/api/v1/komplain/{$ticketNo}/mulai-proses")
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 2);

        // 5. Teknisi A selesai dulu (is_end = 1, tiket jadi 4)
        $this->withHeader('Authorization', "Bearer {$tokenA}")
            ->postJson("/api/v1/admin/komplain/{$ticketNo}/complete", [
                'catatan' => 'Kabel uplink sudah diganti',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 4)
            ->assertJsonPath('data.can_review', true);

        // Bagi Teknisi B yang belum selesai (is_end = 0), tiket tampil sebagai "Belum ditutup"
        $statusForB = $this->withHeader('Authorization', "Bearer {$tokenB}")
            ->getJson("/api/v1/komplain/status/{$ticketNo}")
            ->assertStatus(200);
        $this->assertEquals('Belum ditutup', $statusForB->json('data.detail.display_status'));
        $this->assertTrue($statusForB->json('data.detail.can_finish_my_assignment'));

        // 6. Pelapor beri rating 5 (tersalin ke Teknisi A yang sudah is_end = 1)
        $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->postJson("/api/v1/komplain/{$ticketNo}/ulasan", [
                'rating' => 5,
                'ulasan_kategori' => 'Baik Sekali',
                'ulasan' => 'Cepat sekali',
            ])
            ->assertStatus(200);

        // 7. Teknisi B menyusul klik Selesai dalam <= 10 menit -> mewarisi rating & ulasan!
        $this->withHeader('Authorization', "Bearer {$tokenB}")
            ->postJson("/api/v1/admin/komplain/{$ticketNo}/complete", [
                'catatan' => 'Verifikasi koneksi PC selesai',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 4);

        $ticket = Permintaan_komplain::where('ticket_no', $ticketNo)->firstOrFail();
        $recA = Assign_Komplain::where('permintaan_id', $ticket->id)->where('user_id', $techA->id)->firstOrFail();
        $recB = Assign_Komplain::where('permintaan_id', $ticket->id)->where('user_id', $techB->id)->firstOrFail();

        $this->assertSame(1, (int) $recA->is_end);
        $this->assertSame(1, (int) $recB->is_end);
        $this->assertSame(5, (int) $recA->rating);
        $this->assertSame(5, (int) $recB->rating);
        $this->assertNotNull($recA->selesai_at);
        $this->assertNotNull($recB->selesai_at);
    }

    public function test_admin_tools_finish_backdate_and_kategori_filter(): void
    {
        [$admin, $adminToken] = $this->makeUser(1, 0, 'AdminTools');
        [$tech, $techToken] = $this->makeUser(0, 1, 'TekTools');
        [$pelapor, $pelaporToken] = $this->makeUser(0, 0, 'PelTools');

        $tHardware = Permintaan_komplain::create([
            'ticket_no' => 'V4HW' . rand(1000, 9999),
            'unit_kerja' => 'IGD',
            'permintaan' => 'Hardware',
            'pic' => $pelapor->name,
            'no_telepon' => '081234567890',
            'kerusakan' => 'Monitor mati',
            'keterangan' => 'Uji filter hardware',
            'status_id' => 2,
        ]);
        $assign = Assign_Komplain::create([
            'permintaan_id' => $tHardware->id,
            'user_id' => $tech->id,
            'status' => 1,
            'proses_at' => Carbon::now()->subHour(),
            'is_end' => 0,
        ]);

        $tSoftware = Permintaan_komplain::create([
            'ticket_no' => 'V4SW' . rand(1000, 9999),
            'unit_kerja' => 'IGD',
            'permintaan' => 'Software',
            'pic' => $pelapor->name,
            'no_telepon' => '081234567890',
            'kerusakan' => 'Office error',
            'keterangan' => 'Uji filter software',
            'status_id' => 1,
        ]);

        // Filter kategori pada list komplain & export CSV
        $hwOnly = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->getJson('/api/v1/komplain?kategori=Hardware')
            ->assertStatus(200);
        $hwNos = array_column($hwOnly->json('data'), 'ticket_no');
        $this->assertContains($tHardware->ticket_no, $hwNos);
        $this->assertNotContains($tSoftware->ticket_no, $hwNos);

        $exportRes = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->getJson('/api/v1/admin/reports/export?bulan=' . now()->format('Y-m') . '&kategori=Hardware')
            ->assertStatus(200)
            ->assertJsonPath('data.kategori', 'Hardware');
        $this->assertStringContainsString($tHardware->ticket_no, (string) $exportRes->json('data.csv_content'));
        $this->assertStringNotContainsString($tSoftware->ticket_no, (string) $exportRes->json('data.csv_content'));

        // Non-admin ditolak dari Tools Finish Backdate
        $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->getJson('/api/v1/admin/tools/unclosed-assignments')
            ->assertStatus(403);

        // Admin melihat penugasan yang belum ditutup (is_end = 0)
        $unclosed = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->getJson('/api/v1/admin/tools/unclosed-assignments')
            ->assertStatus(200);
        $this->assertContains($assign->id, array_column($unclosed->json('data'), 'assign_id'));

        // Admin menutup via Tools Finish Backdate -> tiket 2 -> 4 & assign is_end -> 1
        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson('/api/v1/admin/tools/finish-backdate', [
                'komplain_id' => $tHardware->id,
                'assign_id' => $assign->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', HelpdeskTicketRules::STATUS_SELESAI_ID)
            ->assertJsonPath('data.is_end', 1);

        $this->assertSame(4, (int) $tHardware->fresh()->status_id);
        $this->assertSame('SELESAI DENGAN TOOLS ADMIN', $tHardware->fresh()->keterangan_selesai);
        $this->assertSame(1, (int) $assign->fresh()->is_end);
    }

    public function test_ongoing_tabs_visible_to_all_technicians_for_join_and_history_is_personal_only(): void
    {
        [$techA, $tokenA] = $this->makeUser(0, 1, 'TechAlpha');
        [$techB, $tokenB] = $this->makeUser(0, 1, 'TechBeta');
        [$techC, $tokenC] = $this->makeUser(0, 1, 'TechGamma');
        [$pelapor, ] = $this->makeUser(0, 0, 'PelaporScope');

        $tOpen = Permintaan_komplain::create([
            'ticket_no' => 'V4OP' . rand(1000, 9999),
            'unit_kerja' => 'IGD',
            'permintaan' => 'Hardware',
            'pic' => $pelapor->name,
            'no_telepon' => '081234567890',
            'kerusakan' => 'Tiket baru belum ditugaskan',
            'keterangan' => 'Menunggu assign',
            'status_id' => HelpdeskTicketRules::STATUS_DIBUAT_ID,
        ]);

        $tDitugaskan = Permintaan_komplain::create([
            'ticket_no' => 'V4DT' . rand(1000, 9999),
            'unit_kerja' => 'Poli Anak',
            'permintaan' => 'Jaringan',
            'pic' => $pelapor->name,
            'no_telepon' => '081234567890',
            'kerusakan' => 'WiFi putus',
            'keterangan' => 'Ditugaskan ke TechAlpha',
            'status_id' => HelpdeskTicketRules::STATUS_DITUGASKAN_ID,
        ]);
        Assign_Komplain::create([
            'permintaan_id' => $tDitugaskan->id,
            'user_id' => $techA->id,
            'status' => 1,
            'proses_at' => null,
            'is_end' => 0,
        ]);

        $tProses = Permintaan_komplain::create([
            'ticket_no' => 'V4PR' . rand(1000, 9999),
            'unit_kerja' => 'Farmasi',
            'permintaan' => 'Software',
            'pic' => $pelapor->name,
            'no_telepon' => '081234567890',
            'kerusakan' => 'SIMRS lambat',
            'keterangan' => 'Sedang dikerjakan TechAlpha',
            'status_id' => HelpdeskTicketRules::STATUS_PROSES_ID,
            'proses_at' => Carbon::now()->subMinutes(10),
        ]);
        Assign_Komplain::create([
            'permintaan_id' => $tProses->id,
            'user_id' => $techA->id,
            'status' => 1,
            'proses_at' => Carbon::now()->subMinutes(10),
            'is_end' => 0,
        ]);

        $tHistoriA = Permintaan_komplain::create([
            'ticket_no' => 'V4HS' . rand(1000, 9999),
            'unit_kerja' => 'Lab',
            'permintaan' => 'Hardware',
            'pic' => $pelapor->name,
            'no_telepon' => '081234567890',
            'kerusakan' => 'Printer sudah beres',
            'keterangan' => 'Selesai oleh TechAlpha',
            'status_id' => HelpdeskTicketRules::STATUS_SELESAI_ID,
            'proses_at' => Carbon::now()->subHours(2),
            'selesai_at' => Carbon::now()->subHour(),
        ]);
        Assign_Komplain::create([
            'permintaan_id' => $tHistoriA->id,
            'user_id' => $techA->id,
            'status' => 1,
            'proses_at' => Carbon::now()->subHours(2),
            'selesai_at' => Carbon::now()->subHour(),
            'is_end' => 1,
        ]);

        // 1. Tab Open hanya berisi tiket baru
        $openRes = $this->withHeader('Authorization', "Bearer {$tokenB}")
            ->getJson('/api/v1/komplain?tab=open')
            ->assertStatus(200);
        $openNos = array_column($openRes->json('data'), 'ticket_no');
        $this->assertContains($tOpen->ticket_no, $openNos);
        $this->assertNotContains($tDitugaskan->ticket_no, $openNos);
        $this->assertNotContains($tProses->ticket_no, $openNos);

        // 2. Tab Ditugaskan tampil untuk Tech B juga (can_join = true) & bisa join
        $ditugaskanB = $this->withHeader('Authorization', "Bearer {$tokenB}")
            ->getJson('/api/v1/komplain?tab=ditugaskan')
            ->assertStatus(200);
        $rowDtB = collect($ditugaskanB->json('data'))->firstWhere('ticket_no', $tDitugaskan->ticket_no);
        $this->assertNotNull($rowDtB);
        $this->assertTrue($rowDtB['can_join']);
        $this->assertCount(1, $rowDtB['assign_records']);

        // Tech B join tiket Ditugaskan -> proses_at tetap null, can_start_process = true, assign_records jadi 2
        $joinedDt = $this->withHeader('Authorization', "Bearer {$tokenB}")
            ->postJson("/api/v1/komplain/{$tDitugaskan->ticket_no}/join")
            ->assertStatus(200)
            ->assertJsonPath('data.can_join', false)
            ->assertJsonPath('data.can_start_process', true);
        $this->assertCount(2, $joinedDt->json('data.assign_records'));

        // 3. Tab Proses tampil untuk Tech C juga (can_join = true) & bisa join langsung aktif mengerjakan
        $prosesC = $this->withHeader('Authorization', "Bearer {$tokenC}")
            ->getJson('/api/v1/komplain?tab=proses')
            ->assertStatus(200);
        $rowPrC = collect($prosesC->json('data'))->firstWhere('ticket_no', $tProses->ticket_no);
        $this->assertNotNull($rowPrC);
        $this->assertTrue($rowPrC['can_join']);

        $joinedPr = $this->withHeader('Authorization', "Bearer {$tokenC}")
            ->postJson("/api/v1/komplain/{$tProses->ticket_no}/join")
            ->assertStatus(200)
            ->assertJsonPath('data.can_join', false)
            ->assertJsonPath('data.can_finish_my_assignment', true);
        $this->assertCount(2, $joinedPr->json('data.assign_records'));

        // 4. Tab Histori HANYA menampilkan tiket yang pernah dikerjakan akun tersebut
        $histA = $this->withHeader('Authorization', "Bearer {$tokenA}")
            ->getJson('/api/v1/komplain?tab=histori')
            ->assertStatus(200);
        $this->assertContains($tHistoriA->ticket_no, array_column($histA->json('data'), 'ticket_no'));

        $histB = $this->withHeader('Authorization', "Bearer {$tokenB}")
            ->getJson('/api/v1/komplain?tab=histori')
            ->assertStatus(200);
        $this->assertNotContains($tHistoriA->ticket_no, array_column($histB->json('data'), 'ticket_no'));
    }

    public function test_permintaan_selesai_not_in_progress_and_display_names_strip_role_suffixes(): void
    {
        $suffix = uniqid();
        $tech = User::create([
            'name' => "Budi Santoso {$suffix} (Teknisi IT)",
            'username' => "budi_{$suffix}",
            'email' => "budi_{$suffix}@rsab.test",
            'password' => Hash::make('Secret#123'),
            'role_id' => 0,
            'is_teknisi' => 1,
            'is_active' => 1,
        ]);
        $pelapor = User::create([
            'name' => "Ns. Rina {$suffix} (Unit RS)",
            'username' => "rina_{$suffix}",
            'email' => "rina_{$suffix}@rsab.test",
            'password' => Hash::make('Secret#123'),
            'role_id' => 0,
            'is_teknisi' => 0,
            'is_active' => 1,
        ]);
        $techToken = MobileTokenManager::issue($tech)['token'];
        $pelaporToken = MobileTokenManager::issue($pelapor)['token'];

        // Login / me strips "(Teknisi IT)" suffix
        $meRes = $this->withHeader('Authorization', "Bearer {$techToken}")
            ->getJson('/api/v1/me')
            ->assertStatus(200);
        $this->assertSame("Budi Santoso {$suffix}", $meRes->json('data.name'));
        $this->assertSame("Budi Santoso {$suffix}", $meRes->json('data.profile.name'));

        // Permintaan selesai (status_id = 3) tidak boleh dihitung in_progress di /my/tickets
        $perm = \App\Models\Permintaan::create([
            'ticket_no' => 'PRMS' . rand(1000, 9999),
            'unit_kerja' => 'Farmasi',
            'permintaan' => 'Pengembangan Aplikasi',
            'pic' => $pelapor->name,
            'email' => $pelapor->email,
            'no_telpon' => '081234567890',
            'keterangan' => 'Uji selesai permintaan',
            'status_id' => 3, // Selesai pada tabel permintaans
        ]);

        $myTickets = $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->getJson('/api/v1/my/tickets')
            ->assertStatus(200);
        $this->assertSame(0, (int) $myTickets->json('data.summary.in_progress'));
        $permRow = collect($myTickets->json('data.tickets'))->firstWhere('ticket_no', $perm->ticket_no);
        $this->assertNotNull($permRow);
        $this->assertSame('Selesai', $permRow['status']);

        // Legacy completed & rated komplain (is_end=0, proses_at=null, ulasan_at!=null) -> masuk Histori, bukan Proses
        $legacy = Permintaan_komplain::create([
            'ticket_no' => 'V4LG' . rand(1000, 9999),
            'unit_kerja' => 'IGD',
            'permintaan' => 'Hardware',
            'pic' => $pelapor->name,
            'no_telepon' => '081234567890',
            'kerusakan' => 'Tiket selesai lama',
            'keterangan' => 'Sudah dirating',
            'status_id' => HelpdeskTicketRules::STATUS_SELESAI_ID,
            'selesai_at' => Carbon::now()->subDays(5),
            'rating' => 5,
            'ulasan' => 'Baik Sekali',
            'ulasan_at' => Carbon::now()->subDays(5),
        ]);
        Assign_Komplain::create([
            'permintaan_id' => $legacy->id,
            'user_id' => $tech->id,
            'status' => 1,
            'proses_at' => null,
            'is_end' => 0,
        ]);

        $prosesRes = $this->withHeader('Authorization', "Bearer {$techToken}")
            ->getJson('/api/v1/komplain?tab=proses')
            ->assertStatus(200);
        $this->assertNotContains($legacy->ticket_no, array_column($prosesRes->json('data'), 'ticket_no'));

        $histRes = $this->withHeader('Authorization', "Bearer {$techToken}")
            ->getJson('/api/v1/komplain?tab=histori')
            ->assertStatus(200);
        $legacyRow = collect($histRes->json('data'))->firstWhere('ticket_no', $legacy->ticket_no);
        $this->assertNotNull($legacyRow);
        $this->assertSame('Selesai', $legacyRow['display_status']);
        $this->assertFalse($legacyRow['can_finish_my_assignment']);
        $this->assertSame("Budi Santoso {$suffix}", $legacyRow['assign_records'][0]['name']);
    }

    public function test_multi_technician_each_must_finish_for_rating_while_work_stays_recorded(): void
    {
        $suffix = uniqid();
        $admin = User::create([
            'name' => "Admin Multi {$suffix}",
            'username' => "admin_multi_{$suffix}",
            'email' => "admin_multi_{$suffix}@rsab.test",
            'password' => Hash::make('Secret#123'),
            'role_id' => 1,
            'is_teknisi' => 1,
            'is_active' => 1,
        ]);
        $tech1 = User::create([
            'name' => "Teknisi Satu {$suffix}",
            'username' => "tech1_multi_{$suffix}",
            'email' => "tech1_multi_{$suffix}@rsab.test",
            'password' => Hash::make('Secret#123'),
            'role_id' => 0,
            'is_teknisi' => 1,
            'is_active' => 1,
        ]);
        $tech2 = User::create([
            'name' => "Teknisi Dua {$suffix}",
            'username' => "tech2_multi_{$suffix}",
            'email' => "tech2_multi_{$suffix}@rsab.test",
            'password' => Hash::make('Secret#123'),
            'role_id' => 0,
            'is_teknisi' => 1,
            'is_active' => 1,
        ]);
        $pelapor = User::create([
            'name' => "Pelapor Multi {$suffix}",
            'username' => "pelapor_multi_{$suffix}",
            'email' => "pelapor_multi_{$suffix}@rsab.test",
            'password' => Hash::make('Secret#123'),
            'role_id' => 0,
            'is_teknisi' => 0,
            'is_active' => 1,
        ]);

        $adminToken = MobileTokenManager::issue($admin)['token'];
        $token1 = MobileTokenManager::issue($tech1)['token'];
        $token2 = MobileTokenManager::issue($tech2)['token'];
        $pelaporToken = MobileTokenManager::issue($pelapor)['token'];

        $ticket = Permintaan_komplain::create([
            'ticket_no' => 'V4MT' . rand(1000, 9999),
            'unit_kerja' => 'OSDM',
            'permintaan' => 'Hardware',
            'pic' => $pelapor->name,
            'no_telepon' => '081234567890',
            'kerusakan' => 'Printer rusak',
            'keterangan' => 'Multi teknisi test',
            'status_id' => HelpdeskTicketRules::STATUS_PROSES_ID,
            'proses_at' => Carbon::now()->subMinutes(20),
        ]);

        // Tech 1 & Tech 2 sama-sama ditugaskan; Tech 2 bahkan belum sempat klik Mulai Proses (proses_at = null)
        Assign_Komplain::create([
            'permintaan_id' => $ticket->id,
            'user_id' => $tech1->id,
            'status' => 1,
            'proses_at' => Carbon::now()->subMinutes(20),
            'is_end' => 0,
        ]);
        Assign_Komplain::create([
            'permintaan_id' => $ticket->id,
            'user_id' => $tech2->id,
            'status' => 1,
            'proses_at' => null,
            'is_end' => 0,
        ]);

        // 1. Tech 1 menandai selesai -> tiket menjadi status 4, Tech 1 is_end=1, Tech 2 masih is_end=0
        $this->withHeader('Authorization', "Bearer {$token1}")
            ->postJson("/api/v1/admin/komplain/{$ticket->ticket_no}/complete")
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', HelpdeskTicketRules::STATUS_SELESAI_ID)
            ->assertJsonPath('data.my_is_end', 1);

        // 2. Pelapor memberi rating 5 -> HANYA Tech 1 yang menerima rating, Tech 2 belum selesai sehingga rating=null
        $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->postJson("/api/v1/komplain/{$ticket->ticket_no}/ulasan", [
                'rating' => 5,
                'ulasan_kategori' => 'Baik Sekali',
                'ulasan' => 'Cepat selesai',
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('assign_komplains', [
            'permintaan_id' => $ticket->id,
            'user_id' => $tech1->id,
            'is_end' => 1,
            'rating' => 5,
        ]);
        $this->assertDatabaseHas('assign_komplains', [
            'permintaan_id' => $ticket->id,
            'user_id' => $tech2->id,
            'is_end' => 0,
            'rating' => null,
        ]);

        // 3. Meski tiket sudah Selesai & sudah diulas, Tech 2 (yang proses_at=null) tetap melihat
        //    can_finish_my_assignment = true & display_status = 'Belum ditutup' di antrean & list komplain!
        $queue2 = $this->withHeader('Authorization', "Bearer {$token2}")
            ->getJson('/api/v1/teknisi/antrean')
            ->assertStatus(200);
        $mineRow2 = collect($queue2->json('data.mine'))->firstWhere('ticket_no', $ticket->ticket_no);
        $this->assertNotNull($mineRow2);
        $this->assertSame('Belum ditutup', $mineRow2['display_status']);
        $this->assertTrue($mineRow2['can_finish_my_assignment']);

        // 3b. Query listKomplain ?tab=proses & ?tab=histori harus 100% sinkron dengan serializeKomplain!
        $prosesTab2 = $this->withHeader('Authorization', "Bearer {$token2}")
            ->getJson('/api/v1/komplain?tab=proses')
            ->assertStatus(200);
        $this->assertContains($ticket->ticket_no, array_column($prosesTab2->json('data'), 'ticket_no'));

        $histTab2 = $this->withHeader('Authorization', "Bearer {$token2}")
            ->getJson('/api/v1/komplain?tab=histori')
            ->assertStatus(200);
        $this->assertNotContains($ticket->ticket_no, array_column($histTab2->json('data'), 'ticket_no'));

        // 3c. Tools Admin unclosed-assignments memuat penugasan Tech 2 yang belum ditutup
        $unclosedRes = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->getJson("/api/v1/admin/tools/unclosed-assignments?search={$ticket->ticket_no}")
            ->assertStatus(200);
        $unclosedTechIds = array_column($unclosedRes->json('data'), 'teknisi_id');
        $this->assertContains($tech2->id, $unclosedTechIds);
        $this->assertNotContains($tech1->id, $unclosedTechIds);

        // 4. Sebelum Tech 2 update selesai: di Dashboard Komplain, hasil kerja Tech 2 tetap tercatat (total_komplain=1),
        //    tetapi rating Tech 2 tidak masuk (jumlah_ulasan=0, rating_rata_rata=null).
        $bulan = Carbon::now()->format('Y-m');
        $dash = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->getJson("/api/v1/admin/dashboard-komplain?bulan={$bulan}")
            ->assertStatus(200);
        $perf = collect($dash->json('data.teknisi_performa'));
        $perf1 = $perf->firstWhere('id', $tech1->id);
        $perf2 = $perf->firstWhere('id', $tech2->id);
        $this->assertNotNull($perf1);
        $this->assertNotNull($perf2);
        $this->assertSame(1, (int) $perf1['total_komplain']);
        $this->assertSame(1, (int) $perf1['jumlah_ulasan']);
        $this->assertEquals(5.0, (float) $perf1['rating_rata_rata']);
        $this->assertSame(1, (int) $perf2['total_komplain']);
        $this->assertSame(0, (int) $perf2['jumlah_ulasan']);
        $this->assertNull($perf2['rating_rata_rata']);

        // 5. Simulasikan ulasan sudah lewat > 10 menit, lalu Tech 2 akhirnya update status ke Selesai
        //    via tindak-lanjut dengan teknisi_ids parsial -> TIDAK boleh menghapus assign Tech 1,
        //    Tech 2 menjadi is_end=1, hasil kerja tercatat, tetapi rating TIDAK masuk (rating=null).
        $ticket->update(['ulasan_at' => Carbon::now()->subMinutes(20)]);

        $this->withHeader('Authorization', "Bearer {$token2}")
            ->postJson("/api/v1/admin/komplain/{$ticket->ticket_no}/tindak-lanjut", [
                'status_id' => HelpdeskTicketRules::STATUS_SELESAI_ID,
                'teknisi_ids' => [$tech2->id],
                'catatan' => 'Selesai bagian teknisi 2',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.my_is_end', 1);

        // Baris Tech 1 (is_end=1, rating=5) tetap utuh!
        $this->assertDatabaseHas('assign_komplains', [
            'permintaan_id' => $ticket->id,
            'user_id' => $tech1->id,
            'is_end' => 1,
            'rating' => 5,
        ]);
        $this->assertDatabaseHas('assign_komplains', [
            'permintaan_id' => $ticket->id,
            'user_id' => $tech2->id,
            'is_end' => 1,
            'rating' => null,
        ]);

        $hist2 = $this->withHeader('Authorization', "Bearer {$token2}")
            ->getJson('/api/v1/teknisi/riwayat')
            ->assertStatus(200);
        $histRow2 = collect($hist2->json('data.tickets'))->firstWhere('ticket_no', $ticket->ticket_no);
        $this->assertNotNull($histRow2);
        $this->assertNull($histRow2['my_rating']);
        $this->assertFalse($histRow2['is_rating_eligible']);

        $ratingReport = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->getJson("/api/v1/admin/laporan-rating?bulan={$bulan}")
            ->assertStatus(200);
        $perTeknisiIds = array_column($ratingReport->json('data.per_teknisi'), 'id');
        $this->assertContains($tech1->id, $perTeknisiIds);
        $this->assertNotContains($tech2->id, $perTeknisiIds);
    }

    public function test_security_hardening_attachment_idor_and_dashboard_scoping(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::disk('public')->put('permintaan_files/rahasia_a.pdf', 'PDF-A');
        \Illuminate\Support\Facades\Storage::disk('public')->put('aplikasi_juknis/panduan.pdf', 'JUKNIS');
        \Illuminate\Support\Facades\Storage::disk('public')->put('mobile_profiles/user_1.json', '{"secret":true}');

        $suffix = uniqid();
        $admin = User::create([
            'name' => "Admin Sec {$suffix}",
            'username' => "admin_sec_{$suffix}",
            'email' => "admin_sec_{$suffix}@rsab.test",
            'password' => Hash::make('Secret#123'),
            'role_id' => 1,
            'is_teknisi' => 0,
            'is_active' => 1,
        ]);
        $pelaporA = User::create([
            'name' => "Pelapor Alpha {$suffix}",
            'username' => "pelapor_a_{$suffix}",
            'email' => "pelapor_a_{$suffix}@rsab.test",
            'password' => Hash::make('Secret#123'),
            'role_id' => 0,
            'is_teknisi' => 0,
            'is_active' => 1,
        ]);
        $pelaporB = User::create([
            'name' => "Pelapor Beta {$suffix}",
            'username' => "pelapor_b_{$suffix}",
            'email' => "pelapor_b_{$suffix}@rsab.test",
            'password' => Hash::make('Secret#123'),
            'role_id' => 0,
            'is_teknisi' => 0,
            'is_active' => 1,
        ]);

        $adminToken = MobileTokenManager::issue($admin)['token'];
        $tokenA = MobileTokenManager::issue($pelaporA)['token'];
        $tokenB = MobileTokenManager::issue($pelaporB)['token'];

        $permA = \App\Models\Permintaan::create([
            'ticket_no' => 'SECP' . rand(1000, 9999),
            'unit_kerja' => 'Farmasi',
            'permintaan' => 'Permintaan Data',
            'pic' => $pelaporA->name,
            'email' => $pelaporA->email,
            'no_telpon' => '081234567890',
            'keterangan' => 'Data rahasia unit A',
            'file_dukung' => json_encode(['permintaan_files/rahasia_a.pdf']),
            'status_id' => 1,
        ]);

        $kompA = Permintaan_komplain::create([
            'ticket_no' => 'SECK' . rand(1000, 9999),
            'unit_kerja' => 'Farmasi',
            'permintaan' => 'Hardware',
            'pic' => $pelaporA->name,
            'no_telepon' => '081234567890',
            'kerusakan' => 'Komplain unit A',
            'keterangan' => 'Printer mati',
            'status_id' => 1,
        ]);

        // 1. IDOR check: Pelapor B tidak boleh unduh lampiran milik Pelapor A atau folder di luar whitelist
        $this->withHeader('Authorization', "Bearer {$tokenB}")
            ->get('/api/v1/files/download?path=' . urlencode('permintaan_files/rahasia_a.pdf'))
            ->assertStatus(403);

        $this->withHeader('Authorization', "Bearer {$tokenB}")
            ->get('/api/v1/files/download?path=' . urlencode('mobile_profiles/user_1.json'))
            ->assertStatus(403);

        // Pemilik (Pelapor A), Admin, dan aset publik juknis tetap diizinkan (200)
        $this->withHeader('Authorization', "Bearer {$tokenA}")
            ->get('/api/v1/files/download?path=' . urlencode('permintaan_files/rahasia_a.pdf'))
            ->assertStatus(200);

        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->get('/api/v1/files/download?path=' . urlencode('permintaan_files/rahasia_a.pdf'))
            ->assertStatus(200);

        $this->withHeader('Authorization', "Bearer {$tokenB}")
            ->get('/api/v1/files/download?path=' . urlencode('aplikasi_juknis/panduan.pdf'))
            ->assertStatus(200);

        // 2. Dashboard scoping: Pelapor B tidak boleh melihat tiket milik Pelapor A
        $dashB = $this->withHeader('Authorization', "Bearer {$tokenB}")
            ->getJson('/api/v1/dashboard')
            ->assertStatus(200);
        $this->assertNotContains($permA->ticket_no, array_column($dashB->json('data.latest_permintaans'), 'ticket_no'));
        $this->assertNotContains($kompA->ticket_no, array_column($dashB->json('data.latest_komplains'), 'ticket_no'));

        // Pelapor A & Admin melihat tiket Pelapor A
        $dashA = $this->withHeader('Authorization', "Bearer {$tokenA}")
            ->getJson('/api/v1/dashboard')
            ->assertStatus(200);
        $this->assertContains($permA->ticket_no, array_column($dashA->json('data.latest_permintaans'), 'ticket_no'));
        $this->assertContains($kompA->ticket_no, array_column($dashA->json('data.latest_komplains'), 'ticket_no'));

        $dashAdmin = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->getJson('/api/v1/dashboard')
            ->assertStatus(200);
        $this->assertContains($permA->ticket_no, array_column($dashAdmin->json('data.latest_permintaans'), 'ticket_no'));
        $this->assertContains($kompA->ticket_no, array_column($dashAdmin->json('data.latest_komplains'), 'ticket_no'));
    }

    public function test_qa_profile_rename_preserves_ticket_ownership_and_on_duty_rejects_non_technician(): void
    {
        $suffix = uniqid();
        $adminNonTech = User::create([
            'name' => "Admin NonTech {$suffix}",
            'username' => "admin_nt_{$suffix}",
            'email' => "admin_nt_{$suffix}@rsab.test",
            'password' => Hash::make('Secret#123'),
            'role_id' => 1,
            'is_teknisi' => 0,
            'is_active' => 1,
        ]);
        $pelapor = User::create([
            'name' => "Rina Lama {$suffix}",
            'username' => "rina_rename_{$suffix}",
            'email' => "rina_rename_{$suffix}@rsab.test",
            'password' => Hash::make('Secret#123'),
            'role_id' => 0,
            'is_teknisi' => 0,
            'is_active' => 1,
        ]);

        $adminToken = MobileTokenManager::issue($adminNonTech)['token'];
        $pelaporToken = MobileTokenManager::issue($pelapor)['token'];

        // 1. Pelapor membuat tiket dengan nama lama
        $komp = Permintaan_komplain::create([
            'ticket_no' => 'RNM' . rand(10000, 99999),
            'unit_kerja' => 'Farmasi',
            'permintaan' => 'Hardware',
            'pic' => $pelapor->name,
            'no_telepon' => '081234567890',
            'kerusakan' => 'Printer sebelum rename',
            'keterangan' => 'Tiket sebelum ubah nama',
            'status_id' => HelpdeskTicketRules::STATUS_SELESAI_ID,
            'selesai_at' => Carbon::now(),
        ]);

        // 2. Pelapor mengubah nama di profil
        $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->putJson('/api/v1/profile', [
                'name' => "Ns. Rina Baru {$suffix}",
                'jenis_pelapor' => 'Internal',
                'unit_kerja' => 'Farmasi',
                'ruangan' => 'Farmasi Lt. 2',
                'no_telepon' => '081234567890',
            ])
            ->assertStatus(200);

        // 3. Tiket lama tetap muncul di /my/tickets, /dashboard, /komplain/status, dan tetap bisa diulas!
        $myTickets = $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->getJson('/api/v1/my/tickets')
            ->assertStatus(200);
        $this->assertContains($komp->ticket_no, array_column($myTickets->json('data.tickets'), 'ticket_no'));

        $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->getJson("/api/v1/komplain/status/{$komp->ticket_no}")
            ->assertStatus(200);

        $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->postJson("/api/v1/komplain/{$komp->ticket_no}/ulasan", [
                'rating' => 5,
                'ulasan_kategori' => 'Baik Sekali',
                'ulasan' => 'Tetap bisa rating setelah ganti nama',
            ])
            ->assertStatus(200);

        // 4. toggleOnDuty menolak akun non-teknisi (baik diri sendiri maupun target pelapor)
        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson('/api/v1/admin/on-duty', ['is_on_duty' => true])
            ->assertStatus(422);

        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson('/api/v1/admin/on-duty', [
                'is_on_duty' => true,
                'user_id' => $pelapor->id,
            ])
            ->assertStatus(422);
    }
}
