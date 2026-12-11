<?php

namespace Tests\Feature;

use App\Mail\SendMail;
use App\Models\History_permintaan;
use App\Models\Permintaan;
use App\Models\User;
use App\Support\MobileTokenManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class HelpdeskPermintaanWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private function createUser(string $prefix, int $roleId, int $isTeknisi): array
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
            'is_on_duty' => false,
        ]);
        $issued = MobileTokenManager::issue($user);

        return [$user, $issued['token']];
    }

    public function test_permintaan_workflow_proses_selesai_batal_sends_email_and_notifications(): void
    {
        Mail::fake();

        [$admin, $adminToken] = $this->createUser('AdminPerm', 1, 0);
        [$pelapor, $pelaporToken] = $this->createUser('UnitPerm', 0, 0);

        // 1. User mengajukan Permintaan IT -> status 1 + email konfirmasi otomatis
        $createRes = $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->postJson('/api/v1/permintaan', [
                'unit_kerja' => 'Instalasi Farmasi',
                'permintaan' => 'Pengembangan Aplikasi',
                'pic' => $pelapor->name,
                'email' => $pelapor->email,
                'no_telpon' => '081234567890',
                'keterangan' => 'Penambahan modul stok obat ruangan.',
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.email_sent', true);

        $ticketNo = (string) $createRes->json('data.ticket_no');
        $this->assertNotEmpty($ticketNo);

        Mail::assertSent(SendMail::class, function (SendMail $mail) use ($pelapor) {
            return $mail->hasTo($pelapor->email) && (int) $mail->data->status_id === 1;
        });

        // Non-admin ditolak (403)
        $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->postJson("/api/v1/admin/permintaan/{$ticketNo}/status", [
                'status' => 'Proses',
            ])
            ->assertStatus(403);

        // 2. Admin ubah status ke Proses + tanggal estimasi -> kirim email & notifikasi in-app
        $prosesRes = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson("/api/v1/admin/permintaan/{$ticketNo}/status", [
                'status' => 'Proses',
                'tanggal_estimasi' => '2026-12-20',
                'keterangan' => 'Sedang dikerjakan oleh tim programmer SIMRS.',
            ]);

        $prosesRes->assertStatus(200)
            ->assertJsonPath('data.status_id', 2)
            ->assertJsonPath('data.status', 'Proses')
            ->assertJsonPath('data.tanggal_estimasi', '20-12-2026')
            ->assertJsonPath('data.email_sent', true);

        Mail::assertSent(SendMail::class, function (SendMail $mail) use ($pelapor) {
            return $mail->hasTo($pelapor->email) && (int) $mail->data->status_id === 2;
        });

        // 3. Admin ubah status ke Selesai -> status_id = 3 + email terkirim
        $selesaiRes = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson("/api/v1/admin/permintaan/{$ticketNo}/status", [
                'status' => 'Selesai',
                'keterangan' => 'Modul stok obat sudah live di SIMRS.',
            ]);

        $selesaiRes->assertStatus(200)
            ->assertJsonPath('data.status_id', 3)
            ->assertJsonPath('data.status', 'Selesai')
            ->assertJsonPath('data.email_sent', true);

        Mail::assertSent(SendMail::class, function (SendMail $mail) use ($pelapor) {
            return $mail->hasTo($pelapor->email) && (int) $mail->data->status_id === 3;
        });

        // Cek status detail menampilkan 'Selesai' (bukan 'Pending' seperti komplain)
        $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->getJson("/api/v1/permintaan/status/{$ticketNo}")
            ->assertStatus(200)
            ->assertJsonPath('data.detail.status', 'Selesai')
            ->assertJsonPath('data.detail.tanggal_estimasi', '20-12-2026');

        // Status final tidak bisa diubah lagi
        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson("/api/v1/admin/permintaan/{$ticketNo}/status", [
                'status' => 'Batal',
                'keterangan' => 'Coba ubah setelah selesai',
            ])
            ->assertStatus(422);

        // 4. Uji workflow Batal pada tiket Permintaan ke-2 (wajib alasan + kirim email)
        $createRes2 = $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->postJson('/api/v1/permintaan', [
                'unit_kerja' => 'IGD',
                'permintaan' => 'Permintaan Data',
                'pic' => $pelapor->name,
                'email' => $pelapor->email,
                'no_telpon' => '081234567890',
                'keterangan' => 'Tarik data kunjungan.',
            ]);
        $ticketNo2 = (string) $createRes2->json('data.ticket_no');

        // Batal tanpa alasan ditolak (422)
        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson("/api/v1/admin/permintaan/{$ticketNo2}/status", [
                'status' => 'Batal',
                'keterangan' => '',
            ])
            ->assertStatus(422);

        // Batal dengan alasan berhasil -> status_id = 5 + email terkirim
        $batalRes = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson("/api/v1/admin/permintaan/{$ticketNo2}/status", [
                'status' => 'Batal',
                'keterangan' => 'Permintaan duplikat dengan tiket sebelumnya.',
            ]);

        $batalRes->assertStatus(200)
            ->assertJsonPath('data.status_id', 5)
            ->assertJsonPath('data.status', 'Batal')
            ->assertJsonPath('data.email_sent', true);

        Mail::assertSent(SendMail::class, function (SendMail $mail) use ($pelapor) {
            return $mail->hasTo($pelapor->email) && (int) $mail->data->status_id === 5;
        });

        // Pastikan flag is_send_email di history_permintaans terupdate menjadi 1
        $perm = Permintaan::where('ticket_no', $ticketNo2)->firstOrFail();
        $latestHistory = History_permintaan::where('permintaan_id', $perm->id)
            ->orderByDesc('id')
            ->firstOrFail();
        $this->assertSame(1, (int) $latestHistory->is_send_email);
    }
}
