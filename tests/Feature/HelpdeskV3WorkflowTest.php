<?php

namespace Tests\Feature;

use App\Models\Assign_Komplain;
use App\Models\Permintaan_komplain;
use App\Models\User;
use App\Support\HelpdeskTicketRules;
use App\Support\MobileTokenManager;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HelpdeskV3WorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(int $roleId, int $isTeknisi, string $name): User
    {
        return User::create([
            'name' => $name . ' ' . uniqid(),
            'username' => 'v3flow_' . uniqid(),
            'email' => 'v3flow_' . uniqid() . '@rsab.local',
            'password' => Hash::make('secret123'),
            'role_id' => $roleId,
            'is_teknisi' => $isTeknisi,
            'is_active' => 1,
        ]);
    }

    private function auth(User $user): array
    {
        return ['Authorization' => 'Bearer ' . MobileTokenManager::issue($user)['token']];
    }

    private function makeTicket(int $statusId, ?Carbon $createdAt = null, string $pic = 'Ns. Uji'): Permintaan_komplain
    {
        $ticket = Permintaan_komplain::create([
            'ticket_no' => 'V3WF' . rand(10000, 99999),
            'unit_kerja' => 'IGD',
            'permintaan' => 'Hardware',
            'pic' => $pic,
            'no_telepon' => '081234567890',
            'kerusakan' => 'Printer macet',
            'keterangan' => 'Uji workflow v4',
            'status_id' => $statusId,
        ]);

        if ($createdAt !== null) {
            DB::table('permintaan_komplains')->where('id', $ticket->id)
                ->update(['created_at' => $createdAt]);
            $ticket->refresh();
        }

        return $ticket;
    }

    public function test_state_machine_maps_the_web_v4_lifecycle(): void
    {
        $this->assertEquals(
            [1, 8, 2, 3, 5, 6, 7],
            HelpdeskTicketRules::allowedTransitions(HelpdeskTicketRules::STATUS_DIBUAT_ID)
        );
        $this->assertTrue(HelpdeskTicketRules::canTransition(
            HelpdeskTicketRules::STATUS_DIBUAT_ID,
            HelpdeskTicketRules::STATUS_DITUGASKAN_ID
        ));
        $this->assertTrue(HelpdeskTicketRules::canTransition(
            HelpdeskTicketRules::STATUS_DITUGASKAN_ID,
            HelpdeskTicketRules::STATUS_PROSES_ID
        ));
        $this->assertTrue(HelpdeskTicketRules::canTransition(
            HelpdeskTicketRules::STATUS_PROSES_ID,
            HelpdeskTicketRules::STATUS_SELESAI_ID
        ));
        $this->assertTrue(HelpdeskTicketRules::canTransition(
            HelpdeskTicketRules::STATUS_PENDING_ID,
            HelpdeskTicketRules::STATUS_PROSES_ID
        ));
        $this->assertFalse(HelpdeskTicketRules::canTransition(
            HelpdeskTicketRules::STATUS_BATAL_ID,
            HelpdeskTicketRules::STATUS_PROSES_ID
        ));
        $this->assertFalse(HelpdeskTicketRules::canTransition(
            HelpdeskTicketRules::STATUS_SELESAI_USER_ID,
            HelpdeskTicketRules::STATUS_PENDING_ID
        ));
    }

    public function test_technician_queue_and_claim_move_dibuat_to_proses(): void
    {
        $teknisi = $this->makeUser(0, 1, 'Teknisi Antrean');
        $other = $this->makeUser(0, 1, 'Teknisi Lain');
        $pelapor = $this->makeUser(0, 0, 'Pelapor Antrean');

        $ticket = $this->makeTicket(HelpdeskTicketRules::STATUS_DIBUAT_ID);
        $claimedByOther = $this->makeTicket(HelpdeskTicketRules::STATUS_DIBUAT_ID);
        Assign_Komplain::create([
            'permintaan_id' => $claimedByOther->id,
            'user_id' => $other->id,
            'status' => 1,
            'proses_at' => Carbon::now(),
            'is_end' => 0,
        ]);

        $this->withHeaders($this->auth($pelapor))
            ->getJson('/api/v1/teknisi/antrean')
            ->assertStatus(403);

        $queue = $this->withHeaders($this->auth($teknisi))
            ->getJson('/api/v1/teknisi/antrean')
            ->assertStatus(200);

        $availableNos = array_column($queue->json('data.available'), 'ticket_no');
        $this->assertContains($ticket->ticket_no, $availableNos);
        $this->assertNotContains($claimedByOther->ticket_no, $availableNos);

        $this->withHeaders($this->auth($teknisi))
            ->postJson("/api/v1/komplain/{$ticket->ticket_no}/klaim")
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 2)
            ->assertJsonPath('data.can_claim', false);

        $this->assertTrue(Assign_Komplain::where('permintaan_id', $ticket->id)
            ->where('user_id', $teknisi->id)
            ->whereNotNull('proses_at')
            ->exists());

        $this->withHeaders($this->auth($other))
            ->postJson("/api/v1/komplain/{$ticket->ticket_no}/klaim")
            ->assertStatus(422);

        $afterClaim = $this->withHeaders($this->auth($teknisi))
            ->getJson('/api/v1/teknisi/antrean')
            ->assertStatus(200);
        $this->assertContains($ticket->ticket_no, array_column($afterClaim->json('data.mine'), 'ticket_no'));
    }

    public function test_pending_ticket_does_not_expire_and_can_resume(): void
    {
        $teknisi = $this->makeUser(0, 1, 'Teknisi Pending');
        $ticket = $this->makeTicket(
            HelpdeskTicketRules::STATUS_PROSES_ID,
            Carbon::now()->subHours(23)
        );
        Assign_Komplain::create([
            'permintaan_id' => $ticket->id,
            'user_id' => $teknisi->id,
            'status' => 1,
            'proses_at' => Carbon::now()->subHours(22),
            'is_end' => 0,
        ]);

        $this->withHeaders($this->auth($teknisi))
            ->postJson("/api/v1/admin/komplain/{$ticket->ticket_no}/pending-note", [
                'catatan' => 'Menunggu suku cadang dari gudang',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 3)
            ->assertJsonPath('data.is_timer_paused', true);

        Artisan::call('tickets:expire-overdue');
        $ticket->refresh();
        $this->assertEquals(3, (int) $ticket->status_id, 'Tiket Pending tidak boleh hangus.');

        $this->withHeaders($this->auth($teknisi))
            ->postJson("/api/v1/komplain/{$ticket->ticket_no}/lanjutkan", [
                'catatan' => 'Suku cadang sudah tersedia',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 2);
    }

    public function test_resume_and_cancel_are_limited_to_assigned_technician(): void
    {
        $owner = $this->makeUser(0, 1, 'Teknisi Pemilik');
        $other = $this->makeUser(0, 1, 'Teknisi Asing');
        $admin = $this->makeUser(2, 0, 'Admin Batal');

        $pending = $this->makeTicket(HelpdeskTicketRules::STATUS_PENDING_ID);
        Assign_Komplain::create([
            'permintaan_id' => $pending->id,
            'user_id' => $owner->id,
            'status' => 1,
            'proses_at' => Carbon::now(),
            'is_end' => 0,
        ]);

        $this->withHeaders($this->auth($other))
            ->postJson("/api/v1/komplain/{$pending->ticket_no}/lanjutkan")
            ->assertStatus(403);

        $this->withHeaders($this->auth($other))
            ->postJson("/api/v1/komplain/{$pending->ticket_no}/batal", ['alasan' => 'Tidak jadi dikerjakan'])
            ->assertStatus(403);

        $this->withHeaders($this->auth($owner))
            ->postJson("/api/v1/komplain/{$pending->ticket_no}/lanjutkan")
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 2);

        $cancelled = $this->makeTicket(HelpdeskTicketRules::STATUS_PROSES_ID);
        Assign_Komplain::create([
            'permintaan_id' => $cancelled->id,
            'user_id' => $owner->id,
            'status' => 1,
            'proses_at' => Carbon::now(),
            'is_end' => 0,
        ]);

        $this->withHeaders($this->auth($admin))
            ->postJson("/api/v1/komplain/{$cancelled->ticket_no}/batal", ['alasan' => 'Duplikat tiket'])
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 5);
    }

    public function test_second_technician_join_and_pending_note_txt_export(): void
    {
        $tech1 = $this->makeUser(0, 1, 'Teknisi Pertama');
        $tech2 = $this->makeUser(0, 1, 'Teknisi Kedua');
        $pelapor = $this->makeUser(0, 0, 'Pelapor Txt');

        $ticket = $this->makeTicket(HelpdeskTicketRules::STATUS_PROSES_ID, null, $pelapor->name);

        Assign_Komplain::create([
            'permintaan_id' => $ticket->id,
            'user_id' => $tech1->id,
            'status' => 1,
            'proses_at' => Carbon::now(),
            'is_end' => 0,
        ]);

        $queue = $this->withHeaders($this->auth($tech2))
            ->getJson('/api/v1/teknisi/antrean')
            ->assertStatus(200);
        $this->assertContains($ticket->ticket_no, array_column($queue->json('data.team_active'), 'ticket_no'));

        $joined = $this->withHeaders($this->auth($tech2))
            ->postJson("/api/v1/komplain/{$ticket->ticket_no}/join")
            ->assertStatus(200);
        $ratingNames = array_column($joined->json('data.rating_teknisi'), 'name');
        $this->assertSame([$tech1->name, $tech2->name], $ratingNames);

        $this->withHeaders($this->auth($tech1))
            ->postJson("/api/v1/admin/komplain/{$ticket->ticket_no}/pending-note", [
                'catatan' => 'Menunggu penggantian kabel jaringan lantai 3',
            ])
            ->assertStatus(200);

        $txtRes = $this->withHeaders($this->auth($pelapor))
            ->getJson("/api/v1/komplain/{$ticket->ticket_no}/catatan-txt?format=json")
            ->assertStatus(200)
            ->assertJsonPath('data.ticket_no', $ticket->ticket_no);
        $this->assertStringContainsString('Menunggu penggantian kabel jaringan lantai 3', (string) $txtRes->json('data.content'));
    }

    public function test_admin_assigning_technician_moves_ticket_to_ditugaskan_then_start_process_moves_to_proses(): void
    {
        $adminNonTech = $this->makeUser(1, 0, 'Admin Non Teknisi');
        $tech = $this->makeUser(0, 1, 'Teknisi Ditunjuk');
        $ticket = $this->makeTicket(HelpdeskTicketRules::STATUS_DIBUAT_ID);

        // Admin menugaskan teknisi -> status 8 (Ditugaskan) selaras Web dde271b!
        $this->withHeaders($this->auth($adminNonTech))
            ->postJson("/api/v1/admin/komplain/{$ticket->ticket_no}/tindak-lanjut", [
                'status_id' => HelpdeskTicketRules::STATUS_DIBUAT_ID,
                'teknisi_ids' => [$tech->id],
                'catatan' => 'Tolong segera ditangani',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', HelpdeskTicketRules::STATUS_DITUGASKAN_ID);

        // Non-teknisi ditolak 403 saat mencoba Pending/Selesai/Batal
        $this->withHeaders($this->auth($adminNonTech))
            ->postJson("/api/v1/admin/komplain/{$ticket->ticket_no}/tindak-lanjut", [
                'status_id' => HelpdeskTicketRules::STATUS_PENDING_ID,
                'catatan' => 'Coba pending bukan teknisi',
            ])
            ->assertStatus(403);

        // Muncul di bucket `assigned` (Ditugaskan) teknisi dengan proses_at == null
        $afterAssign = $this->withHeaders($this->auth($tech))
            ->getJson('/api/v1/teknisi/antrean')
            ->assertStatus(200);
        $this->assertContains($ticket->ticket_no, array_column($afterAssign->json('data.assigned'), 'ticket_no'));

        // Teknisi klik Mulai Proses -> status 2 (Proses), pindah ke bucket `mine`
        $this->withHeaders($this->auth($tech))
            ->postJson("/api/v1/komplain/{$ticket->ticket_no}/mulai-proses")
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', HelpdeskTicketRules::STATUS_PROSES_ID);

        $afterStart = $this->withHeaders($this->auth($tech))
            ->getJson('/api/v1/teknisi/antrean')
            ->assertStatus(200);
        $this->assertContains($ticket->ticket_no, array_column($afterStart->json('data.mine'), 'ticket_no'));
    }
}
