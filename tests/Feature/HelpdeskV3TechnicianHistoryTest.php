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

class HelpdeskV3TechnicianHistoryTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(int $roleId, int $isTeknisi, string $name): User
    {
        return User::create([
            'name' => $name,
            'username' => 'v3hist_' . uniqid(),
            'email' => 'v3hist_' . uniqid() . '@rsab.local',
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

    public function test_history_requires_technician_role_and_returns_only_handled_tickets(): void
    {
        $teknisi = $this->makeUser(0, 1, 'Teknisi Riwayat');
        $otherTech = $this->makeUser(0, 1, 'Teknisi Lain');
        $pelapor = $this->makeUser(0, 0, 'Pelapor');

        $this->getJson('/api/v1/teknisi/riwayat')->assertStatus(401);
        $this->withHeaders($this->auth($pelapor))
            ->getJson('/api/v1/teknisi/riwayat')
            ->assertStatus(403);

        $mine = Permintaan_komplain::create([
            'ticket_no' => 'V3HIS' . rand(100, 999),
            'unit_kerja' => 'IGD',
            'permintaan' => 'Hardware',
            'pic' => $pelapor->name,
            'no_telepon' => '081234567890',
            'kerusakan' => 'Printer macet',
            'keterangan' => 'Uji riwayat teknisi',
            'status_id' => 4,
            'rating' => 5,
            'ulasan' => 'Baik Sekali: Tuntas',
            'ulasan_at' => Carbon::now(),
        ]);
        Assign_Komplain::create([
            'permintaan_id' => $mine->id,
            'user_id' => $teknisi->id,
            'status' => 1,
            'proses_at' => Carbon::now()->subHours(2),
            'selesai_at' => Carbon::now()->subHour(),
            'is_end' => 1,
            'rating' => 5,
            'ulasan' => 'Baik Sekali: Tuntas',
            'ulasan_at' => Carbon::now(),
        ]);

        $theirs = Permintaan_komplain::create([
            'ticket_no' => 'V3OTH' . rand(100, 999),
            'unit_kerja' => 'IGD',
            'permintaan' => 'Hardware',
            'pic' => $pelapor->name,
            'no_telepon' => '081234567890',
            'kerusakan' => 'WiFi mati',
            'keterangan' => 'Bukan milik teknisi ini',
            'status_id' => 4,
        ]);
        Assign_Komplain::create([
            'permintaan_id' => $theirs->id,
            'user_id' => $otherTech->id,
            'status' => 1,
            'proses_at' => Carbon::now()->subDay(),
            'selesai_at' => Carbon::now()->subHours(23),
            'is_end' => 1,
        ]);

        $response = $this->withHeaders($this->auth($teknisi))
            ->getJson('/api/v1/teknisi/riwayat')
            ->assertStatus(200);

        $tickets = collect($response->json('data.tickets'));
        $this->assertTrue($tickets->contains('ticket_no', $mine->ticket_no));
        $this->assertFalse($tickets->contains('ticket_no', $theirs->ticket_no));

        $mineRow = $tickets->firstWhere('ticket_no', $mine->ticket_no);
        $this->assertEquals(5, $mineRow['my_rating']);
        $this->assertEquals('Baik Sekali', $mineRow['my_ulasan_kategori']);
        $this->assertEquals(5.0, $response->json('data.summary.average_rating'));
        $this->assertEquals(1, $response->json('data.summary.rated'));
    }
}
