<?php

namespace Tests\Feature;

use App\Models\Permintaan_komplain;
use App\Models\User;
use App\Support\MobileTokenManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HelpdeskNotificationTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(int $roleId, int $isTeknisi, string $name, bool $onDuty = false): User
    {
        $suffix = bin2hex(random_bytes(3));
        $user = User::create([
            'name' => $name,
            'username' => 'notif_' . $suffix,
            'email' => "notif_{$suffix}@rsab.local",
            'password' => Hash::make('password123'),
            'role_id' => $roleId,
            'is_teknisi' => $isTeknisi,
            'is_active' => 1,
        ]);
        if ($onDuty) {
            $user->forceFill(['is_on_duty' => true, 'on_duty_since' => now()])->save();
        }
        return $user;
    }

    private function auth(User $user): array
    {
        $issued = MobileTokenManager::issue($user);
        return ['Authorization' => 'Bearer ' . $issued['token']];
    }

    public function test_technician_status_changes_emit_notifications_across_full_web_v4_lifecycle(): void
    {
        $admin = $this->makeUser(1, 0, 'Admin Notif');
        $pelapor = $this->makeUser(0, 0, 'Pelapor Notif ' . bin2hex(random_bytes(2)));
        $teknisi = $this->makeUser(0, 1, 'Teknisi Notif ' . bin2hex(random_bytes(2)), true);

        // 1. Pelapor buat komplain -> teknisi On-Duty & Admin menerima notifikasi ticket_created
        $created = $this->withHeaders($this->auth($pelapor))
            ->postJson('/api/v1/komplain', [
                'permintaan' => 'Hardware',
                'no_telepon' => '081234567890',
                'kerusakan' => 'Printer kasir macet',
                'keterangan' => 'Kertas tersangkut saat cetak resep',
                'unit_kerja_internal' => 'Farmasi Rawat Jalan',
                'pic_internal' => $pelapor->name,
            ])
            ->assertStatus(201);
        $ticketNo = (string) $created->json('data.ticket_no');

        $techUnread = $this->withHeaders($this->auth($teknisi))
            ->getJson('/api/v1/notifications/unread-count')
            ->assertStatus(200);
        $this->assertGreaterThanOrEqual(1, (int) $techUnread->json('data.unread_count'));

        // 2. Admin menugaskan teknisi (status 8 = Ditugaskan) -> teknisi & pelapor dapat notif
        $this->withHeaders($this->auth($admin))
            ->postJson("/api/v1/admin/komplain/{$ticketNo}/tindak-lanjut", [
                'status_id' => 8,
                'teknisi_ids' => [$teknisi->id],
                'catatan' => 'Segera cek printer kasir',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 8);

        $techInbox = $this->withHeaders($this->auth($teknisi))
            ->getJson('/api/v1/notifications')
            ->assertStatus(200);
        $this->assertTrue(
            collect($techInbox->json('data.notifications'))
                ->contains(fn (array $n) => $n['type'] === 'ticket_assigned' && $n['ticket_no'] === $ticketNo)
        );

        // 3. Teknisi klik Mulai Proses (status 2 = Proses) -> pelapor menerima ticket_in_progress
        $this->withHeaders($this->auth($teknisi))
            ->postJson("/api/v1/komplain/{$ticketNo}/mulai-proses")
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 2);

        // 4. Teknisi tandai Pending (status 3) -> pelapor menerima ticket_pending
        $this->withHeaders($this->auth($teknisi))
            ->postJson("/api/v1/admin/komplain/{$ticketNo}/pending-note", [
                'catatan' => 'Menunggu roller printer dari gudang',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 3);

        // 5. Teknisi Lanjutkan (3 -> 2) -> pelapor menerima ticket_resumed
        $this->withHeaders($this->auth($teknisi))
            ->postJson("/api/v1/komplain/{$ticketNo}/lanjutkan", [
                'catatan' => 'Roller sudah datang',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 2);

        // 6. Teknisi tandai Selesai (status 4 / Menunggu Rating) -> pelapor menerima ticket_awaiting_rating
        $this->withHeaders($this->auth($teknisi))
            ->postJson("/api/v1/admin/komplain/{$ticketNo}/complete")
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 4)
            ->assertJsonPath('data.display_status', 'Menunggu Rating');

        $pelaporInbox = $this->withHeaders($this->auth($pelapor))
            ->getJson('/api/v1/notifications')
            ->assertStatus(200);
        $pelaporTypes = collect($pelaporInbox->json('data.notifications'))
            ->where('ticket_no', $ticketNo)
            ->pluck('type')
            ->all();

        $this->assertContains('ticket_status_changed', $pelaporTypes);
        $this->assertContains('ticket_in_progress', $pelaporTypes);
        $this->assertContains('ticket_pending', $pelaporTypes);
        $this->assertContains('ticket_resumed', $pelaporTypes);
        $this->assertContains('ticket_awaiting_rating', $pelaporTypes);

        // 7. Tandai 1 notifikasi dibaca & tandai semua dibaca
        $firstId = (int) $pelaporInbox->json('data.notifications.0.id');
        $this->withHeaders($this->auth($pelapor))
            ->postJson("/api/v1/notifications/{$firstId}/read")
            ->assertStatus(200)
            ->assertJsonPath('data.is_read', true);

        $this->withHeaders($this->auth($pelapor))
            ->postJson('/api/v1/notifications/read-all')
            ->assertStatus(200)
            ->assertJsonPath('data.unread_count', 0);

        // 8. Pelapor memberi rating -> teknisi menerima ticket_rated
        $this->withHeaders($this->auth($pelapor))
            ->postJson("/api/v1/komplain/{$ticketNo}/ulasan", [
                'rating' => 5,
                'ulasan_kategori' => 'Baik Sekali',
                'ulasan' => 'Mantap cepat sekali!',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.display_status', 'Selesai');

        $techAfterRate = $this->withHeaders($this->auth($teknisi))
            ->getJson('/api/v1/notifications')
            ->assertStatus(200);
        $this->assertTrue(
            collect($techAfterRate->json('data.notifications'))
                ->contains(fn (array $n) => $n['type'] === 'ticket_rated' && $n['ticket_no'] === $ticketNo)
        );
    }

    public function test_web_browser_status_change_is_detected_and_notified_to_mobile_reporter(): void
    {
        $pelapor = $this->makeUser(0, 0, 'Pelapor WebSync ' . bin2hex(random_bytes(2)));

        $created = $this->withHeaders($this->auth($pelapor))
            ->postJson('/api/v1/komplain', [
                'permintaan' => 'Jaringan',
                'no_telepon' => '081299998888',
                'kerusakan' => 'LAN mati',
                'keterangan' => 'Kabel putus',
                'unit_kerja_internal' => 'IGD',
                'pic_internal' => $pelapor->name,
            ])
            ->assertStatus(201);
        $ticketNo = (string) $created->json('data.ticket_no');

        // Polling awal mencatat snapshot status = 1 (Dibuat)
        $this->withHeaders($this->auth($pelapor))
            ->getJson('/api/v1/notifications/unread-count')
            ->assertStatus(200);

        // Simulasikan teknisi mengubah status langsung dari WEB Browser RSAB (tanpa lewat API Mobile)
        Permintaan_komplain::where('ticket_no', $ticketNo)->update([
            'status_id' => 2,
            'proses_at' => now(),
        ]);

        // Polling berikutnya otomatis mendeteksi perubahan status dari Web dan mengirim notifikasi!
        $res = $this->withHeaders($this->auth($pelapor))
            ->getJson('/api/v1/notifications')
            ->assertStatus(200);

        $this->assertTrue(
            collect($res->json('data.notifications'))
                ->contains(fn (array $n) => $n['type'] === 'ticket_in_progress' && $n['ticket_no'] === $ticketNo)
        );
    }
}
