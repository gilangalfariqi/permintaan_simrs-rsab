<?php

namespace App\Support;

use App\Console\Commands\ExpireOverdueTickets;
use App\Models\Assign_Komplain;
use App\Models\History_permintaan_komplain;
use App\Models\Permintaan_komplain;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Aturan bisnis terpusat Helpdesk IT — 100% selaras skema & flow Web RSAB terbaru (`gitea/main`):
 * - Status: 1=Dibuat, 8=Ditugaskan, 2=Proses, 3=Pending, 4=Selesai, 5=Batal, 6=Hangus, 7=Selesai By User
 * - Siklus per-teknisi pada `assign_komplains`: `proses_at`, `selesai_at`, `is_end`, `rating`, `ulasan`, `ulasan_at`
 * - Pewarisan ulasan 10 menit bagi teknisi ke-2 yang menutup tugas setelah pelapor memberi ulasan
 * - QR Petugas On-Duty (`users.is_on_duty`, `users.on_duty_since`) & QR Stiker Ruangan statis
 */
class HelpdeskTicketRules
{
    public const STATUS_EXPIRED_ID = ExpireOverdueTickets::STATUS_EXPIRED_ID; // 6
    public const SESSION_HOURS = 24;
    public const RATING_WINDOW_SECONDS = 600; // 10 menit (<= 600 detik)
    public const TERMINAL_STATUS_IDS = [4, 5, 6, 7];

    public const STATUS_DIBUAT_ID = 1;
    public const STATUS_PROSES_ID = 2;
    public const STATUS_PENDING_ID = 3;
    public const STATUS_SELESAI_ID = 4;
    public const STATUS_BATAL_ID = 5;
    public const STATUS_SELESAI_USER_ID = 7;
    public const STATUS_DITUGASKAN_ID = 8;

    /**
     * State machine Komplain selaras Web RSAB (`dde271b`):
     * - 1 (Dibuat)          -> 8 (Ditugaskan), 2 (Proses), 3 (Pending), 5 (Batal), 6 (Hangus), 7 (Selesai By User)
     * - 8 (Ditugaskan)      -> 2 (Proses saat teknisi klik Mulai Proses), 3 (Pending), 5 (Batal), 6 (Hangus)
     * - 2 (Proses)          -> 3 (Pending), 4 (Selesai), 5 (Batal), 6 (Hangus)
     * - 3 (Pending)         -> 2 (Proses), 4 (Selesai), 5 (Batal), 6 (Hangus)
     * - 4 (Selesai)         -> 4 (teknisi ke-2 menutup is_end=1), 2 (buka ulang)
     * - 5/6/7               -> Final
     */
    public const WORKFLOW_TRANSITIONS = [
        self::STATUS_DIBUAT_ID => [
            self::STATUS_DIBUAT_ID,
            self::STATUS_DITUGASKAN_ID,
            self::STATUS_PROSES_ID,
            self::STATUS_PENDING_ID,
            self::STATUS_BATAL_ID,
            self::STATUS_EXPIRED_ID,
            self::STATUS_SELESAI_USER_ID,
        ],
        self::STATUS_DITUGASKAN_ID => [
            self::STATUS_DITUGASKAN_ID,
            self::STATUS_PROSES_ID,
            self::STATUS_PENDING_ID,
            self::STATUS_BATAL_ID,
            self::STATUS_EXPIRED_ID,
        ],
        self::STATUS_PROSES_ID => [
            self::STATUS_PROSES_ID,
            self::STATUS_PENDING_ID,
            self::STATUS_SELESAI_ID,
            self::STATUS_BATAL_ID,
            self::STATUS_EXPIRED_ID,
        ],
        self::STATUS_PENDING_ID => [
            self::STATUS_PENDING_ID,
            self::STATUS_PROSES_ID,
            self::STATUS_SELESAI_ID,
            self::STATUS_BATAL_ID,
            self::STATUS_EXPIRED_ID,
        ],
        self::STATUS_SELESAI_ID => [
            self::STATUS_SELESAI_ID,
            self::STATUS_PROSES_ID,
        ],
        self::STATUS_BATAL_ID => [],
        self::STATUS_EXPIRED_ID => [],
        self::STATUS_SELESAI_USER_ID => [],
    ];

