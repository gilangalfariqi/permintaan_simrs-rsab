<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\InteractsWithHelpdeskTickets;
use App\Http\Controllers\Controller;
use App\Imports\KomplainImport;
use App\Models\Assign_Komplain;
use App\Models\History_permintaan;
use App\Models\History_permintaan_komplain;
use App\Models\Permintaan;
use App\Models\Permintaan_komplain;
use App\Models\status_permintaan_komplain;
use App\Models\User;
use App\Support\HelpdeskNotifier;
use App\Support\HelpdeskTicketRules;
use App\Support\MobileRoles;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class AdminTicketController extends Controller
{
    use InteractsWithHelpdeskTickets;

    /**
     * v3: laporan rating untuk Admin IT (ringkasan, distribusi & per teknisi).
     */
    public function adminRatingReport(Request $request): JsonResponse
    {
        $bulan = (string) $request->query('bulan', now()->format('Y-m'));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) {
            $bulan = now()->format('Y-m');
        }
        $start = Carbon::createFromFormat('!Y-m', $bulan);
        $end = $start->copy()->addMonth();

        $tickets = Permintaan_komplain::with(['assignRecords.user'])
            ->whereNotNull('ulasan_at')
            ->where('ulasan_at', '>=', $start)
            ->where('ulasan_at', '<', $end)
            ->orderBy('ulasan_at', 'desc')
            ->get();

        $distribution = array_fill_keys(['1', '2', '3', '4', '5'], 0);
        $categories = [];
        $perTechnician = [];
        $totalRating = 0;
        $ratedCount = $tickets->count();

        foreach ($tickets as $ticket) {
            $rating = (int) $ticket->rating;
            if ($rating >= 1 && $rating <= 5) {
                $distribution[(string) $rating]++;
                $totalRating += $rating;
            }
            $parsed = HelpdeskTicketRules::parseWebUlasan($ticket->ulasan);
            $rawCat = trim((string) ($parsed['kategori'] ?? ''));
            if ($rawCat === '') {
                $categories['Tanpa kategori'] = ($categories['Tanpa kategori'] ?? 0) + 1;
            } else {
                foreach (array_filter(array_map('trim', explode(',', $rawCat))) as $catPart) {
                    $categories[$catPart] = ($categories[$catPart] ?? 0) + 1;
                }
            }

            foreach (HelpdeskTicketRules::ratingTechnicians($ticket) as $technician) {
                $id = (int) $technician['id'];
                if (!isset($perTechnician[$id])) {
                    $perTechnician[$id] = [
                        'id' => $id,
                        'name' => (string) $technician['name'],
                        'count' => 0,
                        'total_rating' => 0,
                    ];
                }
                $perTechnician[$id]['count']++;
                $perTechnician[$id]['total_rating'] += ($technician['rating'] ?? $rating);
            }
        }

        $technicianSummary = array_values(array_map(static function (array $row) {
            return [
                'id' => $row['id'],
                'name' => $row['name'],
                'count' => $row['count'],
                'average_rating' => $row['count'] > 0
                    ? round($row['total_rating'] / $row['count'], 2)
                    : 0,
            ];
        }, $perTechnician));
        usort($technicianSummary, static fn ($a, $b) => $b['average_rating'] <=> $a['average_rating']);

        return response()->json([
            'success' => true,
            'message' => 'Laporan rating berhasil diambil.',
            'data' => [
                'bulan' => $bulan,
                'total_rated' => $ratedCount,
                'average_rating' => $ratedCount > 0 ? round($totalRating / $ratedCount, 2) : 0,
                'distribution' => (object) $distribution,
                'categories' => (object) $categories,
                'per_teknisi' => $technicianSummary,
                'auto_closed_unrated' => 0,
                'recent' => $tickets->take(20)->map(static function (Permintaan_komplain $t) {
                    $parsed = HelpdeskTicketRules::parseWebUlasan($t->ulasan);
                    return [
                        'ticket_no' => $t->ticket_no,
                        'unit_kerja' => $t->unit_kerja,
                        'rating' => (int) $t->rating,
                        'ulasan_kategori' => $parsed['kategori'],
                        'ulasan' => $t->ulasan,
                        'teknisi' => array_column(HelpdeskTicketRules::ratingTechnicians($t), 'name'),
                        'ulasan_at' => $t->ulasan_at?->toIso8601String(),
                    ];
                })->values()->all(),
            ],
            'meta' => null,
        ]);
    }

    /**
     * Endpoint Dashboard Komplain Admin — persis sama dengan
     * AdminPermintaanController::dashboard_komplain() pada versi web.
     */
    public function adminDashboardKomplain(Request $request): JsonResponse
    {
        $bulan = (string) $request->query('bulan', '');
        if (!$bulan || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) {
            $bulan = now()->format('Y-m');
        }

        $startDate = Carbon::createFromFormat('!Y-m', $bulan);
        $endDateExclusive = $startDate->copy()->addMonth();

        // 1 query tunggal selaras Web RSAB terbaru (`dde271b`)
        $summaryRow = DB::selectOne("
            SELECT
                COUNT(*) FILTER (WHERE status_id = 1) AS dibuat,
                COUNT(*) FILTER (WHERE status_id = 8) AS ditugaskan,
                COUNT(*) FILTER (WHERE status_id = 2) AS proses,
                COUNT(*) FILTER (WHERE status_id = 3) AS pending,
                COUNT(*) FILTER (WHERE status_id = 4 AND ulasan_at IS NULL) AS menunggu_ulasan,
                COUNT(*) FILTER (WHERE status_id IN (4, 7)) AS selesai,
                COUNT(*) AS total
            FROM permintaan_komplains
            WHERE created_at >= ? AND created_at < ?
        ", [$startDate, $endDateExclusive]);

        $summary = [
            'dibuat' => (int) ($summaryRow->dibuat ?? 0),
            'ditugaskan' => (int) ($summaryRow->ditugaskan ?? 0),
            'proses' => (int) ($summaryRow->proses ?? 0),
            'pending' => (int) ($summaryRow->pending ?? 0),
            'menunggu_ulasan' => (int) ($summaryRow->menunggu_ulasan ?? 0),
            'selesai' => (int) ($summaryRow->selesai ?? 0),
            'total' => (int) ($summaryRow->total ?? 0),
        ];

        // KPI Performa Teknisi multi-teknisi:
        // - Hasil kerja (`total_komplain`) tetap tercatat untuk setiap teknisi yang ter-assign
        //   pada tiket selesai (`status_id IN (4, 7)`), termasuk jika belum menutup bagiannya (`is_end = 0`).
        // - Rating & jumlah_ulasan HANYA masuk untuk teknisi yang menutup statusnya ke Selesai (`ak.is_end = 1`)
        //   dan menerima rating (`ak.rating`), dengan fallback `pk.rating` khusus data legacy.
        $teknisiPerforma = DB::select("
            SELECT
                u.id,
                u.name,
                COUNT(DISTINCT pk.id) AS total_komplain,
                ROUND(AVG(
                    CASE
                        WHEN ak.is_end = 1 AND ak.rating IS NOT NULL THEN ak.rating
                        WHEN ak.is_end = 1 AND ak.rating IS NULL AND pk.rating IS NOT NULL
                             AND NOT EXISTS (
                                 SELECT 1 FROM assign_komplains ak2
                                 WHERE ak2.permintaan_id = pk.id AND ak2.rating IS NOT NULL
                             ) THEN pk.rating
                        ELSE NULL
                    END
                )::numeric, 2) AS rating_rata_rata,
                COUNT(DISTINCT pk.id) FILTER (
                    WHERE ak.is_end = 1 AND (
                        ak.rating IS NOT NULL
                        OR (
                            pk.rating IS NOT NULL
                            AND NOT EXISTS (
                                SELECT 1 FROM assign_komplains ak2
                                WHERE ak2.permintaan_id = pk.id AND ak2.rating IS NOT NULL
                            )
                        )
                    )
                ) AS jumlah_ulasan,
                COUNT(*) FILTER (
                    WHERE ak.proses_at IS NOT NULL
                      AND ak.proses_at - pk.created_at < INTERVAL '15 minutes'
                ) AS kurang_15_menit,
                COUNT(*) FILTER (
                    WHERE ak.proses_at IS NOT NULL
                      AND ak.proses_at - pk.created_at >= INTERVAL '15 minutes'
                ) AS lebih_15_menit,
                COUNT(*) FILTER (
                    WHERE ak.is_end = 1
                      AND ak.selesai_at IS NOT NULL
                      AND ak.proses_at IS NOT NULL
                      AND ak.selesai_at - ak.proses_at < INTERVAL '30 minutes'
                ) AS proses_kurang_30_menit,
                COUNT(*) FILTER (
                    WHERE ak.is_end = 1
                      AND ak.selesai_at IS NOT NULL
                      AND ak.proses_at IS NOT NULL
                      AND ak.selesai_at - ak.proses_at >= INTERVAL '30 minutes'
                ) AS proses_lebih_30_menit
            FROM assign_komplains AS ak
            LEFT JOIN permintaan_komplains AS pk ON ak.permintaan_id = pk.id
            LEFT JOIN users AS u ON u.id = ak.user_id
            WHERE pk.status_id IN (4, 7)
              AND pk.created_at >= ?
              AND pk.created_at < ?
            GROUP BY u.id, u.name
            ORDER BY total_komplain DESC
        ", [$startDate, $endDateExclusive]);

        // 3. Ranking teknisi bulanan: hasil kerja tetap tercatat, rating hanya jika is_end = 1 & berhak rating
        $teknisiRanking = DB::select("
            SELECT
                u.id,
                u.name,
                COUNT(DISTINCT pk.id) AS total_komplain,
                ROUND(AVG(
                    CASE
                        WHEN ak.is_end = 1 AND ak.rating IS NOT NULL THEN ak.rating
                        WHEN ak.is_end = 1 AND ak.rating IS NULL AND pk.rating IS NOT NULL
                             AND NOT EXISTS (
                                 SELECT 1 FROM assign_komplains ak2
                                 WHERE ak2.permintaan_id = pk.id AND ak2.rating IS NOT NULL
                             ) THEN pk.rating
                        ELSE NULL
                    END
                )::numeric, 2) AS rating_rata_rata,
                COUNT(DISTINCT pk.id) FILTER (
                    WHERE ak.is_end = 1 AND (
                        ak.rating IS NOT NULL
                        OR (
                            pk.rating IS NOT NULL
                            AND NOT EXISTS (
                                SELECT 1 FROM assign_komplains ak2
                                WHERE ak2.permintaan_id = pk.id AND ak2.rating IS NOT NULL
                            )
                        )
                    )
                ) AS jumlah_ulasan,
                CASE
                    WHEN u.id IN (15, 12, 11, 10, 8) THEN 60
                    WHEN u.id IN (14, 13, 9) THEN 30
                    ELSE 60
                END AS target,
                ROUND(
                    (
                        COUNT(DISTINCT pk.id)::decimal /
                        CASE
                            WHEN u.id IN (15, 12, 11, 10, 8) THEN 60
                            WHEN u.id IN (14, 13, 9) THEN 30
                            ELSE 60
                        END
                    ) * 100,
                    1
                ) AS persentase,
                CASE
                    WHEN COUNT(DISTINCT pk.id) >=
                        CASE
                            WHEN u.id IN (15, 12, 11, 10, 8) THEN 60
                            WHEN u.id IN (14, 13, 9) THEN 30
                            ELSE 60
                        END
                    THEN 'Tercapai'
                    ELSE 'Belum Tercapai'
                END AS status_target
            FROM assign_komplains AS ak
            LEFT JOIN permintaan_komplains AS pk ON ak.permintaan_id = pk.id
            LEFT JOIN users AS u ON u.id = ak.user_id
            WHERE pk.status_id IN (4, 7)
              AND pk.created_at >= ?
              AND pk.created_at < ?
            GROUP BY u.id, u.name
            ORDER BY total_komplain DESC
        ", [$startDate, $endDateExclusive]);

        foreach ($teknisiPerforma as $row) {
            if (isset($row->name)) {
                $row->name = MobileRoles::cleanDisplayName((string) $row->name);
            }
        }
        foreach ($teknisiRanking as $row) {
            if (isset($row->name)) {
                $row->name = MobileRoles::cleanDisplayName((string) $row->name);
            }
        }

        $teknisiList = User::where('is_teknisi', 1)
            ->where('is_active', 1)
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'email'])
            ->map(static fn (User $u) => [
                'id' => $u->id,
                'name' => MobileRoles::cleanDisplayName($u->name),
                'email' => $u->email,
            ])
            ->values();

        $statuses = $this->safeStatuses(status_permintaan_komplain::class);

        $payload = [
            'bulan' => $bulan,
            'summary' => $summary,
            'teknisi_performa' => $teknisiPerforma,
            'teknisi_ranking' => $teknisiRanking,
            'teknisi_list' => $teknisiList,
            'statuses' => $statuses,
        ];
        $etag = '"' . md5(json_encode($payload)) . '"';
        if ($request->header('If-None-Match') === $etag) {
            return response()->json(null, 304)
                ->header('ETag', $etag)
                ->header('Cache-Control', 'private, max-age=10');
        }

        return response()->json([
            'success' => true,
            'message' => 'Dashboard komplain admin retrieved',
            'data' => $payload,
            'meta' => null,
        ])->header('ETag', $etag)
          ->header('Cache-Control', 'private, max-age=10');
    }

    /**
     * Hak penuh Admin IT untuk mengedit setiap data laporan komplain
     * (data pelapor/unit, detail kerusakan, status, maupun daftar teknisi)
     * dengan pencatatan audit log otomatis ke history_permintaan_komplains.
     */
    public function adminUpdateKomplain(Request $request, string $ticketNo): JsonResponse
    {
        $validated = $request->validate([
            'unit_kerja' => 'sometimes|required|string|max:150',
            'pic' => 'sometimes|required|string|max:120',
            'no_telepon' => 'sometimes|required|string|max:30',
            'extension' => 'nullable|string|max:30',
            'permintaan' => 'sometimes|required|string|max:100',
            'kerusakan' => 'sometimes|required|string|max:255',
            'keterangan' => 'sometimes|required|string|max:2000',
            'status_id' => 'sometimes|integer|in:1,2,3,4,5,6,7,8',
            'teknisi_ids' => 'nullable|array',
            'teknisi_ids.*' => 'integer|exists:users,id',
            'alasan_edit' => 'nullable|string|max:500',
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $ticket = Permintaan_komplain::with(['assignRecords.user'])
            ->where('ticket_no', $ticketNo)
            ->first();

        if (!$ticket) {
            return response()->json([
                'success' => false,
                'message' => 'Tiket komplain tidak ditemukan.',
                'data' => null,
                'meta' => null,
            ], 404);
        }

        try {
            DB::beginTransaction();

            $changedFields = [];
            $editable = ['unit_kerja', 'pic', 'no_telepon', 'extension', 'permintaan', 'kerusakan', 'keterangan', 'status_id'];
            $update = [];
            foreach ($editable as $field) {
                if (array_key_exists($field, $validated)) {
                    $newVal = $field === 'status_id'
                        ? (int) $validated[$field]
                        : (is_string($validated[$field]) ? trim($validated[$field]) : $validated[$field]);
                    if ($ticket->{$field} != $newVal) {
                        $changedFields[] = $field;
                        $update[$field] = $newVal;
                    }
                }
            }

            if ($update !== []) {
                $ticket->update($update);
            }

            if (array_key_exists('teknisi_ids', $validated) && is_array($validated['teknisi_ids'])) {
                $desiredIds = array_values(array_unique(array_map('intval', $validated['teknisi_ids'])));
                Assign_Komplain::where('permintaan_id', $ticket->id)
                    ->whereNotIn('user_id', $desiredIds)
                    ->delete();

                $existingIds = Assign_Komplain::where('permintaan_id', $ticket->id)
                    ->pluck('user_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                foreach ($desiredIds as $uid) {
                    if (!in_array($uid, $existingIds, true)) {
                        Assign_Komplain::create([
                            'permintaan_id' => $ticket->id,
                            'user_id' => $uid,
                            'status' => 1,
                            'is_end' => 0,
                        ]);
                    }
                }
                $changedFields[] = 'teknisi';
            }

            $alasan = trim((string) ($validated['alasan_edit'] ?? ''));
            $summary = $changedFields === []
                ? 'Admin melakukan peninjauan data komplain.'
                : 'Admin mengubah data: ' . implode(', ', array_unique($changedFields)) . '.';
            if ($alasan !== '') {
                $summary .= " Catatan: {$alasan}";
            }

            History_permintaan_komplain::create([
                'permintaan_id' => $ticket->id,
                'status_id' => (int) $ticket->status_id,
                'keterangan' => $summary,
                'user_input' => (int) $admin->id,
            ]);

            DB::commit();

            $ticket->load(['teknisi', 'assignRecords.user']);

            return response()->json([
                'success' => true,
                'message' => "Data tiket #{$ticket->ticket_no} berhasil diperbarui oleh Admin.",
                'data' => $this->serializeKomplain($ticket, $admin),
                'meta' => null,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return $this->serverErrorResponse('Gagal memperbarui data tiket', $e);
        }
    }

    /**
     * Workflow Permintaan Layanan IT sesuai Web RSAB:
     * User mengajukan Permintaan (status 1=Dibuat/Open) -> Admin ubah status ke
     * Proses (2), Selesai (3), atau Batal (5) -> otomatis kirim email via SendMail + notifikasi in-app.
     */
    public function adminUpdatePermintaanStatus(Request $request, string $ticketNo): JsonResponse
    {
        $request->validate([
            'status' => 'nullable|string|in:Proses,Selesai,Batal,Ditolak',
            'status_id' => 'nullable|integer|in:2,3,4,5',
            'tanggal_estimasi' => 'nullable|date_format:Y-m-d',
            'keterangan' => 'nullable|string|max:2000',
            'send_email' => 'nullable|boolean',
            'file_upload' => 'nullable|array|max:10',
            'file_upload.*' => 'file|mimes:jpg,jpeg,png,gif,webp,pdf,xls,xlsx,ppt,pptx|max:15360',
        ]);

        $permintaan = Permintaan::where('ticket_no', $ticketNo)->first();
        if (!$permintaan) {
            return response()->json([
                'success' => false,
                'message' => 'Tiket permintaan tidak ditemukan.',
                'data' => null,
                'meta' => null,
            ], 404);
        }

        $statusNameInput = trim((string) $request->input('status', ''));
        $statusId = $request->filled('status_id')
            ? (int) $request->input('status_id')
            : match (strtolower($statusNameInput)) {
                'proses' => 2,
                'selesai' => 3,
                'ditolak' => 4,
                'batal' => 5,
                default => 0,
            };

        if (!in_array($statusId, [2, 3, 4, 5], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Status permintaan harus Proses, Selesai, atau Batal.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        // Sesuai Web RSAB (`AdminPermintaanController::update_permintaan`):
        // hanya tiket Open (1) atau Proses (2) yang dapat diubah statusnya.
        if (!in_array((int) $permintaan->status_id, [1, 2], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Status Permintaan sudah final (' . $this->permintaanStatusNameFromId((int) $permintaan->status_id) . ') dan tidak dapat diubah lagi.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        $keterangan = trim((string) $request->input('keterangan', ''));
        if (in_array($statusId, [4, 5], true) && mb_strlen($keterangan) < 3) {
            return response()->json([
                'success' => false,
                'message' => 'Alasan pembatalan wajib diisi minimal 3 karakter.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        $statusLabel = $statusNameInput !== ''
            ? $statusNameInput
            : $this->permintaanStatusNameFromId($statusId);
        $shouldSendEmail = $request->has('send_email')
            ? (bool) $request->boolean('send_email')
            : true;

        try {
            $disk = $this->mobileStorageDisk();
            $savedFiles = [];
            if ($request->hasFile('file_upload')) {
                $uploaded = $request->file('file_upload');
                $fileList = is_array($uploaded) ? $uploaded : [$uploaded];
                foreach ($fileList as $file) {
                    if ($file && $file->isValid()) {
                        $savedFiles[] = $file->store('permintaan_results', $disk);
                    }
                }
            }

            DB::beginTransaction();

            $updateData = ['status_id' => $statusId];
            if ($request->filled('tanggal_estimasi')) {
                $updateData['tanggal_estimasi'] = (string) $request->input('tanggal_estimasi');
            }
            $permintaan->update($updateData);

            $history = History_permintaan::create([
                'permintaan_id' => $permintaan->id,
                'status_id' => $statusId,
                'is_send_email' => 0,
                'keterangan' => $keterangan !== ''
                    ? $keterangan
                    : "Status permintaan diperbarui ke {$statusLabel} oleh Admin IT.",
                'file' => json_encode($savedFiles),
                'user_input' => (int) ($request->user()?->id ?? -1),
            ]);

            DB::commit();

            $mailResult = $shouldSendEmail
                ? $this->sendPermintaanStatusEmail($history, $permintaan, $statusLabel)
                : ['email_sent' => false, 'email_to' => $permintaan->email, 'email_error' => null];

            $permReporterIds = HelpdeskNotifier::resolvePermintaanReporterUserIds($permintaan);
            if ($permReporterIds !== []) {
                HelpdeskNotifier::notifyUsers(
                    $permReporterIds,
                    'permintaan_status_changed',
                    "Permintaan #{$permintaan->ticket_no}: {$statusLabel}",
                    $keterangan !== ''
                        ? $keterangan
                        : "Status permintaan {$permintaan->permintaan} diperbarui ke {$statusLabel} oleh Admin IT.",
                    (string) $permintaan->ticket_no,
                    'Permintaan',
                    ['status_id' => $statusId, 'status' => $statusLabel],
                    $request->user()?->id
                );
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('helpdesk_audit_logs')) {
                DB::table('helpdesk_audit_logs')->insert([
                    'actor_user_id' => $request->user()?->id,
                    'actor_name' => $request->user()?->name ?? 'Admin IT',
                    'action' => 'permintaan_status_updated',
                    'target_type' => 'permintaan',
                    'target_id' => $permintaan->ticket_no,
                    'details' => json_encode([
                        'status_id' => $statusId,
                        'status' => $statusLabel,
                        'tanggal_estimasi' => $permintaan->tanggal_estimasi,
                        'email_sent' => $mailResult['email_sent'],
                        'email_to' => $mailResult['email_to'],
                    ], JSON_UNESCAPED_UNICODE),
                    'ip_address' => $request->ip(),
                    'created_at' => now(),
                ]);
            }

            $msg = $mailResult['email_sent']
                ? "Status Permintaan #{$permintaan->ticket_no} diperbarui ke {$statusLabel} & email terkirim ke {$mailResult['email_to']}."
                : "Status Permintaan #{$permintaan->ticket_no} diperbarui ke {$statusLabel}.";

            return response()->json([
                'success' => true,
                'message' => $msg,
                'data' => [
                    'id' => $permintaan->id,
                    'ticket_no' => $permintaan->ticket_no,
                    'unit_kerja' => $permintaan->unit_kerja,
                    'permintaan' => $permintaan->permintaan,
                    'pic' => $permintaan->pic,
                    'email' => $permintaan->email,
                    'keterangan' => $permintaan->keterangan,
                    'tanggal_estimasi' => $permintaan->tanggal_estimasi,
                    'status_id' => (int) $permintaan->status_id,
                    'status' => $statusLabel,
                    'history_id' => $history->id,
                    'files' => $savedFiles,
                    'email_sent' => $mailResult['email_sent'],
                    'email_to' => $mailResult['email_to'],
                    'email_error' => $mailResult['email_error'],
                    'created_at' => $permintaan->created_at,
                ],
                'meta' => null,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return $this->serverErrorResponse('Gagal memperbarui status permintaan', $e);
        }
    }

    /**
     * Kirim ulang email notifikasi status terakhir untuk tiket Permintaan IT.
     */
    public function adminResendPermintaanEmail(Request $request, string $ticketNo): JsonResponse
    {
        $permintaan = Permintaan::where('ticket_no', $ticketNo)->first();
        if (!$permintaan) {
            return response()->json([
                'success' => false,
                'message' => 'Tiket permintaan tidak ditemukan.',
                'data' => null,
                'meta' => null,
            ], 404);
        }

        $history = History_permintaan::where('permintaan_id', $permintaan->id)
            ->orderByDesc('id')
            ->first();

        if (!$history) {
            return response()->json([
                'success' => false,
                'message' => 'Belum ada riwayat perubahan status untuk dikirim via email.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        $statusLabel = $this->permintaanStatusNameFromId((int) $history->status_id);
        $mailResult = $this->sendPermintaanStatusEmail($history, $permintaan, $statusLabel);

        return response()->json([
            'success' => $mailResult['email_sent'],
            'message' => $mailResult['email_sent']
                ? "Email notifikasi status {$statusLabel} berhasil dikirim ke {$mailResult['email_to']}."
                : 'Gagal mengirim email: ' . ($mailResult['email_error'] ?? 'Periksa konfigurasi SMTP server.'),
            'data' => $mailResult,
            'meta' => null,
        ], $mailResult['email_sent'] ? 200 : 502);
    }

    /**
     * Import data komplain massal dari Excel/CSV (setara `/upload_komplain` di Web RSAB).
     */
    public function adminImportKomplain(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:15360',
        ], [
            'file.required' => 'File Excel/CSV wajib dipilih.',
            'file.mimes' => 'Format file harus .xlsx, .xls, atau .csv.',
        ]);

        try {
            $beforeCount = Permintaan_komplain::count();
            Excel::import(new KomplainImport, $request->file('file'));
            $afterCount = Permintaan_komplain::count();
            $imported = max(0, $afterCount - $beforeCount);

            if (\Illuminate\Support\Facades\Schema::hasTable('helpdesk_audit_logs')) {
                DB::table('helpdesk_audit_logs')->insert([
                    'actor_user_id' => $request->user()?->id,
                    'actor_name' => $request->user()?->name ?? 'Admin IT',
                    'action' => 'komplain_excel_imported',
                    'target_type' => 'komplain',
                    'target_id' => (string) ($request->file('file')?->getClientOriginalName() ?? 'import'),
                    'details' => json_encode(['imported_rows' => $imported], JSON_UNESCAPED_UNICODE),
                    'ip_address' => $request->ip(),
                    'created_at' => now(),
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => "Import komplain berhasil ({$imported} data baru ditambahkan).",
                'data' => [
                    'imported_count' => $imported,
                    'total_after' => $afterCount,
                    'filename' => (string) ($request->file('file')?->getClientOriginalName() ?? ''),
                ],
                'meta' => null,
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mengimpor file komplain', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);
            return response()->json([
                'success' => false,
                'message' => config('app.debug')
                    ? 'Gagal mengimpor file komplain: ' . $e->getMessage()
                    : 'Gagal mengimpor file komplain. Pastikan format kolom Excel/CSV sesuai template.',
                'data' => null,
                'meta' => null,
            ], 422);
        }
    }

    public function adminTindakLanjut(Request $request, string $ticketNo): JsonResponse
    {
        $request->validate([
            'status_id' => 'required|integer',
            'teknisi_ids' => 'nullable|array',
            'catatan' => 'nullable|string',
        ]);

        $ticket = Permintaan_komplain::where('ticket_no', $ticketNo)->first();
        $statusId = $request->integer('status_id');
        $catatan = (string) $request->input('catatan', '');
        $teknisiIds = $request->input('teknisi_ids', []);

        if (!in_array($statusId, [1, 2, 3, 4, 5, 6, 7, 8], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Status tidak valid.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        if (!$ticket) {
            // Dukung juga tindak lanjut untuk tiket dari tabel `permintaans` sesuai workflow Web RSAB
            // (Proses=2, Selesai=3, Batal=5) + otomatis kirim email ke pemohon.
            $permintaan = Permintaan::where('ticket_no', $ticketNo)->first();
            if (!$permintaan) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tiket tidak ditemukan.',
                    'data' => null,
                    'meta' => null,
                ], 404);
            }

            // Map status_id komplain lama (4=Selesai) ke status_id Permintaan Web RSAB (3=Selesai) bila perlu
            $mappedPermintaanStatusId = match ($statusId) {
                2 => 2, // Proses
                3, 4, 7 => 3, // Selesai
                5 => 5, // Batal
                default => 2,
            };
            $request->merge([
                'status_id' => $mappedPermintaanStatusId,
                'keterangan' => $catatan,
            ]);

            return $this->adminUpdatePermintaanStatus($request, $ticketNo);
        }

        /** @var User|null $actor */
        $actor = $request->user();
        if (!MobileRoles::isStaff($actor)) {
            return response()->json([
                'success' => false,
                'message' => 'Akses tindak lanjut khusus staf Admin / Teknisi IT.',
                'data' => null,
                'meta' => null,
            ], 403);
        }

        $ticketExp = HelpdeskTicketRules::evaluateAndEnforceExpiration($ticket, true);
        if ($ticketExp['is_expired']) {
            return response()->json([
                'success' => false,
                'message' => 'Tiket komplain sudah hangus (melewati batas 24 jam) dan tidak dapat diproses lagi.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        $currentStatus = (int) $ticket->status_id;

        // Flow Web RSAB terbaru (`dde271b`):
        // - Dari status Dibuat (1) dengan pilihan teknisi -> masuk status 8 (Ditugaskan)
        //   sehingga teknisi akan klik "Mulai Proses" untuk memulai KPI < 15 menit.
        if (in_array($statusId, [HelpdeskTicketRules::STATUS_DIBUAT_ID, HelpdeskTicketRules::STATUS_DITUGASKAN_ID], true)
            && is_array($teknisiIds)
            && count($teknisiIds) > 0) {
            $statusId = HelpdeskTicketRules::STATUS_DITUGASKAN_ID;
        }

        // - Penugasan (8) & Proses (2) + pilih teknisi boleh oleh Admin maupun Teknisi (wajib >= 1 teknisi)
        // - Pending (3), Selesai (4), atau Batal (5) khusus teknisi (is_teknisi=1) yang ditugaskan
        $existingAssignedIds = Assign_Komplain::where('permintaan_id', $ticket->id)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (in_array($statusId, [HelpdeskTicketRules::STATUS_DITUGASKAN_ID, HelpdeskTicketRules::STATUS_PROSES_ID], true)) {
            $hasNewTech = is_array($teknisiIds) && count($teknisiIds) > 0;
            if (!$hasNewTech && $existingAssignedIds === []) {
                return response()->json([
                    'success' => false,
                    'message' => 'Teknisi belum dipilih.',
                    'data' => null,
                    'meta' => null,
                ], 422);
            }
        } else {
            if (!MobileRoles::isTechnician($actor) || !in_array((int) $actor->id, $existingAssignedIds, true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data tidak boleh diubah, karena Anda bukan teknisi yang ditugaskan.',
                    'data' => null,
                    'meta' => null,
                ], 403);
            }
        }

        if ($statusId === HelpdeskTicketRules::STATUS_PENDING_ID && trim($catatan) === '') {
            return response()->json([
                'success' => false,
                'message' => 'Catatan alasan/kendala wajib diisi saat mengubah status ke Pending.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        if (!HelpdeskTicketRules::canTransition($currentStatus, $statusId)) {
            return response()->json([
                'success' => false,
                'message' => HelpdeskTicketRules::transitionError($currentStatus, $statusId),
                'data' => null,
                'meta' => null,
            ], 422);
        }

        try {
            DB::beginTransaction();

            $actorId = (int) ($actor->id ?? -1);
            $now = Carbon::now();
            $update = ['status_id' => $statusId];

            if ($statusId === HelpdeskTicketRules::STATUS_PROSES_ID) {
                $update['keterangan_proses'] = $catatan !== '' ? $catatan : 'ON PROSES';
                if (!$ticket->getRawOriginal('proses_at')) {
                    $update['proses_at'] = $now;
                }
            } elseif ($statusId === HelpdeskTicketRules::STATUS_PENDING_ID) {
                $update['keterangan_pending'] = $catatan;
                $update['pending_at'] = $now;
            } elseif ($statusId === HelpdeskTicketRules::STATUS_SELESAI_ID) {
                $update['keterangan_selesai'] = $catatan;
                if ($currentStatus !== HelpdeskTicketRules::STATUS_SELESAI_ID) {
                    $update['selesai_at'] = $now;
                }
            } elseif ($statusId === HelpdeskTicketRules::STATUS_BATAL_ID) {
                $update['keterangan_batal'] = $catatan;
                $update['batal_at'] = $now;
            }

            $ticket->update($update);

            // Perubahan daftar teknisi hanya diizinkan pada fase Ditugaskan (8) atau Proses (2),
            // dan tidak pernah menghapus baris teknisi yang sudah menutup tugasnya (is_end = 1).
            if (in_array($statusId, [
                    HelpdeskTicketRules::STATUS_DITUGASKAN_ID,
                    HelpdeskTicketRules::STATUS_PROSES_ID,
                ], true)
                && is_array($teknisiIds)
                && count($teknisiIds) > 0) {
                $desiredIds = array_values(array_unique(array_map('intval', $teknisiIds)));
                Assign_Komplain::where('permintaan_id', $ticket->id)
                    ->where('is_end', 0)
                    ->whereNotIn('user_id', $desiredIds)
                    ->delete();

                $existingIds = Assign_Komplain::where('permintaan_id', $ticket->id)
                    ->pluck('user_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                foreach ($desiredIds as $userId) {
                    if (!in_array($userId, $existingIds, true)) {
                        Assign_Komplain::create([
                            'permintaan_id' => $ticket->id,
                            'user_id' => $userId,
                            'status' => 1,
                            'proses_at' => $statusId === HelpdeskTicketRules::STATUS_PROSES_ID ? $now : null,
                            'is_end' => 0,
                        ]);
                    }
                }
            }

            // Jika teknisi menandai Proses (2), isi proses_at baris assign-nya bila masih null.
            if ($statusId === HelpdeskTicketRules::STATUS_PROSES_ID) {
                Assign_Komplain::where('permintaan_id', $ticket->id)
                    ->where('user_id', $actorId)
                    ->whereNull('proses_at')
                    ->update(['proses_at' => $now]);
            }

            // Flow Web `dde271b` saat Selesai (4): tandai is_end=1 & selesai_at di assign_komplains
            // + pewarisan rating 10 menit bila pelapor sudah memberi ulasan.
            if ($statusId === HelpdeskTicketRules::STATUS_SELESAI_ID) {
                $assignRow = Assign_Komplain::where('permintaan_id', $ticket->id)
                    ->where('user_id', $actorId)
                    ->first();
                if ($assignRow) {
                    $assignUpdate = [
                        'is_end' => 1,
                        'selesai_at' => $now,
                    ];
                    if (!$assignRow->proses_at) {
                        $assignUpdate['proses_at'] = $now;
                    }
                    if ($currentStatus === HelpdeskTicketRules::STATUS_SELESAI_ID && $ticket->ulasan_at) {
                        $ulasanAt = Carbon::parse($ticket->ulasan_at);
                        if ($ulasanAt->between($now->copy()->subMinutes(10), $now)) {
                            $assignUpdate['rating'] = $ticket->rating;
                            $assignUpdate['ulasan'] = $ticket->ulasan;
                            $assignUpdate['ulasan_at'] = $ticket->ulasan_at;
                        }
                    }
                    $assignRow->update($assignUpdate);
                }
            }

            History_permintaan_komplain::create([
                'permintaan_id' => $ticket->id,
                'status_id' => $statusId,
                'keterangan' => $catatan !== ''
                    ? $catatan
                    : 'Status diperbarui ke ' . $this->statusNameFromId($statusId) . ' oleh Staf IT.',
                'user_input' => $actorId,
            ]);

            DB::commit();

            $ticket->load(['teknisi', 'assignRecords.user']);

            HelpdeskNotifier::notifyKomplainStatusChanged(
                $ticket,
                $statusId,
                $actor,
                $catatan,
                is_array($teknisiIds) ? array_values(array_unique(array_map('intval', $teknisiIds))) : []
            );

            return response()->json([
                'success' => true,
                'message' => 'Tindak lanjut tiket berhasil disimpan.',
                'data' => $this->serializeKomplain($ticket, $actor),
                'meta' => null,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return $this->serverErrorResponse('Gagal menyimpan tindak lanjut', $e);
        }
    }

    /**
     * Fitur 2: Tombol "Selesai" khusus teknisi yang ter-assign ke tiket tersebut.
     * - Validasi server: hanya teknisi yang tercatat di assign_komplains yang diizinkan (403 jika bukan).
     * - Validasi sesi 24 jam (422 jika hangus).
     * - Ubah status ke 7 (Selesai TL / Menunggu Ulasan), catat waktu selesai & nama teknisi pengklaim.
     */
    public function adminCompleteKomplain(Request $request, string $ticketNo): JsonResponse
    {
        $request->validate([
            'catatan' => 'nullable|string|max:1000',
        ]);

        /** @var User $actor */
        $actor = $request->user();
        if (!MobileRoles::isTechnician($actor)) {
            return response()->json([
                'success' => false,
                'message' => 'Akses tindak lanjut komplain khusus akun Teknisi (is_teknisi = 1).',
                'data' => null,
                'meta' => null,
            ], 403);
        }

        $ticket = Permintaan_komplain::with(['assignRecords.user'])
            ->where('ticket_no', $ticketNo)
            ->first();

        if (!$ticket) {
            return response()->json([
                'success' => false,
                'message' => 'Tiket komplain tidak ditemukan.',
                'data' => null,
                'meta' => null,
            ], 404);
        }

        $exp = HelpdeskTicketRules::evaluateAndEnforceExpiration($ticket, true);
        if ($exp['is_expired']) {
            return response()->json([
                'success' => false,
                'message' => 'Tiket sudah hangus (melewati batas 24 jam) dan tidak dapat diselesaikan.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        $assignRow = Assign_Komplain::where('permintaan_id', $ticket->id)
            ->where('user_id', $actor->id)
            ->first();

        if (!$assignRow) {
            return response()->json([
                'success' => false,
                'message' => 'Data tidak boleh diubah, karena Anda bukan teknisi yang ditugaskan.',
                'data' => null,
                'meta' => null,
            ], 403);
        }

        $currentStatus = (int) $ticket->status_id;
        if (in_array($currentStatus, [5, 6, 7], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Tiket sudah berada pada status akhir (' . $this->statusNameFromId($currentStatus) . ').',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        // Izinkan teknisi ke-2 menutup tugasnya (`is_end = 0 -> 1`) meski tiket sudah berstatus 4!
        if ($currentStatus === HelpdeskTicketRules::STATUS_SELESAI_ID && (int) ($assignRow->is_end ?? 0) === 1) {
            return response()->json([
                'success' => false,
                'message' => 'Penugasan Anda pada tiket ini sudah ditandai selesai.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        if (!HelpdeskTicketRules::canTransition($currentStatus, HelpdeskTicketRules::STATUS_SELESAI_ID)) {
            return response()->json([
                'success' => false,
                'message' => HelpdeskTicketRules::transitionError(
                    $currentStatus,
                    HelpdeskTicketRules::STATUS_SELESAI_ID
                ),
                'data' => null,
                'meta' => null,
            ], 422);
        }

        $catatan = trim((string) $request->input('catatan', ''));
        $noteText = $catatan !== ''
            ? $catatan
            : "Tiket selesai ditangani oleh teknisi {$actor->name}.";

        try {
            DB::beginTransaction();

            $now = Carbon::now();
            $assignUpdate = [
                'is_end' => 1,
                'selesai_at' => $now,
            ];
            if (!$assignRow->proses_at) {
                $assignUpdate['proses_at'] = $now;
            }
            if ($currentStatus === HelpdeskTicketRules::STATUS_SELESAI_ID && $ticket->ulasan_at) {
                $ulasanAt = Carbon::parse($ticket->ulasan_at);
                if ($ulasanAt->between($now->copy()->subMinutes(10), $now)) {
                    $assignUpdate['rating'] = $ticket->rating;
                    $assignUpdate['ulasan'] = $ticket->ulasan;
                    $assignUpdate['ulasan_at'] = $ticket->ulasan_at;
                }
            }
            $assignRow->update($assignUpdate);

            $ticketUpdate = [
                'status_id' => HelpdeskTicketRules::STATUS_SELESAI_ID,
                'keterangan_selesai' => $noteText,
            ];
            if ($currentStatus !== HelpdeskTicketRules::STATUS_SELESAI_ID) {
                $ticketUpdate['selesai_at'] = $now;
            }
            $ticket->update($ticketUpdate);

            History_permintaan_komplain::create([
                'permintaan_id' => $ticket->id,
                'status_id' => HelpdeskTicketRules::STATUS_SELESAI_ID,
                'keterangan' => $noteText,
                'user_input' => $actor->id,
            ]);

            DB::commit();

            $ticket->load(['teknisi', 'assignRecords.user']);

            HelpdeskNotifier::notifyKomplainStatusChanged(
                $ticket,
                HelpdeskTicketRules::STATUS_SELESAI_ID,
                $actor,
                $noteText
            );

            $cleanActorName = MobileRoles::cleanDisplayName($actor->name);
            if ($currentStatus === HelpdeskTicketRules::STATUS_SELESAI_ID && $ticket->ulasan_at !== null) {
                $inheritedRating = array_key_exists('rating', $assignUpdate) && $assignUpdate['rating'] !== null;
                $responseMessage = $inheritedRating
                    ? "Penugasan Anda pada tiket #{$ticket->ticket_no} ditandai selesai & rating pelapor tercatat."
                    : "Penugasan Anda pada tiket #{$ticket->ticket_no} ditandai selesai. Hasil kerja tercatat, namun rating tidak masuk karena melewati batas waktu ulasan.";
            } elseif ($currentStatus === HelpdeskTicketRules::STATUS_SELESAI_ID) {
                $responseMessage = "Penugasan Anda pada tiket #{$ticket->ticket_no} ditandai selesai oleh {$cleanActorName} (Menunggu Rating pelapor).";
            } else {
                $responseMessage = "Tiket #{$ticket->ticket_no} ditandai selesai oleh {$cleanActorName} (Menunggu Rating pelapor).";
            }

            return response()->json([
                'success' => true,
                'message' => $responseMessage,
                'data' => $this->serializeKomplain($ticket, $actor),
                'meta' => null,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return $this->serverErrorResponse('Gagal menandai selesai', $e);
        }
    }

    /**
     * Fitur 3: Catatan teks wajib jika tiket belum terselesaikan (status -> Pending).
     */
    public function adminPendingNote(Request $request, string $ticketNo): JsonResponse
    {
        $validated = $request->validate([
            'catatan' => 'required|string|min:5|max:1000',
        ], [
            'catatan.required' => 'Catatan alasan/kendala wajib diisi.',
            'catatan.min' => 'Catatan alasan/kendala minimal 5 karakter.',
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $ticket = Permintaan_komplain::where('ticket_no', $ticketNo)->first();

        if (!$ticket) {
            return response()->json([
                'success' => false,
                'message' => 'Tiket komplain tidak ditemukan.',
                'data' => null,
                'meta' => null,
            ], 404);
        }

        $exp = HelpdeskTicketRules::evaluateAndEnforceExpiration($ticket, true);
        if ($exp['is_expired']) {
            return response()->json([
                'success' => false,
                'message' => 'Tiket sudah hangus (melewati batas 24 jam) dan tidak dapat diubah.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        $catatan = trim($validated['catatan']);
        $currentStatus = (int) $ticket->status_id;

        if (!MobileRoles::isAdmin($actor)) {
            $isAssigned = Assign_Komplain::where('permintaan_id', $ticket->id)
                ->where('user_id', $actor->id)
                ->exists();
            if (!$isAssigned) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak. Hanya teknisi yang ter-assign pada tiket ini yang dapat mengisi catatan kendala.',
                    'data' => null,
                    'meta' => null,
                ], 403);
            }
        }

        if (!HelpdeskTicketRules::canTransition($currentStatus, HelpdeskTicketRules::STATUS_PENDING_ID)) {
            return response()->json([
                'success' => false,
                'message' => HelpdeskTicketRules::transitionError($currentStatus, HelpdeskTicketRules::STATUS_PENDING_ID),
                'data' => null,
                'meta' => null,
            ], 422);
        }

        try {
            DB::beginTransaction();

            $now = Carbon::now();
            $ticket->update([
                'status_id' => 3, // Pending
                'keterangan_pending' => $catatan,
                'pending_at' => $now,
            ]);

            History_permintaan_komplain::create([
                'permintaan_id' => $ticket->id,
                'status_id' => 3,
                'keterangan' => $catatan,
                'user_input' => $actor->id,
            ]);

            DB::commit();

            // Simpan & perbarui file teks (.txt) catatan kendala untuk tiket ini
            $this->writePendingNoteTxtFile($ticket, $actor->name, $catatan, $now);

            $ticket->load(['teknisi', 'assignRecords.user']);

            HelpdeskNotifier::notifyKomplainStatusChanged(
                $ticket,
                HelpdeskTicketRules::STATUS_PENDING_ID,
                $actor,
                $catatan
            );

            return response()->json([
                'success' => true,
                'message' => 'Catatan kendala berhasil disimpan & status diubah ke Pending.',
                'data' => $this->serializeKomplain($ticket, $actor),
                'meta' => null,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return $this->serverErrorResponse('Gagal menyimpan catatan kendala', $e);
        }
    }

    public function adminSlaAlerts(Request $request): JsonResponse
    {
        $thresholdMinutes = max(30, min(1440, $request->integer('threshold_minutes', 240)));
        $thresholdSeconds = $thresholdMinutes * 60;

        $activeTickets = Permintaan_komplain::with(['teknisi'])
            ->whereIn('status_id', [
                HelpdeskTicketRules::STATUS_DIBUAT_ID,
                HelpdeskTicketRules::STATUS_DITUGASKAN_ID,
                HelpdeskTicketRules::STATUS_PROSES_ID,
                HelpdeskTicketRules::STATUS_PENDING_ID,
            ])
            ->orderBy('created_at', 'asc')
            ->limit(150)
            ->get();

        $alerts = [];
        $criticalCount = 0;
        $warningCount = 0;

        foreach ($activeTickets as $ticket) {
            $exp = HelpdeskTicketRules::evaluateAndEnforceExpiration($ticket, true);
            if ($exp['is_expired']) {
                continue;
            }
            $rem = (int) ($exp['remaining_seconds'] ?? 86400);
            if ($rem <= $thresholdSeconds) {
                $level = $rem <= 3600 ? 'critical' : 'warning';
                if ($level === 'critical') {
                    $criticalCount++;
                } else {
                    $warningCount++;
                }
                $alerts[] = [
                    'ticket_no' => $ticket->ticket_no,
                    'unit_kerja' => $ticket->unit_kerja,
                    'pic' => $ticket->pic,
                    'kerusakan' => $ticket->kerusakan,
                    'status_id' => (int) $ticket->status_id,
                    'status' => $this->statusNameFromId((int) $ticket->status_id),
                    'teknisi' => $ticket->teknisi->pluck('name')->values()->all(),
                    'remaining_seconds' => $rem,
                    'remaining_minutes' => (int) ceil($rem / 60),
                    'expires_at' => $exp['expires_at'],
                    'level' => $level,
                ];
            }
        }

        usort($alerts, fn ($a, $b) => $a['remaining_seconds'] <=> $b['remaining_seconds']);

        return response()->json([
            'success' => true,
            'message' => 'Daftar SLA Alert berhasil dimuat.',
            'data' => [
                'threshold_minutes' => $thresholdMinutes,
                'total' => count($alerts),
                'critical_count' => $criticalCount,
                'warning_count' => $warningCount,
                'items' => $alerts,
            ],
            'meta' => null,
        ]);
    }

    public function adminTeknisiShift(): JsonResponse
    {
        $startOfMonth = Carbon::now()->startOfMonth();
        $teknisi = User::where('is_teknisi', 1)
            ->orderByDesc('is_on_duty')
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'email', 'is_on_duty']);

        $activeCounts = DB::table('assign_komplains as ak')
            ->join('permintaan_komplains as pk', 'pk.id', '=', 'ak.permintaan_id')
            ->whereIn('pk.status_id', [1, 8, 2, 3])
            ->where('ak.is_end', 0)
            ->select('ak.user_id', DB::raw('COUNT(*) as cnt'))
            ->groupBy('ak.user_id')
            ->pluck('cnt', 'user_id');

        $completedCounts = DB::table('assign_komplains as ak')
            ->join('permintaan_komplains as pk', 'pk.id', '=', 'ak.permintaan_id')
            ->whereIn('pk.status_id', [
                HelpdeskTicketRules::STATUS_SELESAI_ID,
                HelpdeskTicketRules::STATUS_SELESAI_USER_ID,
            ])
            ->where('ak.is_end', 1)
            ->where('pk.created_at', '>=', $startOfMonth)
            ->select('ak.user_id', DB::raw('COUNT(*) as cnt'))
            ->groupBy('ak.user_id')
            ->pluck('cnt', 'user_id');

        $items = $teknisi->map(fn (User $u) => [
            'id' => (int) $u->id,
            'name' => (string) $u->name,
            'email' => (string) $u->email,
            'no_telepon' => null,
            'is_on_duty' => (bool) ($u->is_on_duty ?? false),
            'active_tickets' => (int) ($activeCounts[$u->id] ?? 0),
            'completed_month' => (int) ($completedCounts[$u->id] ?? 0),
        ])->values();

        return response()->json([
            'success' => true,
            'message' => 'Data shift teknisi berhasil dimuat.',
            'data' => [
                'on_duty_count' => $items->where('is_on_duty', true)->count(),
                'total_teknisi' => $items->count(),
                'items' => $items,
            ],
            'meta' => null,
        ]);
    }

    public function adminExportMonthlyReport(Request $request)
    {
        $bulan = (string) $request->query('bulan', Carbon::now()->format('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) {
            $bulan = Carbon::now()->format('Y-m');
        }
        $start = Carbon::createFromFormat('Y-m', $bulan)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $kategori = trim((string) $request->query('kategori', ''));
        $query = Permintaan_komplain::with(['teknisi', 'assignRecords.user'])
            ->whereBetween('created_at', [$start, $end])
            ->orderBy('created_at', 'desc');
        if ($kategori !== '') {
            $query->where('permintaan', $kategori);
        }
        $tickets = $query->get();

        $csvEscape = function (?string $val): string {
            $s = str_replace(["\r\n", "\r", "\n"], ' ', (string) ($val ?? ''));
            // OWASP CSV Formula Injection Defense: netralkan awalan formula Excel/Sheets
            if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t"], true)) {
                $s = "'" . $s;
            }
            $s = str_replace('"', '""', $s);
            return '"' . $s . '"';
        };

        $lines = [
            'No Tiket,Tanggal,Unit Kerja,Pelapor,Kerusakan,Status,Teknisi,Teknisi Penerima Rating,Rating,Kategori Ulasan,Catatan Ulasan',
        ];

        $selesaiCount = 0;
        $hangusCount = 0;
        $ratedSum = 0;
        $ratedCount = 0;

        foreach ($tickets as $t) {
            $statusId = (int) $t->status_id;
            if (in_array($statusId, [
                HelpdeskTicketRules::STATUS_SELESAI_USER_ID,
                HelpdeskTicketRules::STATUS_SELESAI_ID,
            ], true)) {
                $selesaiCount++;
            } elseif ($statusId === HelpdeskTicketRules::STATUS_EXPIRED_ID) {
                $hangusCount++;
            }
            if ($t->rating !== null) {
                $ratedSum += (int) $t->rating;
                $ratedCount++;
            }

            $teknisiNames = $t->teknisi->pluck('name')->implode(', ');
            $ratedTechNames = implode(', ', array_column(HelpdeskTicketRules::ratingTechnicians($t), 'name'));
            $createdStr = $t->created_at instanceof \DateTimeInterface
                ? $t->created_at->format('Y-m-d H:i')
                : (string) ($t->created_at ?? '-');
            $parsedUlasan = HelpdeskTicketRules::parseWebUlasan($t->ulasan);
            $lines[] = implode(',', [
                $csvEscape($t->ticket_no),
                $csvEscape($createdStr),
                $csvEscape($t->unit_kerja),
                $csvEscape($t->pic),
                $csvEscape($t->kerusakan),
                $csvEscape($this->statusNameFromId($statusId)),
                $csvEscape($teknisiNames !== '' ? $teknisiNames : '-'),
                $csvEscape($ratedTechNames !== '' ? $ratedTechNames : '-'),
                $csvEscape($t->rating !== null ? (string) $t->rating : '-'),
                $csvEscape($parsedUlasan['kategori'] ?? '-'),
                $csvEscape($t->ulasan ?? '-'),
            ]);
        }

        $csvContent = "\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n";
        $filename = "laporan-helpdesk-rsab-{$bulan}.csv";

        if ($request->query('format') === 'csv') {
            return response($csvContent, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => "Rekap laporan bulan {$bulan} siap diekspor.",
            'data' => [
                'bulan' => $bulan,
                'kategori' => $kategori !== '' ? $kategori : null,
                'filename' => $filename,
                'total_tickets' => $tickets->count(),
                'selesai_count' => $selesaiCount,
                'hangus_count' => $hangusCount,
                'avg_rating' => $ratedCount > 0 ? round($ratedSum / $ratedCount, 2) : 0,
                'csv_content' => $csvContent,
            ],
            'meta' => null,
        ]);
    }

    /**
     * Tools Admin — Selesai Tiket / Finish Backdate (setara Web `ToolsController` & `get_list_komplain_proses_history`):
     * Menampilkan daftar penugasan teknisi (`assign_komplains.is_end = 0`) pada tiket status 2 atau 4
     * yang belum ditutup.
     */
    public function adminUnclosedAssignments(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $limit = min(max((int) $request->query('limit', 50), 1), 100);

        $query = DB::table('assign_komplains as ak')
            ->join('permintaan_komplains as pk', 'pk.id', '=', 'ak.permintaan_id')
            ->leftJoin('users as u', 'u.id', '=', 'ak.user_id')
            ->whereIn('pk.status_id', [
                HelpdeskTicketRules::STATUS_PROSES_ID,
                HelpdeskTicketRules::STATUS_SELESAI_ID,
            ])
            ->where('ak.is_end', 0)
            ->where(function ($excludeLegacy) {
                // Kecualikan tiket selesai legacy pre-v4 yang sudah diulas tanpa siklus v4.
                $excludeLegacy->where('pk.status_id', '!=', HelpdeskTicketRules::STATUS_SELESAI_ID)
                    ->orWhereNull('pk.ulasan_at')
                    ->orWhereExists(function ($sub) {
                        $sub->select(DB::raw(1))
                            ->from('assign_komplains as ak2')
                            ->whereColumn('ak2.permintaan_id', 'pk.id')
                            ->where(function ($v4) {
                                $v4->where('ak2.is_end', 1)
                                    ->orWhereNotNull('ak2.proses_at');
                            });
                    });
            })
            ->select([
                'ak.id as assign_id',
                'ak.user_id as teknisi_id',
                'ak.proses_at as assign_proses_at',
                'ak.is_end',
                'u.name as teknisi_name',
                'pk.id as komplain_id',
                'pk.ticket_no',
                'pk.pic',
                'pk.unit_kerja',
                'pk.permintaan',
                'pk.kerusakan',
                'pk.extension',
                'pk.status_id',
                'pk.created_at',
            ])
            ->orderByDesc('pk.created_at');

        if ($search !== '') {
            $query->where(function ($sub) use ($search) {
                $sub->where('pk.ticket_no', 'ilike', "%{$search}%")
                    ->orWhere('pk.unit_kerja', 'ilike', "%{$search}%")
                    ->orWhere('pk.kerusakan', 'ilike', "%{$search}%")
                    ->orWhere('u.name', 'ilike', "%{$search}%");
            });
        }

        $rows = $query->limit($limit)->get()->map(fn ($r) => [
            'assign_id' => (int) $r->assign_id,
            'komplain_id' => (int) $r->komplain_id,
            'ticket_no' => (string) $r->ticket_no,
            'pic' => MobileRoles::cleanDisplayName((string) ($r->pic ?? '')),
            'unit_kerja' => (string) ($r->unit_kerja ?? ''),
            'permintaan' => (string) ($r->permintaan ?? ''),
            'kerusakan' => (string) ($r->kerusakan ?? ''),
            'extension' => (string) ($r->extension ?? ''),
            'teknisi_id' => (int) ($r->teknisi_id ?? 0),
            'teknisi_name' => MobileRoles::cleanDisplayName((string) ($r->teknisi_name ?? 'Teknisi IT')),
            'status_id' => (int) $r->status_id,
            'status' => (int) $r->status_id === HelpdeskTicketRules::STATUS_SELESAI_ID
                ? 'Belum ditutup'
                : $this->statusNameFromId((int) $r->status_id),
            'is_end' => (int) $r->is_end,
            'assign_proses_at' => $r->assign_proses_at ? Carbon::parse($r->assign_proses_at)->toIso8601String() : null,
            'created_at' => $r->created_at ? Carbon::parse($r->created_at)->timezone('Asia/Jakarta')->format('d-m-Y H:i') : null,
        ])->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar penugasan belum ditutup berhasil dimuat.',
            'data' => $rows,
            'meta' => ['total' => $rows->count()],
        ]);
    }

    /**
     * Tools Admin — Selesaikan penugasan backdate (`is_end = 1`) setara Web `ToolsController::selesai_action`.
     */
    public function adminFinishBackdate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'komplain_id' => 'required|integer|exists:permintaan_komplains,id',
            'assign_id' => 'required|integer|exists:assign_komplains,id',
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $komplain = Permintaan_komplain::findOrFail((int) $validated['komplain_id']);
        $assign = Assign_Komplain::where('id', (int) $validated['assign_id'])
            ->where('permintaan_id', $komplain->id)
            ->first();

        if (!$assign) {
            return response()->json([
                'success' => false,
                'message' => 'Data penugasan tidak cocok dengan tiket komplain.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        try {
            $now = Carbon::now();
            DB::transaction(function () use ($komplain, $assign, $admin, $now) {
                if ((int) $komplain->status_id === HelpdeskTicketRules::STATUS_PROSES_ID) {
                    $komplain->update([
                        'status_id' => HelpdeskTicketRules::STATUS_SELESAI_ID,
                        'keterangan_selesai' => 'SELESAI DENGAN TOOLS ADMIN',
                        'selesai_at' => $now,
                    ]);
                }

                $assignUpdate = [
                    'is_end' => 1,
                    'selesai_at' => $assign->selesai_at ?? $now,
                ];
                if (!$assign->proses_at) {
                    $assignUpdate['proses_at'] = $now;
                }
                $assign->update($assignUpdate);

                History_permintaan_komplain::create([
                    'permintaan_id' => $komplain->id,
                    'status_id' => HelpdeskTicketRules::STATUS_SELESAI_ID,
                    'keterangan' => "Penugasan teknisi #{$assign->user_id} ditutup via Tools Admin ({$admin->name}).",
                    'user_input' => (int) $admin->id,
                ]);
            });

            $komplain->refresh();
            HelpdeskNotifier::notifyKomplainStatusChanged(
                $komplain,
                HelpdeskTicketRules::STATUS_SELESAI_ID,
                $admin,
                'SELESAI DENGAN TOOLS ADMIN',
                [(int) $assign->user_id],
                'backdate'
            );

            return response()->json([
                'success' => true,
                'message' => "Penugasan pada tiket #{$komplain->ticket_no} berhasil ditutup.",
                'data' => [
                    'komplain_id' => (int) $komplain->id,
                    'ticket_no' => $komplain->ticket_no,
                    'assign_id' => (int) $assign->id,
                    'status_id' => (int) $komplain->fresh()->status_id,
                    'is_end' => 1,
                ],
                'meta' => null,
            ]);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menutup penugasan', $e);
        }
    }
}
