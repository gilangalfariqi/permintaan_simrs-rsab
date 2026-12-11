<?php

namespace App\Support;

use App\Models\Assign_Komplain;
use App\Models\Permintaan;
use App\Models\Permintaan_komplain;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Self-hosted notification dispatcher untuk Mobile Helpdesk IT RSAB.
 *
 * Penyimpanan memakai tabel `cache` resmi bawaan Laravel (`0001_01_01_000001_create_cache_table`)
 * sehingga 100% kompatibel dengan skema database Web RSAB (`gitea/main`) tanpa migrasi tambahan.
 * Mendukung notifikasi perubahan status teknisi (Ditugaskan, Proses, Pending, Lanjutkan, Selesai,
 * Batal, Gabung Tim, Buka Ulang, Rating) baik yang dipicu dari Mobile App maupun Web Browser.
 */
class HelpdeskNotifier
{
    private const MAX_ITEMS_PER_USER = 100;
    private const SEQ_KEY = 'mobile_notif:seq';

    private static function inboxKey(int $userId): string
    {
        return "mobile_notif:inbox:{$userId}";
    }

    private static function webSnapshotKey(int $userId): string
    {
        return "mobile_notif:web_snap:{$userId}";
    }

    private static function nextId(): int
    {
        try {
            $seq = Cache::increment(self::SEQ_KEY);
            if (is_int($seq) && $seq > 0) {
                return $seq;
            }
        } catch (\Throwable) {
            // Fallback bila driver cache tidak mendukung atomic increment
        }

        $current = (int) Cache::get(self::SEQ_KEY, 0) + 1;
        Cache::forever(self::SEQ_KEY, $current);

        return $current;
    }

