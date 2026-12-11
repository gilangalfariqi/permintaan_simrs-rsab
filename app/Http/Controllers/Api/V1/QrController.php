<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\InteractsWithHelpdeskTickets;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\HelpdeskTicketRules;
use App\Support\MobileRoles;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QrController extends Controller
{
    use InteractsWithHelpdeskTickets;

    public function qrOnDuty(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'QR petugas on-duty retrieved',
            'data' => HelpdeskTicketRules::buildOnDutyQrPayload($request->user()),
            'meta' => null,
        ]);
    }

    /**
     * Fitur 1: Verifikasi QR Petugas On-Duty (`rsab_it_duty`) dengan HMAC signature
     * dan kembalikan data petugas aktif dari database.
     */
    public function verifyDutyQr(Request $request): JsonResponse
    {
        $request->validate([
            'qr_payload' => 'required|string|max:2000',
        ], [
            'qr_payload.required' => 'Payload QR wajib diisi.',
        ]);

        $raw = (string) $request->input('qr_payload');
        $parsed = HelpdeskTicketRules::parseDutyQrPayload($raw);
        if ($parsed === null) {
            return response()->json([
                'success' => false,
                'message' => 'QR Petugas tidak valid atau tanda tangan tidak cocok.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        $officer = $parsed['teknisi_id']
            ? User::where('id', $parsed['teknisi_id'])
                ->where('is_teknisi', 1)
                ->where('is_active', 1)
                ->first(['id', 'name', 'username', 'email', 'is_on_duty', 'on_duty_since'])
            : null;

        if (!$officer) {
            $officer = HelpdeskTicketRules::resolveOnDutyTechnician();
        }

        if (!$officer) {
            return response()->json([
                'success' => false,
                'message' => 'Petugas pada QR tidak aktif atau belum ada petugas bertugas.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        $cleanOfficerName = MobileRoles::cleanDisplayName($officer->name);
        if (!$officer->is_on_duty) {
            return response()->json([
                'success' => false,
                'message' => "Petugas {$cleanOfficerName} sedang tidak bertugas (Off-Duty). Lewati QR agar tiket masuk antrean teknisi yang aktif.",
                'data' => null,
                'meta' => null,
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => "QR Petugas valid: {$cleanOfficerName}.",
            'data' => [
                'qr_payload' => $raw,
                'officer' => HelpdeskTicketRules::serializeOnDutyOfficer($officer),
                'officer_id' => (int) $officer->id,
                'officer_name' => $cleanOfficerName,
                'is_on_duty' => (bool) $officer->is_on_duty,
            ],
            'meta' => null,
        ]);
    }

    /**
     * v3 Tahap 4: daftar QR stiker ruangan. Stiker bersifat statis dan tidak
     * memuat identitas pelapor maupun teknisi.
     */
    public function qrRooms(Request $request): JsonResponse
    {
        $unitFilter = trim((string) $request->query('unit', ''));
        $roomFilter = trim((string) $request->query('ruangan', ''));

        $rooms = [];
        foreach (HelpdeskTicketRules::roomOptions() as $room) {
            if ($roomFilter !== '' && mb_stripos($room, $roomFilter) === false) {
                continue;
            }
            $sticker = HelpdeskTicketRules::roomStickerPayload($room, $unitFilter !== '' ? $unitFilter : null);
            if ($sticker !== null) {
                $rooms[] = $sticker;
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'QR ruangan berhasil diambil.',
            'data' => ['rooms' => $rooms],
            'meta' => [
                'count' => count($rooms),
                'filters' => ['unit' => $unitFilter, 'ruangan' => $roomFilter],
            ],
        ]);
    }

    /**
     * v3 Tahap 4: validasi QR stiker ruangan (`rsab_ruangan`) maupun QR Petugas On-Duty (`rsab_it_duty`).
     * Petugas on-duty tetap diverifikasi & diputuskan oleh server.
     */
    public function scanRoomQr(Request $request): JsonResponse
    {
        $request->validate([
            'qr_payload' => 'required|string|max:2000',
        ], [
            'qr_payload.required' => 'Payload QR wajib diisi.',
        ]);

        $rawPayload = (string) $request->input('qr_payload');
        $parsedRoom = HelpdeskTicketRules::parseRoomQrPayload($rawPayload);
        if ($parsedRoom !== null) {
            $sticker = HelpdeskTicketRules::roomStickerPayload($parsedRoom['ruangan'], $parsedRoom['unit_kerja']);
            $officer = HelpdeskTicketRules::resolveOnDutyTechnician($parsedRoom['ruangan']);

            $cleanOfficerName = $officer ? MobileRoles::cleanDisplayName($officer->name) : null;
            return response()->json([
                'success' => true,
                'message' => $cleanOfficerName
                    ? "Petugas on-duty: {$cleanOfficerName}."
                    : 'Belum ada petugas on-duty. Petugas akan ditentukan sistem.',
                'data' => [
                    'ruangan' => $parsedRoom['ruangan'],
                    'unit_kerja' => $parsedRoom['unit_kerja'],
                    'kode' => $sticker['kode'] ?? null,
                    'officer' => HelpdeskTicketRules::serializeOnDutyOfficer($officer),
                    'officer_id' => $officer ? (int) $officer->id : null,
                    'officer_name' => $cleanOfficerName,
                    'is_on_duty' => $officer !== null,
                ],
                'meta' => null,
            ]);
        }

        $parsedDuty = HelpdeskTicketRules::parseDutyQrPayload($rawPayload);
        if ($parsedDuty !== null) {
            $officer = null;
            if ($parsedDuty['teknisi_id']) {
                $officer = User::where('id', $parsedDuty['teknisi_id'])
                    ->where('is_teknisi', 1)
                    ->where('is_active', 1)
                    ->first(['id', 'name', 'username', 'email', 'is_on_duty', 'on_duty_since']);
            }
            if (!$officer) {
                $officer = HelpdeskTicketRules::resolveOnDutyTechnician(null, $parsedDuty['teknisi_id']);
            }
            if (!$officer) {
                return response()->json([
                    'success' => false,
                    'message' => 'Petugas pada QR tidak ditemukan atau sudah tidak aktif.',
                    'data' => null,
                    'meta' => null,
                ], 422);
            }
            $cleanOfficerName = MobileRoles::cleanDisplayName($officer->name);
            if (!$officer->is_on_duty) {
                return response()->json([
                    'success' => false,
                    'message' => "Petugas {$cleanOfficerName} sedang tidak bertugas (Off-Duty). Lewati QR agar tiket masuk antrean teknisi yang aktif.",
                    'data' => null,
                    'meta' => null,
                ], 422);
            }

            return response()->json([
                'success' => true,
                'message' => "QR Petugas On-Duty valid: {$cleanOfficerName}.",
                'data' => [
                    'ruangan' => '',
                    'unit_kerja' => '',
                    'kode' => 'DUTY-QR',
                    'officer' => HelpdeskTicketRules::serializeOnDutyOfficer($officer),
                    'officer_id' => (int) $officer->id,
                    'officer_name' => $cleanOfficerName,
                    'is_on_duty' => true,
                ],
                'meta' => null,
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'QR bukan kode petugas atau stiker ruangan RSAB yang valid.',
            'data' => null,
            'meta' => null,
        ], 422);
    }

    public function toggleOnDuty(Request $request): JsonResponse
    {
        $request->validate([
            'is_on_duty' => 'required|boolean',
            'user_id' => 'nullable|integer|exists:users,id',
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $targetId = $request->input('user_id');
        $target = ($targetId && MobileRoles::isAdmin($actor))
            ? User::where('id', $targetId)->where('is_active', 1)->first()
            : $actor;

        if (!$target) {
            return response()->json([
                'success' => false,
                'message' => 'Petugas tidak ditemukan.',
                'data' => null,
                'meta' => null,
            ], 404);
        }

        if (!MobileRoles::isTechnician($target)) {
            return response()->json([
                'success' => false,
                'message' => 'Status on-duty hanya berlaku untuk akun Teknisi IT.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        $isOnDuty = $request->boolean('is_on_duty');
        $target->update([
            'is_on_duty' => $isOnDuty,
            'on_duty_since' => $isOnDuty ? Carbon::now() : null,
        ]);

        $cleanTargetName = MobileRoles::cleanDisplayName($target->name);
        return response()->json([
            'success' => true,
            'message' => $isOnDuty
                ? "Status bertugas diaktifkan untuk {$cleanTargetName}."
                : "Status bertugas dinonaktifkan untuk {$cleanTargetName}.",
            'data' => [
                'user_id' => (int) $target->id,
                'name' => $cleanTargetName,
                'is_on_duty' => $isOnDuty,
                'qr' => HelpdeskTicketRules::buildOnDutyQrPayload($target->fresh()),
            ],
            'meta' => null,
        ]);
    }
}