    public const RATING_CATEGORIES = [
        'Sangat Buruk',
        'Buruk',
        'Cukup',
        'Baik',
        'Baik Sekali',
    ];

    public const KOMPLAIN_KATEGORI = [
        'Hardware',
        'Jaringan',
        'Software',
        'Sistem Aplikasi',
    ];

    public static function rawCreatedAt($model): ?Carbon
    {
        return self::rawAttribute($model, 'created_at');
    }

    public static function rawAttribute($model, string $attribute): ?Carbon
    {
        $raw = $model->getRawOriginal($attribute);
        if (!$raw) {
            return null;
        }
        try {
            return Carbon::parse($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    public static function sessionStartAt($ticket): ?Carbon
    {
        return self::rawCreatedAt($ticket);
    }

    public static function statusLabel(int $statusId): string
    {
        return match ($statusId) {
            self::STATUS_DIBUAT_ID => 'Dibuat',
            self::STATUS_PROSES_ID => 'Proses',
            self::STATUS_PENDING_ID => 'Pending',
            self::STATUS_SELESAI_ID => 'Selesai',
            self::STATUS_BATAL_ID => 'Batal',
            self::STATUS_EXPIRED_ID => 'Hangus/Expired',
            self::STATUS_SELESAI_USER_ID => 'Selesai By User',
            self::STATUS_DITUGASKAN_ID => 'Ditugaskan',
            default => 'Dibuat',
        };
    }

    /** @return list<int> */
    public static function allowedTransitions(?int $from): array
    {
        return self::WORKFLOW_TRANSITIONS[(int) ($from ?? self::STATUS_DIBUAT_ID)] ?? [];
    }

    public static function canTransition(?int $from, ?int $to): bool
    {
        return in_array((int) $to, self::allowedTransitions($from), true);
    }

    public static function transitionError(?int $from, ?int $to): string
    {
        return sprintf(
            'Transisi status %s -> %s tidak diizinkan.',
            self::statusLabel((int) ($from ?? self::STATUS_DIBUAT_ID)),
            self::statusLabel((int) $to)
        );
    }

    /**
     * Format ulasan selaras Web RSAB (`DashboardUserController::submit_ulasan`):
     * "Baik Sekali: catatan" atau "Baik Sekali" bila tanpa catatan tambahan.
     */
    public static function formatWebUlasan(?string $kategori, ?string $catatan): string
    {
        $kat = trim((string) $kategori);
        $note = trim((string) $catatan);
        if ($kat !== '' && $note !== '') {
            return "{$kat}: {$note}";
        }
        return $kat !== '' ? $kat : $note;
    }

    /**
     * Ekstrak kategori & isi ulasan dari string kolom `ulasan` Web RSAB.
     *
     * @return array{kategori: ?string, note: ?string}
     */
    public static function parseWebUlasan(?string $rawUlasan): array
    {
        $raw = trim((string) $rawUlasan);
        if ($raw === '') {
            return ['kategori' => null, 'note' => null];
        }

        foreach (self::RATING_CATEGORIES as $cat) {
            if (strcasecmp($raw, $cat) === 0) {
                return ['kategori' => $cat, 'note' => null];
            }
            if (stripos($raw, $cat . ':') === 0) {
                $rest = trim(substr($raw, strlen($cat) + 1));
                return ['kategori' => $cat, 'note' => $rest !== '' ? $rest : null];
            }
        }

        return ['kategori' => null, 'note' => $raw];
    }

    public static function pauseSeconds($ticket): int
    {
        return 0;
    }

    public static function pausedAt($ticket): ?Carbon
    {
        return (int) ($ticket->status_id ?? 0) === self::STATUS_PENDING_ID
            ? self::rawAttribute($ticket, 'pending_at')
            : null;
    }

    /**
     * Evaluasi sesi 24 jam komplain memakai kolom resmi Web (`created_at`, `status_id`).
     * Tiket Pending (3) tidak dihanguskan.
     *
     * @return array{expires_at: ?string, remaining_seconds: int, is_expired: bool, paused_seconds: int, is_paused: bool}
     */
    public static function evaluateAndEnforceExpiration($ticket, bool $isKomplain = true, ?Carbon $now = null): array
    {
        if (!$isKomplain) {
            return [
                'expires_at' => null,
                'remaining_seconds' => 0,
                'is_expired' => false,
                'paused_seconds' => 0,
                'is_paused' => false,
            ];
        }

        $now ??= Carbon::now();
        $created = self::sessionStartAt($ticket);
        $statusId = (int) ($ticket->status_id ?? 1);
        $isPaused = $statusId === self::STATUS_PENDING_ID;

        if (!$created) {
            return [
                'expires_at' => null,
                'remaining_seconds' => 0,
                'is_expired' => $statusId === self::STATUS_EXPIRED_ID,
                'paused_seconds' => 0,
                'is_paused' => $isPaused,
            ];
        }

        $isTerminal = in_array($statusId, self::TERMINAL_STATUS_IDS, true);
        $deadline = $created->copy()->addHours(self::SESSION_HOURS);

        if (!$isTerminal && !$isPaused && $now->greaterThanOrEqualTo($deadline)) {
            DB::transaction(function () use ($ticket) {
                $ticket->update([
                    'status_id' => self::STATUS_EXPIRED_ID,
                ]);
                History_permintaan_komplain::create([
                    'permintaan_id' => $ticket->id,
                    'status_id' => self::STATUS_EXPIRED_ID,
                    'keterangan' => 'Tiket otomatis hangus karena melewati batas sesi 24 jam.',
                    'user_input' => -1,
                ]);
            });
            $statusId = self::STATUS_EXPIRED_ID;
        }

        $isExpired = $statusId === self::STATUS_EXPIRED_ID;
        $remaining = $isExpired || $isTerminal
            ? 0
            : max(0, (int) $now->diffInSeconds($deadline, false));

        return [
            'expires_at' => $deadline->toIso8601String(),
            'remaining_seconds' => $remaining,
            'is_expired' => $isExpired,
            'paused_seconds' => 0,
            'is_paused' => $isPaused,
        ];
    }

    /**
     * Daftar teknisi yang dinilai untuk sebuah komplain:
     * - Jika tiket sudah diulas dan ada teknisi dengan `assign_komplains.rating != null`,
     *   kembalikan HANYA teknisi yang memang berhak/menerima rating tersebut
     *   (teknisi yang belum update ke Selesai atau melewati jendela 10 menit tidak menerima rating).
     * - Bila belum diulas (atau data legacy tanpa rating per-assign), prioritaskan `is_end = 1`.
     *
     * @return list<array{id: int, name: string, assigned_at: ?string, is_end: int, rating: ?int}>
     */
    public static function ratingTechnicians(Permintaan_komplain $ticket): array
    {
        $records = $ticket->relationLoaded('assignRecords')
            ? $ticket->assignRecords
            : Assign_Komplain::with('user')
                ->where('permintaan_id', $ticket->id)
                ->orderBy('id', 'asc')
                ->get();

        $rated = $records->filter(fn (Assign_Komplain $rec) => $rec->rating !== null);
        if ($ticket->ulasan_at !== null && $rated->isNotEmpty()) {
            $source = $rated;
        } else {
            $ended = $records->filter(fn (Assign_Komplain $rec) => (int) ($rec->is_end ?? 0) === 1);
            $source = $ended->isNotEmpty() ? $ended : $records;
        }

        $result = [];
        $seenIds = [];
        foreach ($source as $rec) {
            $user = $rec->relationLoaded('user') ? $rec->user : User::find($rec->user_id);
            if (!$user || isset($seenIds[(int) $user->id])) {
                continue;
            }
            $seenIds[(int) $user->id] = true;
            $tsRaw = $rec->proses_at ?? $rec->created_at;
            $result[] = [
                'id' => (int) $user->id,
                'name' => MobileRoles::cleanDisplayName((string) $user->name),
                'assigned_at' => $tsRaw ? Carbon::parse($tsRaw)->toIso8601String() : null,
                'is_end' => (int) ($rec->is_end ?? 0),
                'rating' => $rec->rating === null ? null : (int) $rec->rating,
            ];
        }

        return $result;
    }

    /** @return list<string> */
    public static function roomOptions(): array
    {
        $path = public_path('assets/json/ruangan.json');
        if (!file_exists($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (!is_array($decoded)) {
            return [];
        }

        $rooms = [];
        foreach ($decoded as $entry) {
            $name = trim(is_array($entry) ? (string) ($entry['name'] ?? '') : (string) $entry);
            if ($name !== '') {
                $rooms[] = $name;
            }
        }

        return array_values(array_unique($rooms));
    }

    public static function canonicalRoom(?string $ruangan): ?string
    {
        $needle = mb_strtolower(trim((string) $ruangan));
        if ($needle === '') {
            return null;
        }

        foreach (self::roomOptions() as $room) {
            if (mb_strtolower($room) === $needle) {
                return $room;
            }
        }

        return null;
    }

    /**
     * QR stiker ruangan statis (tanpa data pelapor).
     *
     * @return array{qr_payload: string, kode: string, ruangan: string, unit_kerja: string}|null
     */
    public static function roomStickerPayload(string $ruangan, ?string $unitKerja = null): ?array
    {
        $canonical = self::canonicalRoom($ruangan);
        if ($canonical === null) {
            return null;
        }

        $unit = trim((string) ($unitKerja ?? ''));
        $data = [
            'type' => 'rsab_ruangan',
            'v' => 1,
            'ruangan' => $canonical,
            'unit_kerja' => $unit,
        ];

        return [
            'qr_payload' => json_encode($data, JSON_UNESCAPED_UNICODE),
            'kode' => strtoupper(substr(hash('sha256', mb_strtolower($canonical . '|' . $unit)), 0, 8)),
            'ruangan' => $canonical,
            'unit_kerja' => $unit,
        ];
    }

    /**
     * @return array{ruangan: string, unit_kerja: string}|null
     */
    public static function parseRoomQrPayload(string $payload): ?array
    {
        $decoded = json_decode(trim($payload), true);
        if (!is_array($decoded)) {
            return null;
        }
        if (($decoded['type'] ?? null) !== 'rsab_ruangan' || (int) ($decoded['v'] ?? 0) !== 1) {
            return null;
        }

        $ruangan = self::canonicalRoom($decoded['ruangan'] ?? null);
        if ($ruangan === null) {
            return null;
        }

        return [
            'ruangan' => $ruangan,
            'unit_kerja' => trim((string) ($decoded['unit_kerja'] ?? '')),
        ];
    }

    /**
     * @return array{teknisi_id: ?int, teknisi_name: string, generated_at: string}|null
     */
    public static function parseDutyQrPayload(string $payload): ?array
    {
        $decoded = json_decode(trim($payload), true);
        if (!is_array($decoded)) {
            return null;
        }
        if (($decoded['type'] ?? null) !== 'rsab_it_duty') {
            return null;
        }
        $officerId = isset($decoded['teknisi_id']) && $decoded['teknisi_id'] !== null
            ? (int) $decoded['teknisi_id']
            : null;
        $officerName = trim((string) ($decoded['teknisi_name'] ?? ''));
        $generatedAt = trim((string) ($decoded['generated_at'] ?? ''));
        if ($officerName === '') {
            return null;
        }

        if (isset($decoded['sig']) && $generatedAt !== '') {
            $expected = substr(
                hash_hmac('sha256', "{$officerId}|{$officerName}|{$generatedAt}", (string) config('app.key')),
                0,
                16
            );
            if (!hash_equals($expected, (string) $decoded['sig'])) {
                return null;
            }
        }

        return [
            'teknisi_id' => $officerId,
            'teknisi_name' => $officerName,
            'generated_at' => $generatedAt,
        ];
    }

    /**
     * Server yang menentukan petugas on-duty berdasarkan `users.is_on_duty` & `users.on_duty_since`.
     */
    public static function resolveOnDutyTechnician(?string $ruangan = null, ?int $preferredTechnicianId = null): ?User
    {
        $onDuty = User::where('is_teknisi', 1)
            ->where('is_active', 1)
            ->where('is_on_duty', true)
            ->orderByDesc('on_duty_since')
            ->orderBy('name')
            ->get(['id', 'name', 'username', 'email', 'is_on_duty', 'on_duty_since']);

        if ($preferredTechnicianId !== null && $preferredTechnicianId > 0) {
            $preferredOnDuty = $onDuty->firstWhere('id', $preferredTechnicianId);
            if ($preferredOnDuty !== null) {
                return $preferredOnDuty;
            }
        }

        return $onDuty->first();
    }

    /** @return array<string, mixed>|null */
    public static function serializeOnDutyOfficer(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        return [
            'id' => (int) $user->id,
            'name' => (string) $user->name,
            'email' => (string) ($user->email ?? ''),
            'ruangan' => '',
            'on_duty_since' => $user->on_duty_since?->toIso8601String(),
        ];
    }

    /**
     * QR "Saya" teknisi berbasis `users.is_on_duty` & HMAC signature.
     *
     * @return array<string, mixed>
     */
    public static function buildOnDutyQrPayload(?User $viewer = null): array
    {
        $onDuty = User::where('is_teknisi', 1)
            ->where('is_active', 1)
            ->where('is_on_duty', true)
            ->orderByDesc('on_duty_since')
            ->get(['id', 'name', 'username', 'email', 'is_on_duty', 'on_duty_since']);

        if ($viewer !== null && (int) $viewer->is_teknisi === 1 && (int) $viewer->is_active === 1) {
            $primary = User::where('id', $viewer->id)
                ->first(['id', 'name', 'username', 'email', 'is_on_duty', 'on_duty_since']);
        } else {
            $primary = self::resolveOnDutyTechnician();
        }

        if (!$primary) {
            $primary = User::where('is_teknisi', 1)
                ->where('is_active', 1)
                ->orderBy('name', 'asc')
                ->first(['id', 'name', 'username', 'email', 'is_on_duty', 'on_duty_since']);
        }

        $generatedAt = Carbon::now()->toIso8601String();
        $officerId = $primary ? (int) $primary->id : null;
        $officerName = $primary
            ? MobileRoles::cleanDisplayName((string) $primary->name)
            : 'Belum Ada Petugas On-Duty';
        $signature = substr(
            hash_hmac('sha256', "{$officerId}|{$officerName}|{$generatedAt}", (string) config('app.key')),
            0,
            16
        );

        $serializedPrimary = self::serializeOnDutyOfficer($primary);
        if ($serializedPrimary !== null && $primary !== null) {
            $serializedPrimary['is_on_duty'] = (bool) ($primary->is_on_duty ?? false);
        }

        return [
            'qr_payload' => json_encode([
                'type' => 'rsab_it_duty',
                'v' => 2,
                'teknisi_id' => $officerId,
                'teknisi_name' => $officerName,
                'generated_at' => $generatedAt,
                'sig' => $signature,
            ], JSON_UNESCAPED_UNICODE),
            'primary_officer' => $serializedPrimary,
            'on_duty_officers' => $onDuty->map(fn (User $u) => [
                'id' => (int) $u->id,
                'name' => MobileRoles::cleanDisplayName((string) $u->name),
                'email' => (string) ($u->email ?? ''),
                'ruangan' => '',
                'is_on_duty' => true,
                'on_duty_since' => $u->on_duty_since?->toIso8601String(),
            ])->values()->all(),
            'generated_at' => $generatedAt,
        ];
    }

    /**
     * Serialisasi profil user ringan berbasis kolom resmi tabel `users` Web RSAB.
     * Preferensi tambahan pelapor (unit default, tema) disimpan di SharedPreferences / Firestore.
     *
     * @return array<string, mixed>
     */
    public static function serializeUserProfile(User $user): array
    {
        $stored = MobileProfileStore::get($user);
        $completed = MobileProfileStore::isCompleted($user, $stored);

        return [
            'id' => (int) $user->id,
            'name' => MobileRoles::cleanDisplayName((string) $user->name),
            'username' => (string) $user->username,
            'email' => (string) ($user->email ?? ''),
            'jenis_pelapor' => $stored['jenis_pelapor'],
            'unit_kerja' => $stored['unit_kerja'],
            'ruangan' => $stored['ruangan'],
            'no_telepon' => $stored['no_telepon'],
            'extension' => $stored['extension'],
            'is_on_duty' => (bool) ($user->is_on_duty ?? false),
            'profile_completed' => $completed,
            'profile_completed_at' => $completed ? $stored['updated_at'] : null,
        ];
    }
}
