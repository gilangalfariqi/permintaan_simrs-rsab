<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Mail\SendMail;
use App\Models\Assign_Komplain;
use App\Models\Email_error_log;
use App\Models\History_permintaan;
use App\Models\History_permintaan_komplain;
use App\Models\Permintaan;
use App\Models\Permintaan_komplain;
use App\Models\Status_permintaan;
use App\Models\User;
use App\Support\HelpdeskTicketRules;
use App\Support\MobileProfileStore;
use App\Support\MobileRoles;
use App\Support\MobileTokenManager;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

trait InteractsWithHelpdeskTickets
{
    protected function mobileStorageDisk(): string
    {
        $configured = trim((string) env('MOBILE_STORAGE_DISK', 'public'));
        return $configured !== '' ? $configured : 'public';
    }

    /**
     * @return list<array{name: string, path: string, url: string}>
     */
    protected function serializeAttachmentList(mixed $raw): array
    {
        if (empty($raw)) {
            return [];
        }
        $list = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (!is_array($list)) {
            $single = trim((string) $raw);
            $list = $single !== '' ? [$single] : [];
        }

        $out = [];
        foreach ($list as $item) {
            $path = trim((string) $item);
            if ($path === '') {
                continue;
            }
            $out[] = [
                'name' => basename($path),
                'path' => $path,
                'url' => url('/api/v1/files/download?path=' . urlencode($path)),
            ];
        }
        return $out;
    }

