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

class HelpdeskV3QrRoomTest extends TestCase
{
    use DatabaseTransactions;

    private function makeTechnician(string $name, bool $onDuty, ?Carbon $since = null): User
    {
        return User::create([
            'name' => $name,
            'username' => 'v3qr_' . uniqid(),
            'email' => 'v3qr_' . uniqid() . '@rsab.local',
            'password' => Hash::make('secret123'),
            'role_id' => 0,
            'is_teknisi' => 1,
            'is_active' => 1,
            'is_on_duty' => $onDuty,
            'on_duty_since' => $onDuty ? ($since ?? Carbon::now()) : null,
        ]);
    }

    private function auth(User $user): array
    {
        return ['Authorization' => 'Bearer ' . MobileTokenManager::issue($user)['token']];
    }

    private function firstRoom(): string
    {
        $rooms = HelpdeskTicketRules::roomOptions();
        $this->assertNotEmpty($rooms, 'Daftar ruangan resmi harus tersedia.');

        return $rooms[0];
    }

    public function test_room_sticker_is_static_and_carries_no_user_payload(): void
    {
        $room = $this->firstRoom();
        $sticker = HelpdeskTicketRules::roomStickerPayload($room, 'IGD');

        $this->assertNotNull($sticker);
        $decoded = json_decode($sticker['qr_payload'], true);
        $this->assertEquals('rsab_ruangan', $decoded['type']);
        $this->assertEquals(1, $decoded['v']);
        $this->assertEquals($room, $decoded['ruangan']);
        $this->assertEquals('IGD', $decoded['unit_kerja']);
        foreach (['pelapor', 'teknisi_id', 'sig', 'generated_at'] as $forbidden) {
            $this->assertArrayNotHasKey($forbidden, $decoded);
        }
        $this->assertEquals(8, strlen($sticker['kode']));

        $viewer = $this->makeTechnician('Viewer QR', false);
        $response = $this->withHeaders($this->auth($viewer))
            ->getJson('/api/v1/qr/ruangan?ruangan=' . urlencode($room))
            ->assertStatus(200);
        $rooms = collect($response->json('data.rooms'))->pluck('ruangan')->all();
        $this->assertContains($room, $rooms);
    }

    public function test_scan_resolves_on_duty_technician_on_the_server(): void
    {
        User::where('is_on_duty', true)->update(['is_on_duty' => false, 'on_duty_since' => null]);

        $room = $this->firstRoom();
        $onDuty = $this->makeTechnician('On Duty Utama', true);
        $offDuty = $this->makeTechnician('Off Duty', false);

        $sticker = HelpdeskTicketRules::roomStickerPayload($room);
        $tampered = json_decode($sticker['qr_payload'], true);
        $tampered['teknisi_id'] = $offDuty->id;
        $tampered['pelapor'] = ['user_id' => 999, 'unit_kerja' => 'Palsu'];

        $response = $this->withHeaders($this->auth($onDuty))
            ->postJson('/api/v1/qr/ruangan/scan', [
                'qr_payload' => json_encode($tampered),
            ])->assertStatus(200)
            ->assertJsonPath('data.ruangan', $room)
            ->assertJsonPath('data.officer_id', $onDuty->id)
            ->assertJsonPath('data.officer_name', $onDuty->name)
            ->assertJsonPath('data.is_on_duty', true);

        $this->assertEquals($onDuty->id, $response->json('data.officer.id'));
        $this->assertArrayNotHasKey('pelapor', $response->json('data'));

        $dutyQr = HelpdeskTicketRules::buildOnDutyQrPayload();
        $this->withHeaders($this->auth($onDuty))
            ->postJson('/api/v1/qr/ruangan/scan', [
                'qr_payload' => $dutyQr['qr_payload'],
            ])->assertStatus(200)
            ->assertJsonPath('data.officer_name', $dutyQr['primary_officer']['name'])
            ->assertJsonPath('data.kode', 'DUTY-QR');
    }

    public function test_scan_without_on_duty_technician_returns_no_officer(): void
    {
        User::where('is_on_duty', true)->update(['is_on_duty' => false, 'on_duty_since' => null]);
        $room = $this->firstRoom();
        $sticker = HelpdeskTicketRules::roomStickerPayload($room);
        $viewer = $this->makeTechnician('Viewer Tanpa Petugas', false);

        $this->withHeaders($this->auth($viewer))
            ->postJson('/api/v1/qr/ruangan/scan', ['qr_payload' => $sticker['qr_payload']])
            ->assertStatus(200)
            ->assertJsonPath('data.officer', null)
            ->assertJsonPath('data.is_on_duty', false);
    }

