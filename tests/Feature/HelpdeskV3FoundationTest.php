<?php

namespace Tests\Feature;

use App\Models\Assign_Komplain;
use App\Models\Permintaan;
use App\Models\Permintaan_komplain;
use App\Models\User;
use App\Support\MobileTokenManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HelpdeskV3FoundationTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(int $roleId, int $isTeknisi): User
    {
        return User::create([
            'name' => 'User ' . uniqid(),
            'username' => 'v3_' . uniqid(),
            'email' => 'v3_' . uniqid() . '@rsab.local',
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

    public function test_tickets_store_pelapor_pic_and_email_using_web_schema(): void
    {
        $pelapor = $this->makeUser(0, 0);

        $komplain = $this->withHeaders($this->auth($pelapor))->postJson('/api/v1/komplain', [
            'permintaan' => 'Hardware',
            'no_telepon' => '081234567890',
            'kerusakan' => 'Printer macet',
            'keterangan' => 'Uji kepemilikan tiket skema Web',
        ]);
        $komplain->assertStatus(201);

        $savedKomplain = Permintaan_komplain::where('ticket_no', $komplain->json('data.ticket_no'))->firstOrFail();
        $this->assertEquals($pelapor->name, $savedKomplain->pic);

        $permintaan = $this->withHeaders($this->auth($pelapor))->postJson('/api/v1/permintaan', [
            'unit_kerja' => 'IGD',
            'permintaan' => 'Pengembangan Aplikasi',
            'pic' => $pelapor->name,
            'email' => $pelapor->email,
            'no_telpon' => '081234567890',
            'keterangan' => 'Uji kepemilikan permintaan skema Web',
        ]);
        $permintaan->assertStatus(201);

        $savedPermintaan = Permintaan::where('ticket_no', $permintaan->json('data.ticket_no'))->firstOrFail();
        $this->assertEquals($pelapor->email, $savedPermintaan->email);
    }

    public function test_ticket_submission_requires_login(): void
    {
        $payload = [
            'permintaan' => 'Jaringan',
            'no_telepon' => '081234567890',
            'kerusakan' => 'WiFi mati',
            'keterangan' => 'Uji auth wajib',
        ];

        $this->postJson('/api/v1/komplain', $payload)->assertStatus(401);
        $this->getJson('/api/v1/komplain')->assertStatus(401);
        $this->getJson('/api/v1/dashboard')->assertStatus(401);

        $pelapor = $this->makeUser(0, 0);
        $this->withHeaders($this->auth($pelapor))
            ->postJson('/api/v1/komplain', $payload)
            ->assertStatus(201);
    }

    public function test_ticket_detail_is_limited_to_owner_or_it_staff(): void
    {
        $owner = $this->makeUser(0, 0);
        $other = $this->makeUser(0, 0);
        $teknisi = $this->makeUser(0, 1);

        $ticket = Permintaan_komplain::create([
            'ticket_no' => 'V3DET' . rand(100, 999),
            'unit_kerja' => 'IGD',
            'permintaan' => 'Hardware',
            'pic' => $owner->name,
            'no_telepon' => '081234567890',
            'kerusakan' => 'Printer macet',
            'keterangan' => 'Uji detail',
            'status_id' => 1,
        ]);

        $url = '/api/v1/komplain/status/' . $ticket->ticket_no;
        $this->getJson($url)->assertStatus(401);
        $this->withHeaders($this->auth($other))->getJson($url)->assertStatus(403);
        $this->withHeaders($this->auth($owner))->getJson($url)->assertStatus(200);
        $this->withHeaders($this->auth($teknisi))->getJson($url)->assertStatus(200);
    }

    public function test_rating_endpoint_requires_login_and_ticket_owner(): void
    {
        $owner = $this->makeUser(0, 0);
        $other = $this->makeUser(0, 0);

        $ticket = Permintaan_komplain::create([
            'ticket_no' => 'V3OWN' . rand(100, 999),
            'unit_kerja' => 'IGD',
            'permintaan' => 'Hardware',
            'pic' => $owner->name,
            'no_telepon' => '081234567890',
            'kerusakan' => 'Printer macet',
            'keterangan' => 'Uji rating',
            'status_id' => 4,
        ]);

        $payload = [
            'rating' => 5,
            'ulasan_kategori' => 'Baik Sekali',
            'ulasan' => 'Respons cepat',
        ];

        $this->postJson("/api/v1/komplain/{$ticket->ticket_no}/ulasan", $payload)
            ->assertStatus(401);

        $this->withHeaders($this->auth($other))
            ->postJson("/api/v1/komplain/{$ticket->ticket_no}/ulasan", $payload)
            ->assertStatus(403);

        $this->withHeaders($this->auth($owner))
            ->postJson("/api/v1/komplain/{$ticket->ticket_no}/ulasan", $payload)
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 4)
            ->assertJsonPath('data.display_status', 'Selesai');

        $ticket->refresh();
        $this->assertEquals(4, (int) $ticket->status_id);
        $this->assertEquals(5, (int) $ticket->rating);
        $this->assertEquals('Baik Sekali: Respons cepat', $ticket->ulasan);
        $this->assertNotNull($ticket->ulasan_at);
    }

    public function test_technician_and_admin_roles_are_separated(): void
    {
        $teknisi = $this->makeUser(0, 1);
        $admin = $this->makeUser(2, 0);
        $pelapor = $this->makeUser(0, 0);

        $ticket = Permintaan_komplain::create([
            'ticket_no' => 'V3ROL' . rand(100, 999),
            'unit_kerja' => 'IGD',
            'permintaan' => 'Hardware',
            'pic' => $pelapor->name,
            'no_telepon' => '081234567890',
            'kerusakan' => 'Printer macet',
            'keterangan' => 'Uji peran',
            'status_id' => 2,
        ]);
        Assign_Komplain::create([
            'permintaan_id' => $ticket->id,
            'user_id' => $teknisi->id,
            'status' => 1,
            'proses_at' => now(),
            'is_end' => 0,
        ]);

        $this->withHeaders($this->auth($teknisi))
            ->getJson('/api/v1/admin/dashboard-komplain?bulan=' . now()->format('Y-m'))
            ->assertStatus(200);
        $this->withHeaders($this->auth($teknisi))
            ->postJson("/api/v1/admin/komplain/{$ticket->ticket_no}/complete", [])
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 4)
            ->assertJsonPath('data.display_status', 'Menunggu Rating');

        $this->withHeaders($this->auth($admin))
            ->getJson('/api/v1/admin/dashboard-komplain?bulan=' . now()->format('Y-m'))
            ->assertStatus(200);

        $this->withHeaders($this->auth($pelapor))
            ->getJson('/api/v1/admin/dashboard-komplain?bulan=' . now()->format('Y-m'))
            ->assertStatus(403);
        $this->withHeaders($this->auth($pelapor))
            ->postJson('/api/v1/admin/on-duty', ['is_on_duty' => true])
            ->assertStatus(403);

        $this->withHeaders($this->auth($pelapor))
            ->putJson("/api/v1/admin/komplain/{$ticket->ticket_no}", ['kerusakan' => 'Coba ubah'])
            ->assertStatus(403);
        $this->withHeaders($this->auth($admin))
            ->putJson("/api/v1/admin/komplain/{$ticket->ticket_no}", [
                'unit_kerja' => 'Instalasi Farmasi',
                'pic' => 'Apt. Edit Admin',
                'kerusakan' => 'Printer Label Rusak',
                'keterangan' => 'Diperbarui oleh Admin IT',
                'alasan_edit' => 'Koreksi unit kerja',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.unit_kerja', 'Instalasi Farmasi');
    }
}