    protected function writePendingNoteTxtFile(Permintaan_komplain $ticket, string $actorName, string $catatan, Carbon $timestamp): void
    {
        try {
            $safeNo = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $ticket->ticket_no) ?: 'ticket';
            $relativePath = "catatan_komplain/{$safeNo}.txt";
            $content = $this->buildPendingNoteTxtContent($ticket, $actorName, $catatan, $timestamp);
            Storage::disk('public')->put($relativePath, $content);
        } catch (\Throwable) {
            // Jangan gagalkan transaksi DB bila storage file gagal ditulis
        }
    }

    protected function buildPendingNoteTxtContent(
        Permintaan_komplain $ticket,
        ?string $latestActor = null,
        ?string $latestNote = null,
        ?Carbon $latestTime = null
    ): string {
        $lines = [
            '============================================================',
            'CATATAN KENDALA TIKET KOMPLAIN IT — RSAB HARAPAN KITA',
            '============================================================',
            "No. Tiket   : {$ticket->ticket_no}",
            "Unit Kerja  : {$ticket->unit_kerja}",
            "Pelapor     : {$ticket->pic}",
            "Kerusakan   : {$ticket->kerusakan}",
            '------------------------------------------------------------',
            'RIWAYAT CATATAN BELUM TERSELESAIKAN (PENDING):',
            '',
        ];

        $histories = History_permintaan_komplain::with('user:id,name')
            ->where('permintaan_id', $ticket->id)
            ->where('status_id', HelpdeskTicketRules::STATUS_PENDING_ID)
            ->orderBy('id', 'asc')
            ->get();

        if ($histories->isEmpty() && $latestNote !== null) {
            $timeStr = ($latestTime ?? Carbon::now())->format('d-m-Y H:i:s');
            $lines[] = "[{$timeStr}] {$latestActor}: {$latestNote}";
        } else {
            foreach ($histories as $idx => $row) {
                $num = $idx + 1;
                $author = $row->user?->name ?? 'Teknisi IT';
                $timeStr = $row->created_at ? (string) $row->created_at : '-';
                $lines[] = "{$num}. [{$timeStr}] {$author}";
                $lines[] = "   Kendala: {$row->keterangan}";
                $lines[] = '';
            }
        }

        if ($histories->isEmpty() && $latestNote === null && !empty($ticket->keterangan_pending)) {
            $lines[] = "[{$ticket->pending_at}] Teknisi IT: {$ticket->keterangan_pending}";
        }

        $lines[] = '============================================================';
        return implode("\n", $lines) . "\n";
    }

    protected function isKomplainOwnedByViewer(Permintaan_komplain $ticket, User $viewer): bool
    {
        if (MobileRoles::isStaff($viewer)) {
            return true;
        }
        $pic = mb_strtolower(trim((string) ($ticket->pic ?? '')));
        if ($pic === '') {
            return false;
        }
        return in_array($pic, MobileProfileStore::identityNamesForUser($viewer), true);
    }

    protected function isPermintaanOwnedByViewer(Permintaan $ticket, User $viewer): bool
    {
        if (MobileRoles::isStaff($viewer)) {
            return true;
        }
        $email = mb_strtolower(trim((string) ($ticket->email ?? '')));
        $pic = mb_strtolower(trim((string) ($ticket->pic ?? '')));
        if ($email !== '' && $email === mb_strtolower(trim((string) ($viewer->email ?? '')))) {
            return true;
        }
        return $pic !== '' && in_array($pic, MobileProfileStore::identityNamesForUser($viewer), true);
    }

    /**
     * Respons error 500 aman: catat detail exception di server log, tetapi jangan
     * bocorkan pesan SQL/PDO mentah ke client pada mode production (`APP_DEBUG=false`).
     */
    protected function serverErrorResponse(string $publicMessage, \Throwable $e): JsonResponse
    {
        Log::error($publicMessage, [
            'exception' => $e::class,
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ]);

        $clientMessage = config('app.debug')
            ? "{$publicMessage}: {$e->getMessage()}"
            : "{$publicMessage}. Silakan coba lagi atau hubungi Admin IT.";

        return response()->json([
            'success' => false,
            'message' => $clientMessage,
            'data' => null,
            'meta' => null,
        ], 500);
    }

    protected function currentMobileUserId(Request $request): ?int
    {
        $user = MobileTokenManager::verify($request->bearerToken());

        return $user ? (int) $user->id : null;
    }

    protected function safeStatuses(string $modelClass): array
    {
        try {
            $rows = $modelClass::orderBy('id', 'asc')
                ->get(['id', 'status as name'])
                ->toArray();
            if (!empty($rows)) {
                return $rows;
            }
        } catch (\Throwable) {
            // fallback ke daftar status kanonis di bawah
        }

        return [
            ['id' => 1, 'name' => 'Dibuat'],
            ['id' => 2, 'name' => 'Proses'],
            ['id' => 3, 'name' => 'Pending'],
            ['id' => 4, 'name' => 'Selesai'],
            ['id' => 5, 'name' => 'Batal'],
            ['id' => 6, 'name' => 'Hangus/Expired'],
            ['id' => 7, 'name' => 'Selesai By User'],
            ['id' => 8, 'name' => 'Ditugaskan'],
        ];
    }

    protected function statusNameFromId(?int $statusId): string
    {
        return match ($statusId) {
            1 => 'Dibuat',
            2 => 'Proses',
            3 => 'Pending',
            4 => 'Selesai',
            5 => 'Batal',
            6 => 'Hangus/Expired',
            7 => 'Selesai By User',
            8 => 'Ditugaskan',
            default => 'Dibuat',
        };
    }

    protected function permintaanStatusNameFromId(?int $statusId): string
    {
        return match ($statusId) {
            1 => 'Dibuat',
            2 => 'Proses',
            3 => 'Selesai',
            4 => 'Ditolak',
            5 => 'Batal',
            6 => 'Hangus/Expired',
            default => 'Dibuat',
        };
    }

    /**
     * @return array{email_sent: bool, email_to: ?string, email_error: ?string}
     */
    protected function sendPermintaanStatusEmail(
        History_permintaan $history,
        Permintaan $permintaan,
        string $statusLabel
    ): array {
        $to = trim((string) ($permintaan->email ?? ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return [
                'email_sent' => false,
                'email_to' => $to !== '' ? $to : null,
                'email_error' => 'Alamat email pemohon tidak valid atau kosong.',
            ];
        }

        $statusModel = new Status_permintaan();
        $statusModel->id = (int) $history->status_id;
        $statusModel->status = $statusLabel;

        $history->setRelation('permintaan', $permintaan);
        $history->setRelation('status', $statusModel);

        try {
            Mail::to($to)->send(new SendMail($history));
            $history->update(['is_send_email' => 1]);

            return [
                'email_sent' => true,
                'email_to' => $to,
                'email_error' => null,
            ];
        } catch (\Throwable $e) {
            try {
                Email_error_log::create([
                    'email_tujuan' => $to,
                    'history_id' => $history->id,
                    'error' => mb_substr($e->getMessage(), 0, 1000),
                ]);
            } catch (\Throwable) {
                // Abaikan bila tabel log email belum tersedia di environment uji.
            }

            return [
                'email_sent' => false,
                'email_to' => $to,
                'email_error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Serialisasi komplain lengkap dengan siklus per-teknisi Web RSAB terbaru
     * (`assign_komplains.proses_at`, `selesai_at`, `is_end`, `rating`).
     */
    protected function serializeKomplain(Permintaan_komplain $k, ?User $viewer = null): array
    {
        $exp = HelpdeskTicketRules::evaluateAndEnforceExpiration($k, true);
        $statusId = (int) $k->status_id;

        $statusName = null;
        if (!$exp['is_expired']) {
            try {
                $statusName = $k->relationLoaded('status') ? $k->status?->status : null;
            } catch (\Throwable) {
                $statusName = null;
            }
        }
        $statusName ??= $this->statusNameFromId($statusId ?: null);

        $records = $k->relationLoaded('assignRecords')
            ? $k->assignRecords
            : Assign_Komplain::with('user')
                ->where('permintaan_id', $k->id)
                ->orderBy('id', 'asc')
                ->get();

        $assignRecordsList = [];
        $teknisiList = [];
        $seenTeknisiIds = [];
        $myAssign = null;

        foreach ($records as $rec) {
            $user = $rec->relationLoaded('user') ? $rec->user : User::find($rec->user_id);
            $userId = (int) $rec->user_id;
            $userName = $user
                ? MobileRoles::cleanDisplayName((string) $user->name)
                : ('Teknisi #' . $userId);
            $prosesIso = $rec->proses_at ? Carbon::parse($rec->proses_at)->toIso8601String() : null;
            $selesaiIso = $rec->selesai_at ? Carbon::parse($rec->selesai_at)->toIso8601String() : null;
            $createdIso = $rec->created_at ? Carbon::parse($rec->created_at)->toIso8601String() : null;

            $item = [
                'assign_id' => (int) $rec->id,
                'user_id' => $userId,
                'name' => $userName,
                'proses_at' => $prosesIso,
                'selesai_at' => $selesaiIso,
                'is_end' => (int) ($rec->is_end ?? 0),
                'rating' => $rec->rating === null ? null : (int) $rec->rating,
                'ulasan' => $rec->ulasan,
                'ulasan_at' => $rec->ulasan_at ? Carbon::parse($rec->ulasan_at)->toIso8601String() : null,
            ];
            $assignRecordsList[] = $item;

            if (!isset($seenTeknisiIds[$userId])) {
                $seenTeknisiIds[$userId] = true;
                $teknisiList[] = [
                    'id' => $userId,
                    'name' => $userName,
                    'assigned_at' => $prosesIso ?? $createdIso,
                    'proses_at' => $prosesIso,
                    'selesai_at' => $selesaiIso,
                    'is_end' => (int) ($rec->is_end ?? 0),
                ];
            }

            if ($viewer !== null && $userId === (int) $viewer->id) {
                $myAssign = $item;
            }
        }

        $assignedIds = array_map(fn ($t) => (int) $t['id'], $teknisiList);
        $ratingTeknisi = HelpdeskTicketRules::ratingTechnicians($k);
        $parsedUlasan = HelpdeskTicketRules::parseWebUlasan($k->ulasan);

        // Di Web: status_id = 4 && ulasan_at == null -> tombol Beri Ulasan aktif.
        // Di UI Mobile: tampilkan display_status = 'Menunggu Rating' agar user jelas
        // bahwa tiket menunggu rating, sambil tetap 100% sinkron dengan DB Web (status_id = 4).
        $awaitingUserRating = $statusId === HelpdeskTicketRules::STATUS_SELESAI_ID && $k->ulasan_at === null;
        $displayStatus = $awaitingUserRating ? 'Menunggu Rating' : $statusName;

        // Tiket selesai lama (sebelum kolom v4 `is_end` dipakai) yang sudah diberi ulasan
        // dan TIDAK ADA satupun teknisi yang pernah masuk alur v4 (`is_end = 1` / `proses_at != null`)
        // dianggap sudah ditutup tuntas. Sebaliknya, jika ada teknisi lain yang sudah `is_end = 1`,
        // maka ini tiket multi-teknisi aktif dan teknisi ke-2+ tetap wajib menandai bagiannya selesai.
        $hasAnyV4Lifecycle = false;
        foreach ($assignRecordsList as $recItem) {
            if (($recItem['is_end'] ?? 0) === 1 || ($recItem['proses_at'] ?? null) !== null) {
                $hasAnyV4Lifecycle = true;
                break;
            }
        }
        $isLegacyClosedWithoutEnd = $statusId === HelpdeskTicketRules::STATUS_SELESAI_ID
            && $myAssign !== null
            && $myAssign['is_end'] === 0
            && !$hasAnyV4Lifecycle
            && $k->ulasan_at !== null;

        // Jika tiket sudah selesai (4) tetapi teknisi yang login masih is_end == 0,
        // selaras Web tampilkan penanda belum ditutup agar teknisi bisa menyelesaikan bagiannya.
        if ($myAssign !== null
            && $statusId === HelpdeskTicketRules::STATUS_SELESAI_ID
            && $myAssign['is_end'] === 0
            && !$isLegacyClosedWithoutEnd) {
            $displayStatus = 'Belum ditutup';
        }

        $canStartProcess = !$exp['is_expired']
            && $myAssign !== null
            && $myAssign['proses_at'] === null
            && in_array($statusId, [HelpdeskTicketRules::STATUS_DITUGASKAN_ID, HelpdeskTicketRules::STATUS_PROSES_ID], true);

        $canFinishMyAssignment = !$exp['is_expired']
            && $myAssign !== null
            && $myAssign['is_end'] === 0
            && !$isLegacyClosedWithoutEnd
            && (
                ($statusId === HelpdeskTicketRules::STATUS_PROSES_ID && $myAssign['proses_at'] !== null)
                || $statusId === HelpdeskTicketRules::STATUS_SELESAI_ID
            );

        $canJoin = !$exp['is_expired']
            && $viewer !== null
            && (int) ($viewer->is_teknisi ?? 0) === 1
            && $myAssign === null
            && in_array($statusId, [
                HelpdeskTicketRules::STATUS_DITUGASKAN_ID,
                HelpdeskTicketRules::STATUS_PROSES_ID,
                HelpdeskTicketRules::STATUS_PENDING_ID,
            ], true);

        return [
            'id' => $k->id,
            'ticket_no' => $k->ticket_no,
            'unit_kerja' => $k->unit_kerja,
            'permintaan' => $k->permintaan,
            'pic' => $k->pic,
            'kerusakan' => $k->kerusakan,
            'keterangan' => $k->keterangan,
            'no_telepon' => $k->no_telepon,
            'extension' => $k->extension,
            'status_id' => $statusId,
            'status' => $statusName,
            'display_status' => $displayStatus,
            'rating' => $k->rating === null ? null : (int) $k->rating,
            'ulasan_kategori' => $parsedUlasan['kategori'],
            'ulasan' => $k->ulasan,
            'ulasan_at' => $k->ulasan_at?->toIso8601String(),
            'has_ulasan' => $k->ulasan_at !== null,
            'can_review' => !$exp['is_expired'] && $awaitingUserRating,
            'can_user_complete' => !$exp['is_expired']
                && $statusId === HelpdeskTicketRules::STATUS_DIBUAT_ID,
            'teknisi' => $teknisiList,
            'assign_records' => $assignRecordsList,
            'assigned_teknisi_ids' => $assignedIds,
            'rating_teknisi' => $ratingTeknisi,
            'my_assign_id' => $myAssign['assign_id'] ?? null,
            'my_proses_at' => $myAssign['proses_at'] ?? null,
            'my_is_end' => $myAssign['is_end'] ?? null,
            'can_start_process' => $canStartProcess,
            'can_finish_my_assignment' => $canFinishMyAssignment,
            'can_join' => $canJoin,
            'can_reopen' => $awaitingUserRating,
            'can_claim' => $statusId === HelpdeskTicketRules::STATUS_DIBUAT_ID && $assignedIds === [],
            'can_resume' => $statusId === HelpdeskTicketRules::STATUS_PENDING_ID,
            'allowed_next_statuses' => HelpdeskTicketRules::allowedTransitions($statusId),
            'proses_at' => $k->proses_at,
            'selesai_at' => $k->selesai_at,
            'pending_note' => $k->keterangan_pending,
            'pending_at' => $k->pending_at,
            'process_note' => $k->keterangan_proses,
            'cancel_note' => $k->keterangan_batal,
            'keterangan_batal' => $k->keterangan_batal,
            'expires_at' => $exp['expires_at'],
            'remaining_seconds' => $exp['remaining_seconds'],
            'is_expired' => $exp['is_expired'],
            'is_timer_paused' => $exp['is_paused'],
            'created_at' => $k->created_at,
            'updated_at' => $k->updated_at,
        ];
    }
}
