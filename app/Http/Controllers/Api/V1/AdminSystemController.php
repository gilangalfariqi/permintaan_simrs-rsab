<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\InteractsWithHelpdeskTickets;
use App\Http\Controllers\Controller;
use App\Http\Controllers\MonitoringSmartV1Controller;
use App\Http\Controllers\SerenicController;
use App\Models\AplikasiSimrs;
use App\Models\User;
use App\Support\MobileRoles;
use App\Support\MobileTokenManager;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class AdminSystemController extends Controller
{
    use InteractsWithHelpdeskTickets;

    public function adminMonitoringSmart(Request $request): JsonResponse
    {
        $forceFresh = $request->boolean('fresh', false);
        $cacheKey = 'mobile_api_v1_monitoring_smart';

        $resolver = function () use ($request) {
            $ctrl = app(MonitoringSmartV1Controller::class);

            $apps = [];
            try {
                $healthRes = $ctrl->cekHealthApps();
                $apps = $healthRes->getData(true) ?: [];
            } catch (\Throwable $e) {
                $apps = ['error' => $e->getMessage()];
            }

            $database = [
                'ok' => false,
                'active_total' => 0,
                'active_over_2min' => 0,
                'last_updated' => now()->format('d M Y H:i:s'),
                'data' => [],
                'error' => null,
            ];
            try {
                $dbRes = $ctrl->monitoringSmartV1($request);
                $dbData = $dbRes->getData(true);
                if (is_array($dbData)) {
                    $database = array_merge($database, $dbData);
                }
            } catch (\Throwable $e) {
                $database['error'] = $e->getMessage();
            }

            return [
                'apps' => $apps,
                'database' => $database,
            ];
        };

        if ($forceFresh) {
            Cache::forget($cacheKey);
        }

        $data = Cache::remember($cacheKey, now()->addSeconds(8), $resolver);
        $etag = '"' . md5(json_encode($data)) . '"';
        if (!$forceFresh && $request->header('If-None-Match') === $etag) {
            return response()->json(null, 304)
                ->header('ETag', $etag)
                ->header('Cache-Control', 'private, max-age=8');
        }

        return response()->json([
            'success' => true,
            'message' => 'Monitoring Smart retrieved',
            'data' => $data,
            'meta' => null,
        ])->header('ETag', $etag)
          ->header('Cache-Control', 'private, max-age=8');
    }

    public function adminMonitoringSmartCancel(Request $request): JsonResponse
    {
        $mode = (string) $request->input('mode', 'over_2min');
        $ctrl = app(MonitoringSmartV1Controller::class);

        try {
            if ($mode === 'all') {
                $res = $ctrl->cancelAllConnection($request);
            } else {
                $minSeconds = $mode === 'over_1min' ? 60 : 120;
                $req = Request::create('/api/v1/admin/monitoring-smart/cancel', 'POST', [
                    'min_seconds' => $minSeconds,
                ]);
                $res = $ctrl->cancelConnectionTwoMin($req);
            }

            $payload = $res->getData(true);
            Cache::forget('mobile_api_v1_monitoring_smart');
            return response()->json([
                'success' => (bool) ($payload['ok'] ?? true),
                'message' => 'Perintah cancel query berhasil diproses.',
                'data' => $payload,
                'meta' => null,
            ], $res->getStatusCode());
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memproses cancel query: ' . $e->getMessage(),
                'data' => null,
                'meta' => null,
            ], 502);
        }
    }

    public function adminSerenicUnsentEncounters(Request $request): JsonResponse
    {
        $today = now()->format('Y-m-d');
        $req = Request::create('/api/v1/admin/serenic/unsent-encounters', 'GET', [
            'start_date' => $request->query('start_date', $today),
            'end_date' => $request->query('end_date', $today),
            'page' => $request->query('page', 1),
            'search' => (string) $request->query('search', ''),
        ]);

        try {
            $res = app(SerenicController::class)->unsentEncounters($req);
            $payload = $res->getData(true);
            return response()->json([
                'success' => true,
                'message' => 'Unsent encounters retrieved',
                'data' => $payload['data'] ?? [],
                'meta' => [
                    'page' => $payload['page'] ?? 1,
                    'has_more' => $payload['has_more'] ?? false,
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => true,
                'message' => 'Koneksi DB Smart tidak tersedia: ' . $e->getMessage(),
                'data' => [],
                'meta' => ['page' => 1, 'has_more' => false],
            ]);
        }
    }

    public function adminSerenicSend(string $action): JsonResponse
    {
        if (!in_array($action, ['prerequisites', 'new-ecounter', 'completed-ecounter'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Action Serenic tidak valid.',
                'data' => null,
                'meta' => null,
            ], 404);
        }

        $res = app(SerenicController::class)->send($action);
        $payload = $res->getData(true);

        return response()->json([
            'success' => (bool) ($payload['success'] ?? false),
            'message' => $payload['message'] ?? 'Sinkronisasi Serenic selesai diproses.',
            'data' => $payload,
            'meta' => null,
        ], $res->getStatusCode());
    }

    public function adminUsers(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $role = strtolower(trim((string) $request->query('role', '')));
        $limit = $request->integer('limit', 0);

        $query = User::orderBy('name', 'asc');

        if ($q !== '') {
            $like = '%' . $q . '%';
            $query->where(function ($sub) use ($like) {
                $sub->where('name', 'ilike', $like)
                    ->orWhere('email', 'ilike', $like)
                    ->orWhere('username', 'ilike', $like);
            });
        }

        if ($role === 'admin') {
            $query->where('role_id', '>', 0);
        } elseif ($role === 'teknisi') {
            $query->where('is_teknisi', 1)->where(function ($sub) {
                $sub->whereNull('role_id')->orWhere('role_id', 0);
            });
        } elseif ($role === 'pelapor') {
            $query->where(function ($sub) {
                $sub->whereNull('role_id')->orWhere('role_id', 0);
            })->where(function ($sub) {
                $sub->whereNull('is_teknisi')->orWhere('is_teknisi', 0);
            });
        }

        $total = (clone $query)->count();
        $effectiveLimit = $limit > 0 ? min(500, $limit) : 200;
        $query->limit($effectiveLimit);

        $users = $query
            ->get(['id', 'name', 'username', 'email', 'role_id', 'is_teknisi', 'is_active'])
            ->map(fn ($u) => [
                'id' => $u->id,
                'name' => MobileRoles::cleanDisplayName($u->name),
                'username' => $u->username,
                'email' => $u->email,
                'role_id' => $u->role_id,
                'is_teknisi' => (int) ($u->is_teknisi ?? 0),
                'is_active' => (int) ($u->is_active ?? 0),
            ])
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Users retrieved',
            'data' => $users,
            'meta' => [
                'total' => $total,
                'returned' => $users->count(),
            ],
        ]);
    }

    public function adminAplikasi(): JsonResponse
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('aplikasi_simrs')) {
            return response()->json([
                'success' => true,
                'message' => 'Aplikasi SIMRS retrieved',
                'data' => [],
                'meta' => ['total' => 0],
            ]);
        }

        try {
            $apps = AplikasiSimrs::orderBy('nama_aplikasi', 'asc')
                ->get(['id', 'nama_aplikasi', 'url', 'keterangan', 'gambar', 'file_juknis'])
                ->map(fn ($a) => [
                    'id' => $a->id,
                    'nama_aplikasi' => $a->nama_aplikasi,
                    'url' => $a->url,
                    'keterangan' => $a->keterangan,
                    'image_url' => $a->gambar ? url('/preview-dokumen/' . $a->gambar) : null,
                    'file_juknis_url' => $a->file_juknis ? url('/preview-dokumen/' . $a->file_juknis) : null,
                ])
                ->values();
        } catch (\Throwable) {
            $apps = collect();
        }

        return response()->json([
            'success' => true,
            'message' => 'Aplikasi SIMRS retrieved',
            'data' => $apps,
            'meta' => ['total' => $apps->count()],
        ]);
    }

    public function adminListAnnouncements(): JsonResponse
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('helpdesk_announcements')) {
            return response()->json([
                'success' => true,
                'message' => 'Daftar pengumuman kosong.',
                'data' => [],
                'meta' => ['total' => 0],
            ]);
        }

        $rows = DB::table('helpdesk_announcements as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.created_by')
            ->select([
                'a.id',
                'a.title',
                'a.message',
                'a.severity',
                'a.is_active',
                'a.expires_at',
                'a.created_at',
                'u.name as author_name',
            ])
            ->orderByDesc('a.id')
            ->limit(30)
            ->get()
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'title' => (string) $r->title,
                'message' => (string) $r->message,
                'severity' => (string) $r->severity,
                'is_active' => (bool) $r->is_active,
                'author_name' => $r->author_name ?? 'Admin IT',
                'expires_at' => $r->expires_at ? Carbon::parse($r->expires_at)->toIso8601String() : null,
                'created_at' => $r->created_at ? Carbon::parse($r->created_at)->toIso8601String() : null,
            ])
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar pengumuman berhasil dimuat.',
            'data' => $rows,
            'meta' => ['total' => $rows->count()],
        ]);
    }

    public function adminCreateAnnouncement(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:160',
            'message' => 'required|string|max:1000',
            'severity' => 'sometimes|string|in:info,warning,critical',
            'duration_hours' => 'nullable|integer|min:1|max:720',
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $now = Carbon::now();
        $expiresAt = isset($validated['duration_hours'])
            ? $now->copy()->addHours((int) $validated['duration_hours'])
            : null;

        $id = DB::table('helpdesk_announcements')->insertGetId([
            'title' => trim($validated['title']),
            'message' => trim($validated['message']),
            'severity' => $validated['severity'] ?? 'warning',
            'is_active' => true,
            'created_by' => (int) $admin->id,
            'expires_at' => $expiresAt,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pengumuman gangguan berhasil dipublikasikan.',
            'data' => [
                'id' => (int) $id,
                'title' => trim($validated['title']),
                'message' => trim($validated['message']),
                'severity' => $validated['severity'] ?? 'warning',
                'is_active' => true,
                'author_name' => $admin->name,
                'expires_at' => $expiresAt?->toIso8601String(),
                'created_at' => $now->toIso8601String(),
            ],
            'meta' => null,
        ], 201);
    }

    public function adminToggleAnnouncement(int $id): JsonResponse
    {
        $row = DB::table('helpdesk_announcements')->where('id', $id)->first();
        if (!$row) {
            return response()->json([
                'success' => false,
                'message' => 'Pengumuman tidak ditemukan.',
                'data' => null,
                'meta' => null,
            ], 404);
        }

        $next = !((bool) $row->is_active);
        DB::table('helpdesk_announcements')->where('id', $id)->update([
            'is_active' => $next,
            'updated_at' => Carbon::now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => $next ? 'Pengumuman diaktifkan.' : 'Pengumuman dinonaktifkan.',
            'data' => ['id' => $id, 'is_active' => $next],
            'meta' => null,
        ]);
    }

    public function adminDeleteAnnouncement(int $id): JsonResponse
    {
        $deleted = DB::table('helpdesk_announcements')->where('id', $id)->delete();
        if (!$deleted) {
            return response()->json([
                'success' => false,
                'message' => 'Pengumuman tidak ditemukan.',
                'data' => null,
                'meta' => null,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pengumuman dihapus.',
            'data' => ['id' => $id],
            'meta' => null,
        ]);
    }

    public function adminAuditLogs(Request $request): JsonResponse
    {
        $limit = max(10, min(100, $request->integer('limit', 50)));

        $logs = DB::table('history_permintaan_komplain as h')
            ->leftJoin('permintaan_komplains as pk', 'pk.id', '=', 'h.permintaan_id')
            ->leftJoin('users as u', 'u.id', '=', 'h.user_input')
            ->select([
                'h.id',
                'h.permintaan_id',
                'h.status_id',
                'h.keterangan',
                'h.created_at',
                'pk.ticket_no',
                'pk.unit_kerja',
                'u.name as actor_name',
            ])
            ->orderByDesc('h.id')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'ticket_no' => $r->ticket_no ?? ('#' . $r->permintaan_id),
                'unit_kerja' => $r->unit_kerja ?? '-',
                'status_id' => (int) ($r->status_id ?? 1),
                'status' => $this->statusNameFromId((int) ($r->status_id ?? 1)),
                'actor_name' => $r->actor_name
                    ? MobileRoles::cleanDisplayName((string) $r->actor_name)
                    : 'Sistem',
                'keterangan' => (string) ($r->keterangan ?? ''),
                'created_at' => $r->created_at ? Carbon::parse($r->created_at)->toIso8601String() : null,
            ])
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Log audit berhasil dimuat.',
            'data' => $logs,
            'meta' => ['total' => $logs->count()],
        ]);
    }

    public function adminResetUserPassword(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'new_password' => 'required|string|min:6|max:64',
        ]);

        $target = User::find($id);
        if (!$target) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna tidak ditemukan.',
                'data' => null,
                'meta' => null,
            ], 404);
        }

        $target->password = Hash::make($validated['new_password']);
        $target->save();

        // Cabut seluruh Bearer token lama milik akun ini agar sesi lama langsung invalid
        MobileTokenManager::revokeAllForUser((int) $target->id);

        if (\Illuminate\Support\Facades\Schema::hasTable('helpdesk_audit_logs')) {
            /** @var User|null $actor */
            $actor = $request->user();
            DB::table('helpdesk_audit_logs')->insert([
                'actor_user_id' => $actor?->id,
                'actor_name' => $actor ? MobileRoles::cleanDisplayName($actor->name) : 'Admin IT',
                'action' => 'user_password_reset',
                'target_type' => 'user',
                'target_id' => (string) $target->id,
                'details' => json_encode([
                    'name' => MobileRoles::cleanDisplayName($target->name),
                    'username' => $target->username,
                ], JSON_UNESCAPED_UNICODE),
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
        }

        $cleanName = MobileRoles::cleanDisplayName($target->name);
        return response()->json([
            'success' => true,
            'message' => "Password untuk {$cleanName} berhasil direset dan sesi lama dicabut.",
            'data' => [
                'id' => (int) $target->id,
                'name' => $cleanName,
                'email' => $target->email,
            ],
            'meta' => null,
        ]);
    }

    /**
     * Toggle status Aktif / Non-Aktif user (setara Web `/admin/list_user`).
     * Jika dinonaktifkan, seluruh token aktif akun langsung dicabut.
     */
    public function adminToggleUserActive(Request $request, int $id): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = User::find($id);
        if (!$target) {
            return response()->json([
                'success' => false,
                'message' => 'User tidak ditemukan.',
                'data' => null,
                'meta' => null,
            ], 404);
        }

        if ((int) $target->id === (int) $actor->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak dapat menonaktifkan akun sendiri.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        $nextActive = ((int) ($target->is_active ?? 0)) === 1 ? 0 : 1;
        $target->update(['is_active' => $nextActive]);

        if ($nextActive === 0) {
            MobileTokenManager::revokeAllForUser((int) $target->id);
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('helpdesk_audit_logs')) {
            DB::table('helpdesk_audit_logs')->insert([
                'actor_user_id' => $actor->id,
                'actor_name' => $actor->name ?? 'Admin IT',
                'action' => $nextActive === 1 ? 'user_activated' : 'user_deactivated',
                'target_type' => 'user',
                'target_id' => (string) $target->id,
                'details' => json_encode([
                    'name' => $target->name,
                    'is_active' => $nextActive,
                ], JSON_UNESCAPED_UNICODE),
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
        }

        $statusText = $nextActive === 1 ? 'diaktifkan' : 'dinonaktifkan';
        $cleanTargetName = MobileRoles::cleanDisplayName($target->name);

        return response()->json([
            'success' => true,
            'message' => "Akun {$cleanTargetName} berhasil {$statusText}.",
            'data' => [
                'id' => (int) $target->id,
                'name' => $cleanTargetName,
                'email' => $target->email,
                'is_active' => $nextActive,
            ],
            'meta' => null,
        ]);
    }

    /**
     * CRUD Master Aplikasi SIMRS — Tambah (setara Web `/admin/aplikasi/store`,
     * mendukung upload gambar thumbnail & file juknis PDF/DOC).
     */
    public function adminStoreAplikasi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama_aplikasi' => 'required|string|max:255',
            'url' => ['required', 'string', 'max:255', 'regex:/^https?:\/\//i'],
            'keterangan' => 'nullable|string|max:2000',
            'gambar' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:5120',
            'file_juknis' => 'nullable|file|mimes:pdf,doc,docx|max:20480',
        ], [
            'url.regex' => 'URL aplikasi harus diawali http:// atau https://.',
        ]);

        $disk = $this->mobileStorageDisk();
        $gambarPath = $request->hasFile('gambar')
            ? $request->file('gambar')->store('aplikasi_images', $disk)
            : null;
        $juknisPath = $request->hasFile('file_juknis')
            ? $request->file('file_juknis')->store('aplikasi_juknis', $disk)
            : null;

        $app = AplikasiSimrs::create([
            'nama_aplikasi' => trim($validated['nama_aplikasi']),
            'url' => trim($validated['url']),
            'keterangan' => isset($validated['keterangan']) ? trim((string) $validated['keterangan']) : null,
            'gambar' => $gambarPath,
            'file_juknis' => $juknisPath,
        ]);

        return response()->json([
            'success' => true,
            'message' => "Aplikasi \"{$app->nama_aplikasi}\" berhasil ditambahkan.",
            'data' => [
                'id' => (int) $app->id,
                'nama_aplikasi' => $app->nama_aplikasi,
                'url' => $app->url,
                'keterangan' => $app->keterangan,
                'gambar' => $app->gambar,
                'image_url' => $app->gambar ? url('/api/v1/files/download?path=' . urlencode($app->gambar)) : null,
                'file_juknis' => $app->file_juknis,
                'file_juknis_url' => $app->file_juknis ? url('/api/v1/files/download?path=' . urlencode($app->file_juknis)) : null,
            ],
            'meta' => null,
        ], 201);
    }

    /**
     * CRUD Master Aplikasi SIMRS — Edit (setara Web `/admin/aplikasi/update/{id}`,
     * mendukung pembaruan gambar & file juknis).
     */
    public function adminUpdateAplikasi(Request $request, int $id): JsonResponse
    {
        $app = AplikasiSimrs::find($id);
        if (!$app) {
            return response()->json([
                'success' => false,
                'message' => 'Aplikasi tidak ditemukan.',
                'data' => null,
                'meta' => null,
            ], 404);
        }

        $validated = $request->validate([
            'nama_aplikasi' => 'required|string|max:255',
            'url' => ['required', 'string', 'max:255', 'regex:/^https?:\/\//i'],
            'keterangan' => 'nullable|string|max:2000',
            'gambar' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:5120',
            'file_juknis' => 'nullable|file|mimes:pdf,doc,docx|max:20480',
        ], [
            'url.regex' => 'URL aplikasi harus diawali http:// atau https://.',
        ]);

        $disk = $this->mobileStorageDisk();
        $payload = [
            'nama_aplikasi' => trim($validated['nama_aplikasi']),
            'url' => trim($validated['url']),
            'keterangan' => isset($validated['keterangan']) ? trim((string) $validated['keterangan']) : null,
        ];

        if ($request->hasFile('gambar')) {
            $payload['gambar'] = $request->file('gambar')->store('aplikasi_images', $disk);
        }
        if ($request->hasFile('file_juknis')) {
            $payload['file_juknis'] = $request->file('file_juknis')->store('aplikasi_juknis', $disk);
        }

        $app->update($payload);
        $fresh = $app->fresh();

        return response()->json([
            'success' => true,
            'message' => "Aplikasi \"{$fresh->nama_aplikasi}\" berhasil diperbarui.",
            'data' => [
                'id' => (int) $fresh->id,
                'nama_aplikasi' => $fresh->nama_aplikasi,
                'url' => $fresh->url,
                'keterangan' => $fresh->keterangan,
                'gambar' => $fresh->gambar,
                'image_url' => $fresh->gambar ? url('/api/v1/files/download?path=' . urlencode($fresh->gambar)) : null,
                'file_juknis' => $fresh->file_juknis,
                'file_juknis_url' => $fresh->file_juknis ? url('/api/v1/files/download?path=' . urlencode($fresh->file_juknis)) : null,
            ],
            'meta' => null,
        ]);
    }

    /**
     * CRUD Master Aplikasi SIMRS — Hapus (setara Web `/admin/aplikasi/delete/{id}`).
     */
    public function adminDeleteAplikasi(int $id): JsonResponse
    {
        $app = AplikasiSimrs::find($id);
        if (!$app) {
            return response()->json([
                'success' => false,
                'message' => 'Aplikasi tidak ditemukan.',
                'data' => null,
                'meta' => null,
            ], 404);
        }

        $name = (string) $app->nama_aplikasi;
        $app->delete();

        return response()->json([
            'success' => true,
            'message' => "Aplikasi \"{$name}\" berhasil dihapus.",
            'data' => ['id' => $id],
            'meta' => null,
        ]);
    }

    /**
     * Monitoring Serenic — Detail encounter satuan (setara Web `/admin/detail_serenic`).
     */
    public function adminSerenicDetail(Request $request): JsonResponse
    {
        try {
            $controller = app(SerenicController::class);
            $res = $controller->detail($request);
            $status = method_exists($res, 'getStatusCode') ? $res->getStatusCode() : 200;
            $payload = method_exists($res, 'getData') ? $res->getData(true) : [];

            return response()->json([
                'success' => $status < 400,
                'message' => 'Detail Serenic berhasil diambil.',
                'data' => $payload,
                'meta' => null,
            ], $status);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil detail Serenic: ' . $e->getMessage(),
                'data' => null,
                'meta' => null,
            ], 502);
        }
    }

    /**
     * Monitoring Serenic — Post encounter satuan/batch (setara Web `/admin/serenic/post-encounter`).
     */
    public function adminSerenicPostEncounter(Request $request): JsonResponse
    {
        try {
            $controller = app(SerenicController::class);
            $res = $controller->postEncounter($request);
            $status = method_exists($res, 'getStatusCode') ? $res->getStatusCode() : 200;
            $payload = method_exists($res, 'getData') ? $res->getData(true) : [];

            return response()->json([
                'success' => $status < 400 && (($payload['success'] ?? true) !== false),
                'message' => (string) ($payload['message'] ?? 'Post encounter diproses.'),
                'data' => $payload,
                'meta' => null,
            ], $status);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengirim post-encounter Serenic: ' . $e->getMessage(),
                'data' => null,
                'meta' => null,
            ], 502);
        }
    }

    /**
     * Monitoring Serenic — Update encounter satuan/batch (setara Web `/admin/serenic/update-encounter`).
     */
    public function adminSerenicUpdateEncounter(Request $request): JsonResponse
    {
        try {
            $controller = app(SerenicController::class);
            $res = $controller->postUpdateEncounter($request);
            $status = method_exists($res, 'getStatusCode') ? $res->getStatusCode() : 200;
            $payload = method_exists($res, 'getData') ? $res->getData(true) : [];

            return response()->json([
                'success' => $status < 400 && (($payload['success'] ?? true) !== false),
                'message' => (string) ($payload['message'] ?? 'Update encounter diproses.'),
                'data' => $payload,
                'meta' => null,
            ], $status);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengirim update-encounter Serenic: ' . $e->getMessage(),
                'data' => null,
                'meta' => null,
            ], 502);
        }
    }
}