    public function test_komplain_assigns_server_selected_officer_and_ignores_spoofed_id(): void
    {
        User::where('is_on_duty', true)->update(['is_on_duty' => false, 'on_duty_since' => null]);

        $room = $this->firstRoom();
        $onDuty = $this->makeTechnician('Petugas Bertugas', true);
        $spoofed = $this->makeTechnician('Petugas Disalahgunakan', false);
        $pelapor = $this->makeTechnician('Pelapor QR', false);

        $queued = $this->withHeaders($this->auth($pelapor))
            ->postJson('/api/v1/komplain', [
                'permintaan' => 'Hardware',
                'no_telepon' => '081234567890',
                'kerusakan' => 'Printer macet jarak jauh',
                'keterangan' => 'Lapor tanpa QR -> masuk antrean teknisi',
                'ruangan' => $room,
                'assigned_teknisi_id' => $spoofed->id,
            ])->assertStatus(201);

        $queuedTicket = Permintaan_komplain::where('ticket_no', $queued->json('data.ticket_no'))->firstOrFail();
        $this->assertEquals(HelpdeskTicketRules::STATUS_DIBUAT_ID, (int) $queuedTicket->status_id);
        $this->assertFalse(Assign_Komplain::where('permintaan_id', $queuedTicket->id)->exists());

        $dutyQr = HelpdeskTicketRules::buildOnDutyQrPayload();
        $expectedOfficerId = (int) $dutyQr['primary_officer']['id'];
        $response = $this->withHeaders($this->auth($pelapor))
            ->postJson('/api/v1/komplain', [
                'permintaan' => 'Hardware',
                'no_telepon' => '081234567890',
                'kerusakan' => 'Printer macet on-site',
                'keterangan' => 'Uji QR Petugas HMAC valid',
                'ruangan' => $room,
                'qr_payload' => $dutyQr['qr_payload'],
                'assigned_teknisi_id' => $spoofed->id,
            ])->assertStatus(201);

        $ticket = Permintaan_komplain::where('ticket_no', $response->json('data.ticket_no'))->firstOrFail();
        $this->assertEquals(HelpdeskTicketRules::STATUS_PROSES_ID, (int) $ticket->status_id);

        $assign = Assign_Komplain::where('permintaan_id', $ticket->id)->firstOrFail();
        $this->assertEquals($expectedOfficerId, (int) $assign->user_id);
        $this->assertNotEquals($spoofed->id, (int) $assign->user_id);
        $this->assertNotNull($assign->proses_at);
    }

    public function test_off_duty_qr_is_rejected_on_scan_and_falls_back_to_queue_on_submit(): void
    {
        User::where('is_on_duty', true)->update(['is_on_duty' => false, 'on_duty_since' => null]);

        $room = $this->firstRoom();
        $officer = $this->makeTechnician('Teknisi Shift Pagi', true);
        $pelapor = $this->makeTechnician('Pelapor Uji QR', false);

        $dutyQr = HelpdeskTicketRules::buildOnDutyQrPayload();
        $this->assertEquals($officer->id, (int) $dutyQr['primary_officer']['id']);

        $officer->forceFill(['is_on_duty' => false, 'on_duty_since' => null])->save();

        $this->withHeaders($this->auth($pelapor))
            ->postJson('/api/v1/qr/ruangan/scan', ['qr_payload' => $dutyQr['qr_payload']])
            ->assertStatus(422);

        $this->withHeaders($this->auth($pelapor))
            ->postJson('/api/v1/qr/verify', ['qr_payload' => $dutyQr['qr_payload']])
            ->assertStatus(422);

        $res = $this->withHeaders($this->auth($pelapor))
            ->postJson('/api/v1/komplain', [
                'permintaan' => 'Hardware',
                'no_telepon' => '081234567890',
                'kerusakan' => 'Scanner barcode error',
                'keterangan' => 'Uji fallback Off-Duty QR',
                'ruangan' => $room,
                'qr_payload' => $dutyQr['qr_payload'],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.assigned_officer', null);

        $this->assertNotEmpty($res->json('data.qr_fallback_reason'));

        $ticket = Permintaan_komplain::where('ticket_no', $res->json('data.ticket_no'))->firstOrFail();
        $this->assertEquals(HelpdeskTicketRules::STATUS_DIBUAT_ID, (int) $ticket->status_id);
        $this->assertFalse(Assign_Komplain::where('permintaan_id', $ticket->id)->exists());
    }
}
