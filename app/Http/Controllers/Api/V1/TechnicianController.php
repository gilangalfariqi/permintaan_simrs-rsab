<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\InteractsWithHelpdeskTickets;
use App\Http\Controllers\Controller;
use App\Models\Assign_Komplain;
use App\Models\History_permintaan_komplain;
use App\Models\Permintaan_komplain;
use App\Models\User;
use App\Support\HelpdeskNotifier;
use App\Support\HelpdeskTicketRules;
use App\Support\MobileRoles;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TechnicianController extends Controller
{
    use InteractsWithHelpdeskTickets;

    /**
     * Antrean teknisi selaras flow Web RSAB terbaru (`dde271b`):
     * - assigned    : tiket Ditugaskan ke saya (status 8 atau 2) dengan `assign_komplains.proses_at IS NULL`
     * - mine        : tiket sedang saya proses (`proses_at IS NOT NULL` & `is_end = 0`, termasuk status 4 "Belum ditutup")
     * - available   : tiket Dibuat (1) yang belum ditugaskan ke siapa pun
     * - team_active : tiket Proses (2) yang sedang dikerjakan teknisi lain (bisa di-Join)
     */
    public function technicianQueue(Request $request): JsonResponse
    {
        /** @var User $teknisi */
        $teknisi = $request->user();
        $limit = min(max((int) $request->query('limit', 50), 1), 100);
        $relations = ['teknisi', 'assignRecords.user'];

        $assigned = Permintaan_komplain::with($relations)
            ->whereIn('status_id', [
                HelpdeskTicketRules::STATUS_DITUGASKAN_ID,
                HelpdeskTicketRules::STATUS_PROSES_ID,
            ])
            ->whereHas('assignRecords', fn ($q) => $q
                ->where('user_id', $teknisi->id)
                ->whereNull('proses_at'))
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get()
            ->map(function (Permintaan_komplain $ticket) use ($teknisi) {
                $row = $this->serializeKomplain($ticket, $teknisi);
                $row['key'] = 'komplain-' . $ticket->id;
                $row['jenis'] = 'Komplain';
                $row['can_claim'] = false;
                $row['can_start_process'] = !$row['is_expired'];

                return $row;
            })
            ->filter(fn (array $row) => !$row['is_expired'])
            ->values()
            ->all();

        $available = Permintaan_komplain::with($relations)
            ->where('status_id', HelpdeskTicketRules::STATUS_DIBUAT_ID)
            ->whereDoesntHave('assignRecords')
            ->orderBy('created_at', 'asc')
            ->limit($limit)
            ->get()
            ->map(function (Permintaan_komplain $ticket) use ($teknisi) {
                $row = $this->serializeKomplain($ticket, $teknisi);
                $row['key'] = 'komplain-' . $ticket->id;
                $row['jenis'] = 'Komplain';
                $row['can_claim'] = !$row['is_expired'];

                return $row;
            })
            ->filter(fn (array $row) => !$row['is_expired'])
            ->values()
            ->all();

        $mine = Permintaan_komplain::with($relations)
            ->where(function ($outer) use ($teknisi) {
                $outer->where(function ($activeQ) use ($teknisi) {
                    $activeQ->whereIn('status_id', [
                        HelpdeskTicketRules::STATUS_PROSES_ID,
                        HelpdeskTicketRules::STATUS_PENDING_ID,
                    ])->whereHas('assignRecords', fn ($q) => $q
                        ->where('user_id', $teknisi->id)
                        ->whereNotNull('proses_at')
                        ->where('is_end', 0));
                })->orWhere(function ($unclosedQ) use ($teknisi) {
                    // Teknisi ke-2+ wajib menutup bagiannya walau tiket sudah Selesai (4)
                    // oleh teknisi lain, termasuk jika belum sempat menekan Mulai Proses.
                    $unclosedQ->where('status_id', HelpdeskTicketRules::STATUS_SELESAI_ID)
                        ->whereHas('assignRecords', fn ($q) => $q
                            ->where('user_id', $teknisi->id)
                            ->where('is_end', 0));
                });
            })
            ->orderByDesc('pending_at')
            ->orderBy('created_at', 'asc')
            ->limit($limit)
            ->get()
            ->map(function (Permintaan_komplain $ticket) use ($teknisi) {
                $row = $this->serializeKomplain($ticket, $teknisi);
                $row['key'] = 'komplain-' . $ticket->id;
                $row['jenis'] = 'Komplain';
                $row['can_claim'] = false;
                $row['can_join'] = false;
                $row['can_resume'] = (int) $ticket->status_id === HelpdeskTicketRules::STATUS_PENDING_ID;

                return $row;
            })
            ->filter(fn (array $row) => !$row['is_expired']
                && ((int) $row['status_id'] !== HelpdeskTicketRules::STATUS_SELESAI_ID
                    || !empty($row['can_finish_my_assignment'])))
            ->values()
            ->all();

        $teamActive = Permintaan_komplain::with($relations)
            ->where('status_id', HelpdeskTicketRules::STATUS_PROSES_ID)
            ->whereHas('assignRecords')
            ->whereDoesntHave('assignRecords', fn ($q) => $q->where('user_id', $teknisi->id))
            ->orderByDesc('proses_at')
            ->limit($limit)
            ->get()
            ->map(function (Permintaan_komplain $ticket) use ($teknisi) {
                $row = $this->serializeKomplain($ticket, $teknisi);
                $row['key'] = 'komplain-' . $ticket->id;
                $row['jenis'] = 'Komplain';
                $row['can_claim'] = false;
                $row['can_join'] = !$row['is_expired'];

                return $row;
            })
            ->filter(fn (array $row) => !$row['is_expired'])
            ->values()
            ->all();

        $active = array_merge($assigned, $available, $mine);

        return response()->json([
            'success' => true,
            'message' => 'Antrean teknisi berhasil diambil.',
            'data' => [
                'assigned' => $assigned,
                'available' => $available,
                'mine' => $mine,
                'team_active' => $teamActive,
                'summary' => [
                    'assigned' => count($assigned),
                    'available' => count($available),
                    'active' => count($mine),
                    'team_active' => count($teamActive),
                    'pending' => collect($mine)->filter(
                        fn (array $row) => (int) $row['status_id'] === HelpdeskTicketRules::STATUS_PENDING_ID
                    )->count(),
                    'near_expired' => collect($active)->filter(
                        fn (array $row) => (int) $row['remaining_seconds'] > 0
                            && (int) $row['remaining_seconds'] <= 3600
                    )->count(),
                ],
            ],
            'meta' => [
                'generated_at' => Carbon::now()->toIso8601String(),
                'limit' => $limit,
            ],
        ]);
    }

    /**
     * Selaras tombol "Proses" pada Tab Ditugaskan Web RSAB (`proses_new` di `dde271b`):
     * Mengisi `assign_komplains.proses_at = now()` untuk memulai perhitungan KPI < 15 menit
     * dan mengubah status tiket ke 2 (Proses).
     */
    public function startProcessKomplain(Request $request, string $ticketNo): JsonResponse
    {
        $request->validate([
            'assign_id' => 'nullable|integer',
            'catatan' => 'nullable|string|max:1000',
        ]);

        /** @var User $actor */
        $actor = $request->user();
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
                'message' => 'Tiket sudah hangus dan tidak dapat diproses.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        $assignQuery = Assign_Komplain::where('permintaan_id', $ticket->id)
            ->where('user_id', $actor->id);
        if ($request->filled('assign_id')) {
            $assignQuery->where('id', $request->integer('assign_id'));
        }
        $assign = $assignQuery->first();

        if (!$assign) {
            return response()->json([
                'success' => false,
                'message' => 'Data tidak boleh diubah, karena Anda bukan teknisi yang ditugaskan.',
                'data' => null,
                'meta' => null,
            ], 403);
        }

        if (!in_array((int) $ticket->status_id, [
            HelpdeskTicketRules::STATUS_DITUGASKAN_ID,
            HelpdeskTicketRules::STATUS_PROSES_ID,
        ], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Tiket tidak berada pada status Ditugaskan/Proses.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        try {
            $now = Carbon::now();
            $note = trim((string) $request->input('catatan', ''));
            $noteText = $note !== '' ? $note : 'ON PROSES';

            DB::transaction(function () use ($ticket, $assign, $actor, $now, $noteText) {
                $assign->update([
                    'proses_at' => $assign->proses_at ?? $now,
                ]);

                $ticketUpdate = [
                    'status_id' => HelpdeskTicketRules::STATUS_PROSES_ID,
                    'keterangan_proses' => $noteText,
                ];
                if (!$ticket->getRawOriginal('proses_at')) {
                    $ticketUpdate['proses_at'] = $now;
                }
                $ticket->update($ticketUpdate);

                History_permintaan_komplain::create([
                    'permintaan_id' => $ticket->id,
                    'status_id' => HelpdeskTicketRules::STATUS_PROSES_ID,
                    'keterangan' => "Teknisi {$actor->name} mulai memproses tiket ({$noteText}).",
                    'user_input' => $actor->id,
                ]);
            });

            $ticket->load(['teknisi', 'assignRecords.user']);

            HelpdeskNotifier::notifyKomplainStatusChanged(
                $ticket,
                HelpdeskTicketRules::STATUS_PROSES_ID,
                $actor,
                $noteText
            );

            return response()->json([
                'success' => true,
                'message' => "Tiket #{$ticket->ticket_no} mulai diproses. Perhitungan KPI < 15 menit berjalan.",
                'data' => $this->serializeKomplain($ticket, $actor),
                'meta' => null,
            ]);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal memulai proses tiket', $e);
        }
    }

    /**
     * Riwayat tiket yang pernah ditangani teknisi login + rating langsung dari `assign_komplains`.
     */
    public function technicianHistory(Request $request): JsonResponse
    {
        /** @var User $teknisi */
        $teknisi = $request->user();
        $perPage = min(max((int) $request->query('per_page', 20), 1), 50);
        $relations = ['teknisi', 'assignRecords.user'];

        $paginator = Permintaan_komplain::with($relations)
            ->whereHas('assignRecords', fn ($q) => $q->where('user_id', $teknisi->id))
            ->whereIn('status_id', [
                HelpdeskTicketRules::STATUS_SELESAI_ID,
                HelpdeskTicketRules::STATUS_SELESAI_USER_ID,
                HelpdeskTicketRules::STATUS_EXPIRED_ID,
                HelpdeskTicketRules::STATUS_BATAL_ID,
            ])
            ->orderByDesc('id')
            ->paginate($perPage);

        $tickets = collect($paginator->items())
            ->map(function (Permintaan_komplain $ticket) use ($teknisi) {
                $row = $this->serializeKomplain($ticket, $teknisi);
                $myRec = $ticket->assignRecords->firstWhere('user_id', $teknisi->id);
                $isEnded = $myRec !== null && (int) ($myRec->is_end ?? 0) === 1;
                $anyAssignHasRating = $ticket->assignRecords->contains(
                    fn (Assign_Komplain $r) => $r->rating !== null
                );
                // Hanya gunakan fallback rating tiket untuk data legacy (belum ada rating per-teknisi).
                // Jika sudah ada teknisi lain yang menerima rating di assign_komplains,
                // teknisi yang belum menutup (is_end=0) atau terlambat menutup (>10 menit)
                // tidak menerima rating, namun hasil kerjanya tetap tercatat di riwayat.
                $myRating = $myRec?->rating !== null
                    ? (int) $myRec->rating
                    : ($isEnded && !$anyAssignHasRating && $ticket->ulasan_at !== null && $ticket->rating !== null
                        ? (int) $ticket->rating
                        : null);
                $rawMyUlasan = $myRec?->ulasan ?? ($myRating !== null ? $ticket->ulasan : null);
                $parsedMyUlasan = HelpdeskTicketRules::parseWebUlasan($rawMyUlasan);

                $row['key'] = 'komplain-' . $ticket->id;
                $row['jenis'] = 'Komplain';
                $row['is_rating_eligible'] = $myRating !== null || ($isEnded && $ticket->ulasan_at === null);
                $row['my_rating'] = $myRating;
                $row['my_ulasan_kategori'] = $parsedMyUlasan['kategori'];
                $row['my_ulasan'] = $rawMyUlasan;
                $row['my_rated_at'] = ($myRec?->ulasan_at ?? ($myRating !== null ? $ticket->ulasan_at : null))?->toIso8601String();

                return $row;
            })
            ->values()
            ->all();

        $ratings = collect($tickets)
            ->pluck('my_rating')
            ->filter(fn ($value) => $value !== null)
            ->map(fn ($value) => (int) $value);

        return response()->json([
            'success' => true,
            'message' => 'Riwayat teknisi berhasil diambil.',
            'data' => [
                'tickets' => $tickets,
                'summary' => [
                    'total' => (int) $paginator->total(),
                    'selesai' => collect($tickets)->filter(
                        fn (array $row) => in_array((int) $row['status_id'], [
                            HelpdeskTicketRules::STATUS_SELESAI_ID,
                            HelpdeskTicketRules::STATUS_SELESAI_USER_ID,
                        ], true)
                    )->count(),
                    'hangus' => collect($tickets)->filter(
                        fn (array $row) => (int) $row['status_id'] === HelpdeskTicketRules::STATUS_EXPIRED_ID
                    )->count(),
                    'rated' => $ratings->count(),
                    'average_rating' => $ratings->isEmpty()
                        ? null
                        : round($ratings->average(), 1),
                ],
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * Teknisi mengklaim tiket Dibuat (1) -> langsung Proses (2) dengan `proses_at = now()`.
     */
    public function claimKomplain(Request $request, string $ticketNo): JsonResponse
    {
        /** @var User $teknisi */
        $teknisi = $request->user();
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
                'message' => 'Tiket sudah hangus dan tidak dapat diklaim.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        if ((int) $ticket->status_id !== HelpdeskTicketRules::STATUS_DIBUAT_ID) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya tiket berstatus Dibuat yang dapat diklaim.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        try {
            $now = Carbon::now();
            $claimed = DB::transaction(function () use ($ticket, $teknisi, $now) {
                /** @var Permintaan_komplain|null $locked */
                $locked = Permintaan_komplain::whereKey($ticket->id)->lockForUpdate()->first();
                if (!$locked || (int) $locked->status_id !== HelpdeskTicketRules::STATUS_DIBUAT_ID) {
                    return null;
                }
                if (Assign_Komplain::where('permintaan_id', $ticket->id)->exists()) {
                    return null;
                }

                Assign_Komplain::create([
                    'permintaan_id' => $ticket->id,
                    'user_id' => $teknisi->id,
                    'status' => 1,
                    'proses_at' => $now,
                    'is_end' => 0,
                ]);

                $locked->update([
                    'status_id' => HelpdeskTicketRules::STATUS_PROSES_ID,
                    'proses_at' => $now,
                    'keterangan_proses' => "Tiket diklaim oleh teknisi {$teknisi->name}.",
                ]);

                History_permintaan_komplain::create([
                    'permintaan_id' => $ticket->id,
                    'status_id' => HelpdeskTicketRules::STATUS_PROSES_ID,
                    'keterangan' => "Tiket diklaim oleh teknisi {$teknisi->name}.",
                    'user_input' => $teknisi->id,
                ]);

                return $locked;
            });

            if ($claimed === null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tiket sudah diklaim teknisi lain atau statusnya berubah.',
                    'data' => null,
                    'meta' => null,
                ], 409);
            }

            $claimed->load(['teknisi', 'assignRecords.user']);

            HelpdeskNotifier::notifyKomplainStatusChanged(
                $claimed,
                HelpdeskTicketRules::STATUS_PROSES_ID,
                $teknisi,
                "Tiket diklaim oleh teknisi {$teknisi->name}."
            );

            return response()->json([
                'success' => true,
                'message' => "Tiket #{$claimed->ticket_no} berhasil diklaim.",
                'data' => $this->serializeKomplain($claimed, $teknisi),
                'meta' => null,
            ]);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengklaim tiket', $e);
        }
    }

    /**
     * Teknisi kedua bergabung menangani tiket yang sedang Proses/Pending.
     */
    public function joinKomplain(Request $request, string $ticketNo): JsonResponse
    {
        /** @var User $teknisi */
        $teknisi = $request->user();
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
                'message' => 'Tiket sudah hangus (melewati 24 jam) dan tidak dapat diikuti.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        if (!in_array((int) $ticket->status_id, [
            HelpdeskTicketRules::STATUS_PROSES_ID,
            HelpdeskTicketRules::STATUS_PENDING_ID,
            HelpdeskTicketRules::STATUS_DITUGASKAN_ID,
        ], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya tiket yang sedang Ditugaskan, Proses, atau Pending yang dapat diikuti teknisi lain.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        try {
            $now = Carbon::now();
            $joinOutcome = DB::transaction(function () use ($ticket, $teknisi, $now) {
                /** @var Permintaan_komplain|null $locked */
                $locked = Permintaan_komplain::whereKey($ticket->id)->lockForUpdate()->first();
                if (!$locked || !in_array((int) $locked->status_id, [
                    HelpdeskTicketRules::STATUS_PROSES_ID,
                    HelpdeskTicketRules::STATUS_PENDING_ID,
                    HelpdeskTicketRules::STATUS_DITUGASKAN_ID,
                ], true)) {
                    return ['error' => 'invalid_status'];
                }

                $alreadyAssigned = Assign_Komplain::where('permintaan_id', $locked->id)
                    ->where('user_id', $teknisi->id)
                    ->exists();
                if ($alreadyAssigned) {
                    return ['error' => 'already_assigned'];
                }

                $isDitugaskan = (int) $locked->status_id === HelpdeskTicketRules::STATUS_DITUGASKAN_ID;
                Assign_Komplain::create([
                    'permintaan_id' => $locked->id,
                    'user_id' => $teknisi->id,
                    'status' => 1,
                    'proses_at' => $isDitugaskan ? null : $now,
                    'is_end' => 0,
                ]);

                $cleanName = MobileRoles::cleanDisplayName($teknisi->name);
                History_permintaan_komplain::create([
                    'permintaan_id' => $locked->id,
                    'status_id' => (int) $locked->status_id,
                    'keterangan' => "Teknisi {$cleanName} bergabung menangani tiket.",
                    'user_input' => $teknisi->id,
                ]);

                return ['ticket' => $locked];
            });

            if (($joinOutcome['error'] ?? null) === 'already_assigned') {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda sudah ter-assign pada tiket ini.',
                    'data' => null,
                    'meta' => null,
                ], 409);
            }
            if (($joinOutcome['error'] ?? null) === 'invalid_status') {
                return response()->json([
                    'success' => false,
                    'message' => 'Hanya tiket yang sedang Ditugaskan, Proses, atau Pending yang dapat diikuti teknisi lain.',
                    'data' => null,
                    'meta' => null,
                ], 422);
            }

            /** @var Permintaan_komplain $joinedTicket */
            $joinedTicket = $joinOutcome['ticket'];
            $joinedTicket->load(['teknisi', 'assignRecords.user']);
            $cleanName = MobileRoles::cleanDisplayName($teknisi->name);

            HelpdeskNotifier::notifyKomplainStatusChanged(
                $joinedTicket,
                (int) $joinedTicket->status_id,
                $teknisi,
                "Teknisi {$cleanName} bergabung menangani tiket.",
                [],
                'joined'
            );

            return response()->json([
                'success' => true,
                'message' => "Anda berhasil bergabung menangani tiket #{$joinedTicket->ticket_no}.",
                'data' => $this->serializeKomplain($joinedTicket, $teknisi),
                'meta' => null,
            ]);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal bergabung menangani tiket', $e);
        }
    }

    /**
     * Lanjutkan tiket Pending (3) -> Proses (2).
     */
    public function resumeKomplain(Request $request, string $ticketNo): JsonResponse
    {
        $request->validate([
            'catatan' => 'nullable|string|max:1000',
        ]);

        /** @var User $teknisi */
        $teknisi = $request->user();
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
                'message' => 'Tiket sudah hangus dan tidak dapat dilanjutkan.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        $isAssigned = Assign_Komplain::where('permintaan_id', $ticket->id)
            ->where('user_id', $teknisi->id)
            ->exists();

        if (!$isAssigned) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Hanya teknisi yang ter-assign yang dapat melanjutkan tiket.',
                'data' => null,
                'meta' => null,
            ], 403);
        }

        if ((int) $ticket->status_id !== HelpdeskTicketRules::STATUS_PENDING_ID) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya tiket berstatus Pending yang dapat dilanjutkan.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        try {
            $now = Carbon::now();
            $catatan = trim((string) $request->input('catatan', ''));

            $resumed = DB::transaction(function () use ($ticket, $teknisi, $now, $catatan) {
                /** @var Permintaan_komplain|null $locked */
                $locked = Permintaan_komplain::whereKey($ticket->id)->lockForUpdate()->first();
                if (!$locked || (int) $locked->status_id !== HelpdeskTicketRules::STATUS_PENDING_ID) {
                    return null;
                }

                $note = $catatan !== ''
                    ? $catatan
                    : "Tiket dilanjutkan oleh teknisi {$teknisi->name}.";

                $locked->update([
                    'status_id' => HelpdeskTicketRules::STATUS_PROSES_ID,
                    'proses_at' => $locked->getRawOriginal('proses_at') ?: $now,
                    'keterangan_proses' => $note,
                ]);

                Assign_Komplain::where('permintaan_id', $ticket->id)
                    ->where('user_id', $teknisi->id)
                    ->whereNull('proses_at')
                    ->update(['proses_at' => $now]);

                History_permintaan_komplain::create([
                    'permintaan_id' => $ticket->id,
                    'status_id' => HelpdeskTicketRules::STATUS_PROSES_ID,
                    'keterangan' => $note,
                    'user_input' => $teknisi->id,
                ]);

                return $locked;
            });

            if ($resumed === null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Status tiket berubah saat proses dilanjutkan. Muat ulang dan coba lagi.',
                    'data' => null,
                    'meta' => null,
                ], 409);
            }

            $resumed->load(['teknisi', 'assignRecords.user']);

            HelpdeskNotifier::notifyKomplainStatusChanged(
                $resumed,
                HelpdeskTicketRules::STATUS_PROSES_ID,
                $teknisi,
                $catatan,
                [],
                'resumed'
            );

            return response()->json([
                'success' => true,
                'message' => "Tiket #{$resumed->ticket_no} dilanjutkan.",
                'data' => $this->serializeKomplain($resumed, $teknisi),
                'meta' => null,
            ]);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal melanjutkan tiket', $e);
        }
    }

    /**
     * Batalkan tiket aktif dengan alasan wajib.
     */
    public function cancelKomplain(Request $request, string $ticketNo): JsonResponse
    {
        $validated = $request->validate([
            'alasan' => 'required|string|min:5|max:1000',
        ], [
            'alasan.required' => 'Alasan pembatalan wajib diisi.',
            'alasan.min' => 'Alasan pembatalan minimal 5 karakter.',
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
                'message' => 'Tiket sudah hangus dan tidak dapat dibatalkan.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        $currentStatus = (int) $ticket->status_id;
        if (!in_array($currentStatus, [1, 8, 2, 3], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Tiket tidak dapat dibatalkan pada status saat ini.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        if (!MobileRoles::isAdmin($actor)) {
            $isAssigned = Assign_Komplain::where('permintaan_id', $ticket->id)
                ->where('user_id', $actor->id)
                ->exists();
            if (!$isAssigned) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak. Hanya teknisi yang ter-assign yang dapat membatalkan.',
                    'data' => null,
                    'meta' => null,
                ], 403);
            }
        }

        try {
            $alasan = trim($validated['alasan']);
            $cancelled = DB::transaction(function () use ($ticket, $actor, $alasan) {
                /** @var Permintaan_komplain|null $locked */
                $locked = Permintaan_komplain::whereKey($ticket->id)->lockForUpdate()->first();
                if (!$locked || !in_array((int) $locked->status_id, [1, 8, 2, 3], true)) {
                    return null;
                }

                $locked->update([
                    'status_id' => HelpdeskTicketRules::STATUS_BATAL_ID,
                    'batal_at' => Carbon::now(),
                    'keterangan_batal' => $alasan,
                ]);

                History_permintaan_komplain::create([
                    'permintaan_id' => $ticket->id,
                    'status_id' => HelpdeskTicketRules::STATUS_BATAL_ID,
                    'keterangan' => $alasan,
                    'user_input' => $actor->id,
                ]);

                return $locked;
            });

            if ($cancelled === null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Status tiket berubah saat pembatalan. Muat ulang dan coba lagi.',
                    'data' => null,
                    'meta' => null,
                ], 409);
            }

            $cancelled->load(['teknisi', 'assignRecords.user']);

            HelpdeskNotifier::notifyKomplainStatusChanged(
                $cancelled,
                HelpdeskTicketRules::STATUS_BATAL_ID,
                $actor,
                $alasan
            );

            return response()->json([
                'success' => true,
                'message' => "Tiket #{$cancelled->ticket_no} dibatalkan.",
                'data' => $this->serializeKomplain($cancelled, $actor),
                'meta' => null,
            ]);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal membatalkan tiket', $e);
        }
    }
}
