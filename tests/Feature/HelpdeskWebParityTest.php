<?php

namespace Tests\Feature;

use App\Mail\SendMail;
use App\Models\History_permintaan;
use App\Models\Permintaan;
use App\Models\User;
use App\Support\MobileTokenManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HelpdeskWebParityTest extends TestCase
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

    public function test_admin_can_upload_result_files_when_completing_permintaan(): void
    {
        Mail::fake();
        Storage::fake('public');

        [$admin, $adminToken] = $this->createUser('AdminRes', 1, 0);
        [$pelapor, $pelaporToken] = $this->createUser('UnitRes', 0, 0);

        $createRes = $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->postJson('/api/v1/permintaan', [
                'unit_kerja' => 'Instalasi Rekam Medis',
                'permintaan' => 'Permintaan Data',
                'pic' => $pelapor->name,
                'email' => $pelapor->email,
                'no_telpon' => '081234567890',
                'keterangan' => 'Minta rekap laporan bulanan pasien.',
            ]);

        $createRes->assertStatus(201);
        $ticketNo = (string) $createRes->json('data.ticket_no');

        $pdfFile = UploadedFile::fake()->create('hasil_rekap.pdf', 120, 'application/pdf');

        $res = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->post("/api/v1/admin/permintaan/{$ticketNo}/status", [
                'status' => 'Selesai',
                'keterangan' => 'Laporan bulanan terlampir.',
                'file_upload' => [$pdfFile],
            ], ['Accept' => 'application/json']);

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'Selesai')
            ->assertJsonPath('data.email_sent', true);

        $files = $res->json('data.files');
        $this->assertIsArray($files);
        $this->assertCount(1, $files);
        Storage::disk('public')->assertExists($files[0]);

        $perm = Permintaan::where('ticket_no', $ticketNo)->firstOrFail();
        $latestHistory = History_permintaan::where('permintaan_id', $perm->id)
            ->orderByDesc('id')
            ->firstOrFail();
        $this->assertNotEmpty($latestHistory->file);

        Mail::assertSent(SendMail::class, function (SendMail $mail) use ($pelapor) {
            return $mail->hasTo($pelapor->email) && (int) $mail->data->status_id === 3;
        });
    }

    public function test_master_aplikasi_crud_and_public_catalog(): void
    {
        [$admin, $adminToken] = $this->createUser('AdminApp', 1, 0);
        [$user, $userToken] = $this->createUser('UserApp', 0, 0);

        $uniqueName = 'SIMRS QA Parity ' . uniqid();

        // Non-admin blocked from creating app
        $this->withHeader('Authorization', "Bearer {$userToken}")
            ->postJson('/api/v1/admin/aplikasi', [
                'nama_aplikasi' => $uniqueName,
            ])
            ->assertStatus(403);

        // Admin creates app
        $createRes = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson('/api/v1/admin/aplikasi', [
                'nama_aplikasi' => $uniqueName,
                'url' => 'https://simrs.rsabhk.co.id/qa-parity',
                'keterangan' => 'Aplikasi uji parity web-mobile.',
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.nama_aplikasi', $uniqueName);

        $appId = (int) $createRes->json('data.id');
        $this->assertGreaterThan(0, $appId);

        // Public catalog returns newly created app with search filter
        $publicRes = $this->getJson('/api/v1/aplikasi?search=' . urlencode($uniqueName));
        $publicRes->assertStatus(200)
            ->assertJsonPath('success', true);
        $this->assertNotEmpty($publicRes->json('data'));

        // Admin updates app
        $updatedName = $uniqueName . ' Updated';
        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->putJson("/api/v1/admin/aplikasi/{$appId}", [
                'nama_aplikasi' => $updatedName,
                'url' => 'https://simrs.rsabhk.co.id/qa-parity-v2',
                'keterangan' => 'Deskripsi diperbarui.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.nama_aplikasi', $updatedName);

        // Admin deletes app
        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->deleteJson("/api/v1/admin/aplikasi/{$appId}")
            ->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    public function test_import_komplain_and_serenic_encounter_validation_and_rbac(): void
    {
        [$admin, $adminToken] = $this->createUser('AdminImp', 1, 0);
        [$user, $userToken] = $this->createUser('UserImp', 0, 0);

        // Non-admin blocked from import & serenic encounter
        $this->withHeader('Authorization', "Bearer {$userToken}")
            ->postJson('/api/v1/admin/komplain/import', [])
            ->assertStatus(403);

        $this->withHeader('Authorization', "Bearer {$userToken}")
            ->postJson('/api/v1/admin/serenic/post-encounter', [
                'noregistrasi' => ['REG001'],
            ])
            ->assertStatus(403);

        // Admin validation checks
        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson('/api/v1/admin/komplain/import', [])
            ->assertStatus(422);

        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson('/api/v1/admin/serenic/post-encounter', [])
            ->assertStatus(422);

        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson('/api/v1/admin/serenic/update-encounter', [])
            ->assertStatus(422);
    }

    public function test_web_komplain_workflow_ulasan_before_selesai_and_user_complete_via_phone_4_digits(): void
    {
        [$teknisi, $teknisiToken] = $this->createUser('TekWeb', 0, 1);
        [$pelapor, $pelaporToken] = $this->createUser('PelWeb', 0, 0);

        // 1. Teknisi (is_teknisi=1) bisa membuka Dashboard Admin (unified staff role seperti Web)
        $this->withHeader('Authorization', "Bearer {$teknisiToken}")
            ->getJson('/api/v1/admin/dashboard-komplain?bulan=' . now()->format('Y-m'))
            ->assertStatus(200);

        // 2. User buat Komplain #1 -> selesai mandiri via 4 digit terakhir No. HP -> status 7
        $k1 = $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->postJson('/api/v1/komplain', [
                'permintaan' => 'Hardware',
                'no_telepon' => '081234567890',
                'kerusakan' => 'Mouse tidak bergerak',
                'keterangan' => 'Kabel longgar',
                'unit_kerja_internal' => 'IGD',
                'pic_internal' => $pelapor->name,
            ])
            ->assertStatus(201);
        $ticket1 = (string) $k1->json('data.ticket_no');

        // 4 digit salah -> 422
        $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->postJson("/api/v1/komplain/{$ticket1}/selesai-user", [
                'validasi_nohp' => '1111',
                'keterangan_selesai' => 'Sudah normal kembali',
            ])
            ->assertStatus(422);

        // 4 digit benar (7890) -> 200, status_id = 7 (Selesai By User, selaras Web)
        $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->postJson("/api/v1/komplain/{$ticket1}/selesai-user", [
                'validasi_nohp' => '7890',
                'keterangan_selesai' => 'Kabel sudah terpasang kembali dengan baik',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 7)
            ->assertJsonPath('data.status', 'Selesai By User');

        // 3. Flow Web v4: Dibuat (1) -> Penugasan (8 Ditugaskan) -> Mulai Proses (2) -> Selesai (4 / Menunggu Rating) -> User isi ulasan
        $k2 = $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->postJson('/api/v1/komplain', [
                'permintaan' => 'Jaringan',
                'no_telepon' => '081299994321',
                'kerusakan' => 'WiFi putus',
                'keterangan' => 'Tidak bisa akses SIMRS',
                'unit_kerja_internal' => 'Instalasi Farmasi',
                'pic_internal' => $pelapor->name,
            ])
            ->assertStatus(201);
        $ticket2 = (string) $k2->json('data.ticket_no');

        $this->withHeader('Authorization', "Bearer {$teknisiToken}")
            ->postJson("/api/v1/admin/komplain/{$ticket2}/tindak-lanjut", [
                'status_id' => 8,
                'teknisi_ids' => [$teknisi->id],
                'catatan' => 'Penugasan switch lantai 2',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 8)
            ->assertJsonPath('data.can_review', false);

        $this->withHeader('Authorization', "Bearer {$teknisiToken}")
            ->postJson("/api/v1/komplain/{$ticket2}/mulai-proses")
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 2);

        // User belum bisa isi ulasan saat status masih Proses (2) -> 422
        $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->postJson("/api/v1/komplain/{$ticket2}/ulasan", [
                'rating' => 5,
                'ulasan_kategori' => 'Baik Sekali',
                'ulasan' => 'Belum selesai kok',
            ])
            ->assertStatus(422);

        // Teknisi tandai selesai -> status 4 (display_status = Menunggu Rating) & can_review = true
        $this->withHeader('Authorization', "Bearer {$teknisiToken}")
            ->postJson("/api/v1/admin/komplain/{$ticket2}/tindak-lanjut", [
                'status_id' => 4,
                'catatan' => 'Koneksi jaringan sudah stabil',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 4)
            ->assertJsonPath('data.display_status', 'Menunggu Rating')
            ->assertJsonPath('data.can_review', true);

        // User isi ulasan -> tersimpan di permintaan_komplains & assign_komplains (is_end=1), display_status = Selesai
        $this->withHeader('Authorization', "Bearer {$pelaporToken}")
            ->postJson("/api/v1/komplain/{$ticket2}/ulasan", [
                'rating' => 5,
                'ulasan_kategori' => 'Baik Sekali',
                'ulasan' => 'Penanganan sangat cepat',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status_id', 4)
            ->assertJsonPath('data.display_status', 'Selesai')
            ->assertJsonPath('data.has_ulasan', true);
    }

    public function test_admin_toggle_user_active_and_aplikasi_file_uploads_with_secure_download(): void
    {
        Storage::fake('public');

        [$admin, $adminToken] = $this->createUser('AdminTog', 1, 0);
        [$target, $targetToken] = $this->createUser('TargetTog', 0, 0);

        // Pelapor ditolak 403
        $this->withHeader('Authorization', "Bearer {$targetToken}")
            ->patchJson("/api/v1/admin/users/{$admin->id}/toggle-active")
            ->assertStatus(403);

        // Admin tidak boleh menonaktifkan dirinya sendiri (422)
        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->patchJson("/api/v1/admin/users/{$admin->id}/toggle-active")
            ->assertStatus(422);

        // Admin menonaktifkan target -> is_active = 0 dan token target langsung hangus (401)
        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->patchJson("/api/v1/admin/users/{$target->id}/toggle-active")
            ->assertStatus(200)
            ->assertJsonPath('data.is_active', 0);

        $this->withHeader('Authorization', "Bearer {$targetToken}")
            ->getJson('/api/v1/me')
            ->assertStatus(401);

        // Aktifkan kembali -> is_active = 1
        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->patchJson("/api/v1/admin/users/{$target->id}/toggle-active")
            ->assertStatus(200)
            ->assertJsonPath('data.is_active', 1);

        // Upload Aplikasi SIMRS lengkap dengan gambar & file juknis PDF
        $img = UploadedFile::fake()->create('thumb.png', 50, 'image/png');
        $pdf = UploadedFile::fake()->create('juknis_simrs.pdf', 120, 'application/pdf');

        $appRes = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->post('/api/v1/admin/aplikasi', [
                'nama_aplikasi' => 'SIMRS Upload QA ' . uniqid(),
                'url' => 'https://simrs.rsabhk.co.id/upload-qa',
                'keterangan' => 'Dengan gambar dan juknis',
                'gambar' => $img,
                'file_juknis' => $pdf,
            ], ['Accept' => 'application/json']);

        $appRes->assertStatus(201)
            ->assertJsonPath('success', true);

        $juknisPath = (string) $appRes->json('data.file_juknis');
        $this->assertNotEmpty($juknisPath);
        Storage::disk('public')->assertExists($juknisPath);

        // Path traversal ditolak 422
        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->getJson('/api/v1/files/download?path=../.env')
            ->assertStatus(422);

        // Unduh lampiran valid sukses 200
        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->get('/api/v1/files/download?path=' . urlencode($juknisPath))
            ->assertStatus(200);
    }
}