    /**
     * Ambil seluruh notifikasi mentah milik user (terbaru di indeks 0).
     *
     * @return list<array<string, mixed>>
     */
    public static function getInbox(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        try {
            $items = Cache::get(self::inboxKey($userId), []);
            return is_array($items) ? array_values($items) : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Simpan kembali inbox user ke cache permanen.
     *
     * @param  list<array<string, mixed>>  $items
     */
    private static function saveInbox(int $userId, array $items): void
    {
        $trimmed = array_slice(array_values($items), 0, self::MAX_ITEMS_PER_USER);
        Cache::forever(self::inboxKey($userId), $trimmed);
    }

    /**
     * Kirim notifikasi ke daftar user ID tertentu (otomatis deduplikasi penerima & dedup_key).
     *
     * @param  array<int|string|null>  $userIds
     * @param  array<string, mixed>  $data
     */
    public static function notifyUsers(
        array $userIds,
        string $type,
        string $title,
        string $body,
        ?string $ticketNo = null,
        string $ticketJenis = 'Komplain',
        array $data = [],
        ?int $excludeUserId = null,
        ?string $dedupKey = null
    ): void {
        try {
            $ids = array_values(array_unique(array_filter(
                array_map(static fn ($id) => (int) $id, $userIds),
                static fn (int $id) => $id > 0 && ($excludeUserId === null || $id !== $excludeUserId)
            )));

            if ($ids === []) {
                return;
            }

            $nowIso = Carbon::now()->toIso8601String();
            $cleanType = mb_substr($type, 0, 50);
            $cleanTitle = mb_substr($title, 0, 160);
            $cleanJenis = mb_substr($ticketJenis, 0, 30);

            foreach ($ids as $uid) {
                $inbox = self::getInbox($uid);

                if ($dedupKey !== null && $dedupKey !== '') {
                    $alreadyExists = false;
                    foreach ($inbox as $existing) {
                        if (($existing['dedup_key'] ?? null) === $dedupKey) {
                            $alreadyExists = true;
                            break;
                        }
                    }
                    if ($alreadyExists) {
                        continue;
                    }
                }

                $entry = [
                    'id' => self::nextId(),
                    'user_id' => $uid,
                    'type' => $cleanType,
                    'title' => $cleanTitle,
                    'body' => $body,
                    'ticket_no' => $ticketNo,
                    'ticket_jenis' => $cleanJenis,
                    'data' => $data,
                    'dedup_key' => $dedupKey,
                    'read_at' => null,
                    'created_at' => $nowIso,
                ];

                array_unshift($inbox, $entry);
                self::saveInbox($uid, $inbox);
            }
        } catch (\Throwable) {
            // Jangan gagalkan operasi bisnis utama bila notifikasi gagal disimpan.
        }
    }

    /**
     * Tandai 1 notifikasi sebagai sudah dibaca.
     *
     * @return array{id: int, unread_count: int}|null
     */
    public static function markRead(int $userId, int $notifId): ?array
    {
        $inbox = self::getInbox($userId);
        $found = false;
        $nowIso = Carbon::now()->toIso8601String();

        foreach ($inbox as &$item) {
            if ((int) ($item['id'] ?? 0) === $notifId) {
                $found = true;
                if (($item['read_at'] ?? null) === null) {
                    $item['read_at'] = $nowIso;
                }
                break;
            }
        }
        unset($item);

        if (!$found) {
            return null;
        }

        self::saveInbox($userId, $inbox);

        $unread = 0;
        foreach ($inbox as $item) {
            if (($item['read_at'] ?? null) === null) {
                $unread++;
            }
        }

        return [
            'id' => $notifId,
            'unread_count' => $unread,
        ];
    }

    /**
     * Tandai seluruh notifikasi milik user sebagai sudah dibaca.
     */
    public static function markAllRead(int $userId): int
    {
        $inbox = self::getInbox($userId);
        $marked = 0;
        $nowIso = Carbon::now()->toIso8601String();

        foreach ($inbox as &$item) {
            if (($item['read_at'] ?? null) === null) {
                $item['read_at'] = $nowIso;
                $marked++;
            }
        }
        unset($item);

        if ($marked > 0) {
            self::saveInbox($userId, $inbox);
        }

        return $marked;
    }

    /**
     * Cari user ID pelapor berdasarkan nama/username (`pic`) pada komplain.
     *
     * @return list<int>
     */
    public static function resolveKomplainReporterUserIds(Permintaan_komplain $ticket): array
    {
        $pic = mb_strtolower(trim((string) ($ticket->pic ?? '')));
        if ($pic === '' || $pic === '-') {
            return [];
        }

        try {
            $ids = User::where('is_active', 1)
                ->where(function ($q) use ($pic) {
                    $q->whereRaw('LOWER(TRIM(name)) = ?', [$pic])
                        ->orWhereRaw('LOWER(TRIM(username)) = ?', [$pic]);
                })
                ->pluck('id')
                ->map(static fn ($id) => (int) $id)
                ->all();

            $prevIds = MobileProfileStore::findUserIdsByPreviousName($pic);
            if ($prevIds !== []) {
                $activePrev = User::where('is_active', 1)
                    ->whereIn('id', $prevIds)
                    ->pluck('id')
                    ->map(static fn ($id) => (int) $id)
                    ->all();
                $ids = array_values(array_unique(array_merge($ids, $activePrev)));
            }

            return $ids;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Cari user ID pemohon berdasarkan email/nama/username pada Permintaan IT.
     *
     * @return list<int>
     */
    public static function resolvePermintaanReporterUserIds(Permintaan $ticket): array
    {
        $email = mb_strtolower(trim((string) ($ticket->email ?? '')));
        $pic = mb_strtolower(trim((string) ($ticket->pic ?? '')));
        if ($email === '' && ($pic === '' || $pic === '-')) {
            return [];
        }

        try {
            $ids = User::where('is_active', 1)
                ->where(function ($q) use ($email, $pic) {
                    if ($email !== '') {
                        $q->orWhereRaw('LOWER(TRIM(email)) = ?', [$email]);
                    }
                    if ($pic !== '' && $pic !== '-') {
                        $q->orWhereRaw('LOWER(TRIM(name)) = ?', [$pic])
                            ->orWhereRaw('LOWER(TRIM(username)) = ?', [$pic]);
                    }
                })
                ->pluck('id')
                ->map(static fn ($id) => (int) $id)
                ->all();

            if ($pic !== '' && $pic !== '-') {
                $prevIds = MobileProfileStore::findUserIdsByPreviousName($pic);
                if ($prevIds !== []) {
                    $activePrev = User::where('is_active', 1)
                        ->whereIn('id', $prevIds)
                        ->pluck('id')
                        ->map(static fn ($id) => (int) $id)
                        ->all();
                    $ids = array_values(array_unique(array_merge($ids, $activePrev)));
                }
            }

            return $ids;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Kirim notifikasi terstruktur saat status komplain berubah (Ditugaskan, Mulai Proses,
     * Gabung Tim, Pending, Lanjutkan, Selesai / Menunggu Rating, Batal, Buka Ulang, Selesai User).
     *
     * @param  list<int>  $assignedTechIds
     */
    public static function notifyKomplainStatusChanged(
        Permintaan_komplain $ticket,
        int $newStatusId,
        ?User $actor = null,
        string $note = '',
        array $assignedTechIds = [],
        ?string $eventOverride = null
    ): void {
        try {
            $ticketNo = (string) $ticket->ticket_no;
            $actorId = $actor ? (int) $actor->id : null;
            $actorName = $actor ? MobileRoles::cleanDisplayName((string) $actor->name) : 'Staf IT';
            $unit = (string) ($ticket->unit_kerja ?? '-');
            $kerusakan = (string) ($ticket->kerusakan ?? 'Komplain IT');
            $cleanNote = trim($note);

            $reporterIds = self::resolveKomplainReporterUserIds($ticket);
            if ($assignedTechIds === []) {
                $assignedTechIds = Assign_Komplain::where('permintaan_id', $ticket->id)
                    ->pluck('user_id')
                    ->map(static fn ($id) => (int) $id)
                    ->all();
            }

            $techNames = $assignedTechIds !== []
                ? User::whereIn('id', $assignedTechIds)
                    ->pluck('name')
                    ->map(static fn ($n) => MobileRoles::cleanDisplayName((string) $n))
                    ->implode(', ')
                : $actorName;
            $statusLabel = HelpdeskTicketRules::statusLabel($newStatusId);
            $meta = [
                'status_id' => $newStatusId,
                'status' => $statusLabel,
                'actor' => $actorName,
                'unit_kerja' => $unit,
            ];

            // Event khusus: teknisi bergabung menangani tiket
            if ($eventOverride === 'joined') {
                self::notifyUsers(
                    $reporterIds,
                    'ticket_joined',
                    "Teknisi Bergabung #{$ticketNo}",
                    "Teknisi {$actorName} bergabung menangani laporan Anda ({$kerusakan}).",
                    $ticketNo,
                    'Komplain',
                    $meta,
                    $actorId
                );
                self::notifyUsers(
                    $assignedTechIds,
                    'ticket_joined',
                    "Rekan Teknisi Bergabung #{$ticketNo}",
                    "{$actorName} bergabung membantu penanganan tiket {$unit}.",
                    $ticketNo,
                    'Komplain',
                    $meta,
                    $actorId
                );
                return;
            }

            // Event khusus: tiket dibuka ulang oleh pelapor
            if ($eventOverride === 'reopened') {
                $body = $cleanNote !== ''
                    ? "Pelapor {$ticket->pic} membuka ulang tiket: {$cleanNote}"
                    : "Pelapor {$ticket->pic} membuka ulang tiket karena kendala belum tuntas.";
                self::notifyUsers(
                    $assignedTechIds,
                    'ticket_reopened',
                    "Tiket Dibuka Ulang #{$ticketNo}",
                    $body,
                    $ticketNo,
                    'Komplain',
                    $meta,
                    $actorId
                );
                self::notifyAdmins(
                    'ticket_reopened',
                    "Tiket Dibuka Ulang #{$ticketNo}",
                    $body,
                    $ticketNo,
                    'Komplain',
                    $meta,
                    $actorId
                );
                return;
            }

            // Event khusus: dilanjutkan dari Pending -> Proses
            if ($eventOverride === 'resumed') {
                $body = $cleanNote !== ''
                    ? "Teknisi {$actorName} melanjutkan penanganan tiket: {$cleanNote}"
                    : "Teknisi {$actorName} melanjutkan penanganan tiket Anda ({$kerusakan}).";
                self::notifyUsers(
                    $reporterIds,
                    'ticket_resumed',
                    "Tiket #{$ticketNo} Dilanjutkan",
                    $body,
                    $ticketNo,
                    'Komplain',
                    $meta,
                    $actorId
                );
                self::notifyAdmins(
                    'ticket_resumed',
                    "Tiket #{$ticketNo} Dilanjutkan",
                    "Teknisi {$actorName} melanjutkan tiket {$unit}.",
                    $ticketNo,
                    'Komplain',
                    $meta,
                    $actorId
                );
                return;
            }

            switch ($newStatusId) {
                case HelpdeskTicketRules::STATUS_DITUGASKAN_ID:
                    // Notifikasi ke teknisi yang baru ditugaskan
                    self::notifyUsers(
                        $assignedTechIds,
                        'ticket_assigned',
                        "Penugasan Tiket Baru #{$ticketNo}",
                        "{$unit}: {$kerusakan}. Klik Mulai Proses untuk memulai KPI < 15 menit.",
                        $ticketNo,
                        'Komplain',
                        $meta,
                        $actorId,
                        "komplain:{$ticket->id}:assigned:" . implode('-', $assignedTechIds)
                    );
                    // Notifikasi ke pelapor bahwa teknisi telah ditugaskan
                    self::notifyUsers(
                        $reporterIds,
                        'ticket_status_changed',
                        "Tiket #{$ticketNo} Ditugaskan",
                        "Teknisi {$techNames} telah ditugaskan menangani laporan Anda.",
                        $ticketNo,
                        'Komplain',
                        $meta,
                        $actorId,
                        "komplain:{$ticket->id}:status:8"
                    );
                    break;

                case HelpdeskTicketRules::STATUS_PROSES_ID:
                    $procBody = "Teknisi {$actorName} sedang memproses laporan Anda ({$kerusakan}).";
                    self::notifyUsers(
                        $reporterIds,
                        'ticket_in_progress',
                        "Tiket #{$ticketNo} Sedang Diproses",
                        $procBody,
                        $ticketNo,
                        'Komplain',
                        $meta,
                        $actorId,
                        "komplain:{$ticket->id}:status:2"
                    );
                    self::notifyAdmins(
                        'ticket_in_progress',
                        "Tiket #{$ticketNo} Diproses",
                        "Teknisi {$actorName} mulai memproses tiket {$unit}.",
                        $ticketNo,
                        'Komplain',
                        $meta,
                        $actorId
                    );
                    break;

                case HelpdeskTicketRules::STATUS_PENDING_ID:
                    $pendBody = $cleanNote !== ''
                        ? "Teknisi {$actorName} menunda tiket: {$cleanNote}"
                        : "Teknisi {$actorName} mengubah status tiket ke Pending.";
                    self::notifyUsers(
                        $reporterIds,
                        'ticket_pending',
                        "Tiket #{$ticketNo} Berstatus Pending",
                        $pendBody,
                        $ticketNo,
                        'Komplain',
                        $meta,
                        $actorId
                    );
                    self::notifyAdmins(
                        'ticket_pending',
                        "Tiket #{$ticketNo} Pending",
                        "{$unit} — {$pendBody}",
                        $ticketNo,
                        'Komplain',
                        $meta,
                        $actorId
                    );
                    break;

                case HelpdeskTicketRules::STATUS_SELESAI_ID:
                    $doneBody = $eventOverride === 'backdate'
                        ? "Penanganan tiket oleh {$techNames} telah diselesaikan (Tools Admin). Berikan rating & ulasan Anda."
                        : "Teknisi {$actorName} telah menyelesaikan penanganan. Berikan rating & ulasan untuk menutup tiket.";
                    self::notifyUsers(
                        $reporterIds,
                        'ticket_awaiting_rating',
                        "Tiket #{$ticketNo} Selesai Ditangani",
                        $doneBody,
                        $ticketNo,
                        'Komplain',
                        array_merge($meta, ['display_status' => 'Menunggu Rating']),
                        $actorId,
                        "komplain:{$ticket->id}:status:4"
                    );
                    // Ingatkan rekan teknisi lain yang belum menutup tugasnya (is_end = 0)
                    $unclosedPeerIds = Assign_Komplain::where('permintaan_id', $ticket->id)
                        ->where('is_end', 0)
                        ->pluck('user_id')
                        ->map(static fn ($id) => (int) $id)
                        ->all();
                    if ($unclosedPeerIds !== []) {
                        self::notifyUsers(
                            $unclosedPeerIds,
                            'ticket_completed',
                            "Tutup Tugas Tiket #{$ticketNo}",
                            "{$actorName} menandai tiket selesai. Selesaikan bagian Anda agar KPI & rating tercatat.",
                            $ticketNo,
                            'Komplain',
                            $meta,
                            $actorId
                        );
                    }
                    if ($eventOverride === 'backdate' && $assignedTechIds !== []) {
                        self::notifyUsers(
                            $assignedTechIds,
                            'ticket_completed',
                            "Penugasan #{$ticketNo} Ditutup Admin",
                            "Admin {$actorName} menutup penugasan Anda pada tiket {$unit} (backdate).",
                            $ticketNo,
                            'Komplain',
                            $meta,
                            $actorId
                        );
                    }
                    self::notifyAdmins(
                        'ticket_completed',
                        "Tiket #{$ticketNo} Selesai",
                        "Diselesaikan oleh {$actorName} ({$unit}) — Menunggu Rating pelapor.",
                        $ticketNo,
                        'Komplain',
                        $meta,
                        $actorId
                    );
                    break;

                case HelpdeskTicketRules::STATUS_BATAL_ID:
                    $cancelBody = $cleanNote !== ''
                        ? "Dibatalkan oleh {$actorName}: {$cleanNote}"
                        : "Tiket dibatalkan oleh {$actorName}.";
                    self::notifyUsers(
                        $reporterIds,
                        'ticket_cancelled',
                        "Tiket #{$ticketNo} Dibatalkan",
                        $cancelBody,
                        $ticketNo,
                        'Komplain',
                        $meta,
                        $actorId,
                        "komplain:{$ticket->id}:status:5"
                    );
                    self::notifyAdmins(
                        'ticket_cancelled',
                        "Tiket #{$ticketNo} Dibatalkan",
                        "{$unit} — {$cancelBody}",
                        $ticketNo,
                        'Komplain',
                        $meta,
                        $actorId
                    );
                    break;

                case HelpdeskTicketRules::STATUS_SELESAI_USER_ID:
                    $userDoneBody = $cleanNote !== ''
                        ? "Pelapor {$ticket->pic} menyelesaikan tiket secara mandiri: {$cleanNote}"
                        : "Pelapor {$ticket->pic} menyelesaikan tiket secara mandiri.";
                    self::notifyActiveTechniciansAndAdmins(
                        'ticket_completed_by_user',
                        "Tiket #{$ticketNo} Selesai Oleh Pelapor",
                        $userDoneBody,
                        $ticketNo,
                        'Komplain',
                        $meta,
                        $actorId
                    );
                    break;
            }
        } catch (\Throwable) {
            // Non-blocking
        }
    }

    /**
     * Sinkronisasi otomatis perubahan status yang terjadi lewat WEB Browser RSAB
     * (`AdminPermintaanController` / `ToolsController`) agar pelapor & teknisi di
     * aplikasi Mobile tetap menerima notifikasi saat status berubah di Web.
     */
    public static function syncWebStatusTransitionsForUser(User $user): void
    {
        try {
            $userId = (int) $user->id;
            if ($userId <= 0) {
                return;
            }

            $snapKey = self::webSnapshotKey($userId);
            $previous = Cache::get($snapKey);
            $isFirstSnapshot = !is_array($previous);
            $snapshot = is_array($previous) ? $previous : [];

            $nameLower = mb_strtolower(trim((string) $user->name));
            $userLower = mb_strtolower(trim((string) $user->username));

            // 1. Cek tiket milik pelapor yang berubah status (misal diubah teknisi via Web)
            $myTickets = Permintaan_komplain::where(function ($q) use ($nameLower, $userLower) {
                $q->whereRaw('LOWER(TRIM(pic)) = ?', [$nameLower])
                    ->orWhereRaw('LOWER(TRIM(pic)) = ?', [$userLower]);
            })
                ->orderByDesc('id')
                ->limit(30)
                ->get(['id', 'ticket_no', 'status_id', 'kerusakan', 'unit_kerja', 'ulasan_at', 'keterangan_pending', 'keterangan_batal']);

            foreach ($myTickets as $ticket) {
                $key = "k:{$ticket->id}";
                $currentStatus = (int) $ticket->status_id;
                $prevStatus = isset($snapshot[$key]) ? (int) $snapshot[$key] : null;
                $snapshot[$key] = $currentStatus;

                if ($isFirstSnapshot || $prevStatus === null || $prevStatus === $currentStatus) {
                    continue;
                }

                // Status berubah sejak polling terakhir (kemungkinan dari Web) -> kirim notif dengan dedup_key!
                $dedup = "komplain:{$ticket->id}:status:{$currentStatus}";
                [$type, $title, $body] = match ($currentStatus) {
                    HelpdeskTicketRules::STATUS_DITUGASKAN_ID => [
                        'ticket_status_changed',
                        "Tiket #{$ticket->ticket_no} Ditugaskan",
                        "Teknisi IT telah ditugaskan menangani laporan Anda ({$ticket->kerusakan}).",
                    ],
                    HelpdeskTicketRules::STATUS_PROSES_ID => [
                        'ticket_in_progress',
                        "Tiket #{$ticket->ticket_no} Sedang Diproses",
                        "Teknisi IT mulai memproses laporan Anda ({$ticket->kerusakan}).",
                    ],
                    HelpdeskTicketRules::STATUS_PENDING_ID => [
                        'ticket_pending',
                        "Tiket #{$ticket->ticket_no} Berstatus Pending",
                        trim((string) ($ticket->keterangan_pending ?? '')) !== ''
                            ? 'Kendala: ' . trim((string) $ticket->keterangan_pending)
                            : 'Penanganan tiket sementara ditunda oleh teknisi IT.',
                    ],
                    HelpdeskTicketRules::STATUS_SELESAI_ID => [
                        'ticket_awaiting_rating',
                        "Tiket #{$ticket->ticket_no} Selesai Ditangani",
                        'Penanganan selesai. Silakan berikan rating & ulasan Anda.',
                    ],
                    HelpdeskTicketRules::STATUS_BATAL_ID => [
                        'ticket_cancelled',
                        "Tiket #{$ticket->ticket_no} Dibatalkan",
                        trim((string) ($ticket->keterangan_batal ?? '')) !== ''
                            ? 'Alasan: ' . trim((string) $ticket->keterangan_batal)
                            : 'Tiket komplain dibatalkan oleh tim IT.',
                    ],
                    default => [null, null, null],
                };

                if ($type !== null) {
                    self::notifyUsers(
                        [$userId],
                        $type,
                        $title,
                        $body,
                        (string) $ticket->ticket_no,
                        'Komplain',
                        [
                            'status_id' => $currentStatus,
                            'status' => HelpdeskTicketRules::statusLabel($currentStatus),
                            'source' => 'web_sync',
                        ],
                        null,
                        $dedup
                    );
                }
            }

            // 2. Jika user adalah teknisi, deteksi penugasan baru yang dibuat lewat Web
            if (MobileRoles::isTechnician($user)) {
                $assignedRows = DB::table('assign_komplains as ak')
                    ->join('permintaan_komplains as pk', 'pk.id', '=', 'ak.permintaan_id')
                    ->where('ak.user_id', $userId)
                    ->whereIn('pk.status_id', [
                        HelpdeskTicketRules::STATUS_DITUGASKAN_ID,
                        HelpdeskTicketRules::STATUS_PROSES_ID,
                    ])
                    ->whereNull('ak.proses_at')
                    ->orderByDesc('ak.id')
                    ->limit(20)
                    ->get(['ak.id as assign_id', 'pk.id as komplain_id', 'pk.ticket_no', 'pk.unit_kerja', 'pk.kerusakan']);

                foreach ($assignedRows as $row) {
                    $aKey = "a:{$row->assign_id}";
                    $wasSeen = isset($snapshot[$aKey]);
                    $snapshot[$aKey] = 1;
                    if ($isFirstSnapshot || $wasSeen) {
                        continue;
                    }

                    self::notifyUsers(
                        [$userId],
                        'ticket_assigned',
                        "Penugasan Tiket Baru #{$row->ticket_no}",
                        "{$row->unit_kerja}: {$row->kerusakan}. Klik Mulai Proses untuk memulai KPI < 15 menit.",
                        (string) $row->ticket_no,
                        'Komplain',
                        ['status_id' => HelpdeskTicketRules::STATUS_DITUGASKAN_ID, 'source' => 'web_sync'],
                        null,
                        "assign:{$row->assign_id}:new"
                    );
                }
            }

            // Batasi ukuran snapshot agar tetap ringan
            if (count($snapshot) > 80) {
                $snapshot = array_slice($snapshot, -80, null, true);
            }
            Cache::forever($snapKey, $snapshot);
        } catch (\Throwable) {
            // Non-blocking
        }
    }

    /**
     * Kirim notifikasi ke semua teknisi aktif (prioritas On-Duty) dan Admin IT aktif.
     *
     * @param  array<string, mixed>  $data
     */
    public static function notifyActiveTechniciansAndAdmins(
        string $type,
        string $title,
        string $body,
        ?string $ticketNo = null,
        string $ticketJenis = 'Komplain',
        array $data = [],
        ?int $excludeUserId = null
    ): void {
        try {
            $onDutyIds = User::where('is_teknisi', 1)
                ->where('is_active', 1)
                ->where('is_on_duty', true)
                ->pluck('id')
                ->all();

            $techIds = $onDutyIds !== []
                ? $onDutyIds
                : User::where('is_teknisi', 1)
                    ->where('is_active', 1)
                    ->pluck('id')
                    ->all();

            $adminIds = User::where('role_id', '>', 0)
                ->where('is_active', 1)
                ->pluck('id')
                ->all();

            self::notifyUsers(
                array_merge($techIds, $adminIds),
                $type,
                $title,
                $body,
                $ticketNo,
                $ticketJenis,
                $data,
                $excludeUserId
            );
        } catch (\Throwable) {
            // Non-blocking
        }
    }

    /**
     * Kirim notifikasi hanya ke Admin IT aktif (misal untuk Permintaan IT Aplikasi/Data).
     *
     * @param  array<string, mixed>  $data
     */
    public static function notifyAdmins(
        string $type,
        string $title,
        string $body,
        ?string $ticketNo = null,
        string $ticketJenis = 'Permintaan',
        array $data = [],
        ?int $excludeUserId = null
    ): void {
        try {
            $adminIds = User::where('role_id', '>', 0)
                ->where('is_active', 1)
                ->pluck('id')
                ->all();

            self::notifyUsers(
                $adminIds,
                $type,
                $title,
                $body,
                $ticketNo,
                $ticketJenis,
                $data,
                $excludeUserId
            );
        } catch (\Throwable) {
            // Non-blocking
        }
    }
}
