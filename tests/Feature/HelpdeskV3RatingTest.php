<?php

namespace Tests\Feature;

use App\Models\Assign_Komplain;
use App\Models\Permintaan_komplain;
use App\Models\User;
use App\Support\MobileTokenManager;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HelpdeskV3RatingTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(int $roleId, int $isTeknisi, string $name): User
    {
        return User::create([
            'name' => $name . ' ' . uniqid(),
            'username' => 'v3rate_' . uniqid(),
            'email' => 'v3rate_' . uniqid() . '@rsab.local',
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

    private function makeTicket(User $owner, string $no, int $statusId = 2): Permintaan_komplain
    {
        return Permintaan_komplain::create([
            'ticket_no' => $no,
            'unit_kerja' => 'IGD',
            'permintaan' => 'Hardware',
            'pic' => $owner->name,
            'no_telepon' => '081234567890',
            'kerusakan' => 'Printer macet',
            'keterangan' => 'Uji rating v4',
            'status_id' => $statusId,
        ]);
    }

    public function test_my_tickets_only_returns_owner_tickets_with_rating_banner(): void
    {
        $owner = $this->makeUser(0, 0, 'Pelapor V3');
        $other = $this->makeUser(0, 0, 'Pelapor Lain');
        $teknisi = $this->makeUser(0, 1, 'Teknisi V3');

        $mine = $this->makeTicket($owner, 'V3MY' . rand(100, 999), 2);
        $theirs = $this->makeTicket($other, 'V3OT' . rand(100, 999), 4);
        Assign_Komplain::create([
            'permintaan_id' => $mine->id,
            'user_id' => $teknisi->id,
            'status' => 1,
            'proses_at' => Carbon::now(),
            'is_end' => 0,
        ]);

        // Teknisi menandai selesai -> status 4, display_status Menunggu Rating, can_review = true
        $this->withHeaders($this->auth($teknisi))
            ->postJson("/api/v1/admin/komplain/{$mine->ticket_no}/complete")
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 4)
            ->assertJsonPath('data.display_status', 'Menunggu Rating');

        $response = $this->withHeaders($this->auth($owner))
            ->getJson('/api/v1/my/tickets')
            ->assertStatus(200);

        $ticketNos = array_column($response->json('data.tickets'), 'ticket_no');
        $this->assertContains($mine->ticket_no, $ticketNos);
        $this->assertNotContains($theirs->ticket_no, $ticketNos);

        $mineData = collect($response->json('data.tickets'))
            ->firstWhere('ticket_no', $mine->ticket_no);
        $this->assertTrue($mineData['can_review']);
        $this->assertSame([$teknisi->name], array_column($mineData['rating_teknisi'], 'name'));
        $this->assertEquals(1, $response->json('data.summary.needs_rating'));
    }

    public function test_rating_copies_to_ended_assignments_and_feeds_admin_report(): void
    {
        $owner = $this->makeUser(0, 0, 'Pelapor Rating');
        $teknisi = $this->makeUser(0, 1, 'Teknisi Selesai');
        $notEnded = $this->makeUser(0, 1, 'Teknisi Belum Selesai');
        $admin = $this->makeUser(2, 0, 'Admin Rating');

        $ticket = $this->makeTicket($owner, 'V3RT' . rand(100, 999), 2);
        Assign_Komplain::create([
            'permintaan_id' => $ticket->id,
            'user_id' => $teknisi->id,
            'status' => 1,
            'proses_at' => Carbon::now()->subMinutes(15),
            'is_end' => 0,
        ]);
        Assign_Komplain::create([
            'permintaan_id' => $ticket->id,
            'user_id' => $notEnded->id,
            'status' => 1,
            'proses_at' => Carbon::now()->subMinutes(10),
            'is_end' => 0,
        ]);

        // Hanya $teknisi yang klik selesai (is_end = 1)
        $this->withHeaders($this->auth($teknisi))
            ->postJson("/api/v1/admin/komplain/{$ticket->ticket_no}/complete")
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 4);

        // Pelapor beri rating -> tersalin ke assign_komplains where is_end = 1
        $this->withHeaders($this->auth($owner))
            ->postJson("/api/v1/komplain/{$ticket->ticket_no}/ulasan", [
                'rating' => 5,
                'ulasan_kategori' => 'Baik Sekali',
                'ulasan' => 'Respons cepat dan tuntas.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 4)
            ->assertJsonPath('data.display_status', 'Selesai')
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.ulasan_kategori', 'Baik Sekali')
            ->assertJsonPath('data.ulasan', 'Baik Sekali: Respons cepat dan tuntas.');

        $endedRec = Assign_Komplain::where('permintaan_id', $ticket->id)->where('user_id', $teknisi->id)->firstOrFail();
        $openRec = Assign_Komplain::where('permintaan_id', $ticket->id)->where('user_id', $notEnded->id)->firstOrFail();
        $this->assertEquals(5, (int) $endedRec->rating);
        $this->assertNull($openRec->rating);

        $report = $this->withHeaders($this->auth($admin))
            ->getJson('/api/v1/admin/laporan-rating?bulan=' . now()->format('Y-m'))
            ->assertStatus(200);

        $names = array_column($report->json('data.per_teknisi'), 'name');
        $this->assertContains($teknisi->name, $names);
        $this->assertNotContains($notEnded->name, $names);

        $this->withHeaders($this->auth($owner))
            ->getJson('/api/v1/admin/laporan-rating')
            ->assertStatus(403);
    }

    public function test_owner_can_reopen_unrated_completed_ticket(): void
    {
        $owner = $this->makeUser(0, 0, 'Pelapor Reopen');
        $other = $this->makeUser(0, 0, 'Pelapor Lain Reopen');

        $ticket = $this->makeTicket($owner, 'V3RO' . rand(100, 999), 4);

        $this->withHeaders($this->auth($other))
            ->postJson("/api/v1/komplain/{$ticket->ticket_no}/buka-ulang", ['alasan' => 'Masih bermasalah'])
            ->assertStatus(403);

        $this->withHeaders($this->auth($owner))
            ->postJson("/api/v1/komplain/{$ticket->ticket_no}/buka-ulang", ['alasan' => 'Masih bermasalah'])
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 2)
            ->assertJsonPath('data.can_review', false);

        // Tidak bisa dibuka ulang lagi saat sudah Proses (2)
        $this->withHeaders($this->auth($owner))
            ->postJson("/api/v1/komplain/{$ticket->ticket_no}/buka-ulang", ['alasan' => 'Masih bermasalah lagi'])
            ->assertStatus(422);
    }
}
