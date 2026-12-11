<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\InteractsWithHelpdeskTickets;
use App\Http\Controllers\Controller;
use App\Models\AplikasiSimrs;
use App\Models\Assign_Komplain;
use App\Models\History_permintaan;
use App\Models\History_permintaan_komplain;
use App\Models\Permintaan;
use App\Models\Permintaan_komplain;
use App\Models\Status_permintaan;
use App\Models\status_permintaan_komplain;
use App\Models\User;
use App\Support\HelpdeskNotifier;
use App\Support\HelpdeskTicketRules;
use App\Support\MobileProfileStore;
use App\Support\MobileRoles;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class TicketController extends Controller
{
    use InteractsWithHelpdeskTickets;

    public function options(): JsonResponse
    {
        $payload = Cache::remember('mobile_api_v1_options', now()->addMinutes(30), function () {
            $unitsPath = public_path('assets/json/unit_kerja.json');
            $roomsPath = public_path('assets/json/ruangan.json');

            $units = file_exists($unitsPath)
                ? json_decode((string) file_get_contents($unitsPath), true)
                : [];
            $rooms = file_exists($roomsPath)
                ? json_decode((string) file_get_contents($roomsPath), true)
                : [];

            $permintaanStatuses = $this->safeStatuses(Status_permintaan::class);
            $komplainStatuses = $this->safeStatuses(status_permintaan_komplain::class);

            $teknisi = User::where('is_teknisi', 1)
                ->where('is_active', 1)
                ->orderBy('name', 'asc')
                ->get(['id', 'name', 'email'])
                ->map(static fn (User $u) => [
                    'id' => $u->id,
                    'name' => MobileRoles::cleanDisplayName($u->name),
                    'email' => $u->email,
                ])
                ->values()
                ->toArray();

            return [
                'permintaan_types' => [
                    'Pembuatan Aplikasi Baru',
                    'Pengembangan Aplikasi',
                    'Permintaan Data',
                ],
                'komplain_types' => [
                    'Hardware',
                    'Jaringan',
                    'Software',
                    'Sistem Aplikasi',
                ],
                'units' => $units ?: [],
                'rooms' => $rooms ?: [],
                'permintaan_statuses' => $permintaanStatuses,
                'komplain_statuses' => $komplainStatuses,
                'teknisi' => $teknisi,
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Form options retrieved',
            'data' => $payload,
            'meta' => null,
        ]);
    }

    public function dashboard(Request $request): JsonResponse
    {
        $start = $request->query('tanggal_awal');
        $end = $request->query('tanggal_akhir');
        /** @var User|null $viewer */
        $viewer = $request->user();
        $isStaff = MobileRoles::isStaff($viewer);

        $permQuery = Permintaan::with('status');
        $kompQuery = Permintaan_komplain::with(['teknisi']);

        $todayPermQuery = Permintaan::query();
        $todayKompQuery = Permintaan_komplain::query();

        // Poin 3: Pelapor non-staf hanya boleh melihat ringkasan & tiket miliknya sendiri.
        if (!$isStaff && $viewer !== null) {
            $identityNames = MobileProfileStore::identityNamesForUser($viewer);
            $emailLower = mb_strtolower(trim((string) ($viewer->email ?? '')));
            $placeholders = implode(', ', array_fill(0, count($identityNames), '?'));

            $scopePermintaan = static function ($q) use ($identityNames, $placeholders, $emailLower) {
                $q->where(function ($sub) use ($identityNames, $placeholders, $emailLower) {
                    if ($identityNames !== []) {
                        $sub->whereRaw("LOWER(TRIM(pic)) IN ({$placeholders})", $identityNames);
                    }
                    if ($emailLower !== '') {
                        $sub->orWhereRaw('LOWER(TRIM(email)) = ?', [$emailLower]);
                    }
                });
            };
            $scopeKomplain = static function ($q) use ($identityNames, $placeholders) {
                if ($identityNames === []) {
                    $q->whereRaw('1 = 0');
                    return;
                }
                $q->whereRaw("LOWER(TRIM(pic)) IN ({$placeholders})", $identityNames);
            };

            $scopePermintaan($permQuery);
            $scopePermintaan($todayPermQuery);
            $scopeKomplain($kompQuery);
            $scopeKomplain($todayKompQuery);
        }

        if ($start) {
            $permQuery->whereDate('created_at', '>=', $start);
            $kompQuery->whereDate('created_at', '>=', $start);
        }
        if ($end) {
            $permQuery->whereDate('created_at', '<=', $end);
            $kompQuery->whereDate('created_at', '<=', $end);
        }

        $today = Carbon::today();
        $komplainByStatus = (clone $kompQuery)
            ->select('status_id', DB::raw('COUNT(*) as total'))
            ->groupBy('status_id')
            ->pluck('total', 'status_id');

        $latestPermintaanModels = (clone $permQuery)
            ->orderBy('id', 'desc')
            ->limit(10)
            ->get();

        // Poin 7: Hindari N+1 query — ambil seluruh handler user_input dalam 1 query batch.
        $permIds = $latestPermintaanModels->pluck('id')->all();
        $handlersByPermId = [];
        if ($permIds !== []) {
            $historyRows = History_permintaan::whereIn('permintaan_id', $permIds)
                ->where('user_input', '>', 0)
                ->select(['permintaan_id', 'user_input'])
                ->distinct()
                ->get();
            foreach ($historyRows as $hr) {
                $handlersByPermId[(int) $hr->permintaan_id][] = (int) $hr->user_input;
            }
        }

        $latestPermintaans = $latestPermintaanModels
            ->map(function ($p) use ($handlersByPermId) {
                $exp = HelpdeskTicketRules::evaluateAndEnforceExpiration($p, false);
                $handlerIds = array_values(array_unique($handlersByPermId[(int) $p->id] ?? []));
                return [
                    'id' => $p->id,
                    'ticket_no' => $p->ticket_no,
                    'unit_kerja' => $p->unit_kerja,
                    'permintaan' => $p->permintaan,
                    'pic' => MobileRoles::cleanDisplayName($p->pic),
                    'keterangan' => $p->keterangan,
                    'status_id' => (int) $p->status_id,
                    'status' => $p->status?->status ?? $this->permintaanStatusNameFromId($p->status_id ? (int) $p->status_id : null),
                    'handled_by_user_ids' => $handlerIds,
                    'created_at' => $p->created_at,
                    'expires_at' => $exp['expires_at'],
                    'remaining_seconds' => $exp['remaining_seconds'],
                    'is_expired' => $exp['is_expired'],
                ];
            })
            ->values();

        $latestKomplains = (clone $kompQuery)
            ->with(['assignRecords.user'])
            ->orderBy('id', 'desc')
            ->limit(10)
            ->get()
            ->map(fn ($k) => $this->serializeKomplain($k, $viewer))
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Dashboard retrieved',
            'data' => [
                'summary' => [
                    'permintaan_total' => (clone $permQuery)->count(),
                    'permintaan_today' => $todayPermQuery->whereDate('created_at', $today)->count(),
                    'komplain_total' => (clone $kompQuery)->count(),
                    'komplain_today' => $todayKompQuery->whereDate('created_at', $today)->count(),
                    'komplain_by_status' => $komplainByStatus,
                ],
                'latest_permintaans' => $latestPermintaans,
                'latest_komplains' => $latestKomplains,
            ],
            'meta' => null,
        ]);
    }

    public function activeAnnouncements(): JsonResponse
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('helpdesk_announcements')) {
            return response()->json([
                'success' => true,
                'message' => 'Tidak ada pengumuman aktif.',
                'data' => [],
                'meta' => ['total' => 0],
            ]);
        }

        $now = Carbon::now();
        $rows = DB::table('helpdesk_announcements')
            ->where('is_active', true)
            ->where(function ($q) use ($now) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
            })
            ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'warning' THEN 2 ELSE 3 END")
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'title' => (string) $r->title,
                'message' => (string) $r->message,
                'severity' => (string) $r->severity,
                'is_active' => (bool) $r->is_active,
                'expires_at' => $r->expires_at ? Carbon::parse($r->expires_at)->toIso8601String() : null,
                'created_at' => $r->created_at ? Carbon::parse($r->created_at)->toIso8601String() : null,
            ])
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Pengumuman aktif berhasil dimuat.',
            'data' => $rows,
            'meta' => ['total' => $rows->count()],
        ]);
    }

    /**
     * Katalog Aplikasi SIMRS RSAB untuk seluruh user terautentikasi (setara Web `/list-aplikasi`).
     */
    public function publicAplikasi(Request $request): JsonResponse
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('aplikasi_simrs')) {
            return response()->json([
                'success' => true,
                'message' => 'Daftar aplikasi SIMRS berhasil dimuat.',
                'data' => [],
                'meta' => ['total' => 0],
            ]);
        }

        $search = trim((string) $request->query('search', ''));
        $query = AplikasiSimrs::query()->orderBy('nama_aplikasi');
        if ($search !== '') {
            $query->where('nama_aplikasi', 'ilike', '%' . $search . '%');
        }
        $rows = $query->limit(100)->get()->map(fn ($item) => [
            'id' => (int) $item->id,
            'nama_aplikasi' => (string) $item->nama_aplikasi,
            'url' => (string) ($item->url ?? ''),
            'keterangan' => (string) ($item->keterangan ?? ''),
            'file_juknis' => $item->file_juknis,
            'file_juknis_url' => $item->file_juknis ? url('/preview-dokumen/' . $item->file_juknis) : null,
        ])->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar aplikasi SIMRS berhasil dimuat.',
            'data' => $rows,
            'meta' => ['total' => $rows->count()],
        ]);
    }

    public function storePermintaan(Request $request): JsonResponse
    {
        $request->validate([
            'unit_kerja' => 'required|string',
            'permintaan' => 'required|string',
            'pic' => 'required|string',
            'email' => 'required|email',
            'no_telpon' => 'required|string',
            'keterangan' => 'required|string',
            'file_upload' => 'nullable|array|max:10',
            'file_upload.*' => 'file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        try {
            DB::beginTransaction();

            $disk = $this->mobileStorageDisk();
            $savedFiles = [];
            if ($request->hasFile('file_upload')) {
                foreach ($request->file('file_upload') as $uploadedFile) {
                    if ($uploadedFile && $uploadedFile->isValid()) {
                        $savedFiles[] = $uploadedFile->store('permintaan_files', $disk);
                    }
                }
            }

            $last = Permintaan::lockForUpdate()->orderBy('id', 'desc')->first();
            $kodeHuruf = match ($request->input('permintaan')) {
                'Pembuatan Aplikasi Baru' => 'A',
                'Pengembangan Aplikasi' => 'R',
                default => 'D',
            };

            if (!$last || empty($last->ticket_no)) {
                $kode = $kodeHuruf . '00000001';
            } else {
                $num = (int) substr((string) $last->ticket_no, 1);
                $kode = $kodeHuruf . str_pad((string) ($num + 1), 8, '0', STR_PAD_LEFT);
            }

            $unitKerja = $request->input('unit_kerja') === 'Lainnya'
                ? (string) $request->input('unit_kerja_lainnya', 'Lainnya')
                : (string) $request->input('unit_kerja');

            $insert = Permintaan::create([
                'unit_kerja' => $unitKerja,
                'permintaan' => $request->input('permintaan'),
                'pic' => $request->input('pic'),
                'email' => $request->input('email'),
                'no_telpon' => $request->input('no_telpon'),
                'keterangan' => $request->input('keterangan'),
                'file_dukung' => json_encode($savedFiles),
                'status_id' => 1,
                'ticket_no' => $kode,
            ]);

            $history = History_permintaan::create([
                'permintaan_id' => $insert->id,
                'status_id' => 1,
                'is_send_email' => 0,
                'keterangan' => $request->input('keterangan'),
                'file' => json_encode($savedFiles),
                'user_input' => -1,
            ]);

            DB::commit();

            $mailResult = $this->sendPermintaanStatusEmail($history, $insert, 'Open');

            HelpdeskNotifier::notifyAdmins(
                'ticket_created',
                "Permintaan IT Baru #{$kode}",
                "{$insert->unit_kerja} mengajukan {$insert->permintaan}.",
                $kode,
                'Permintaan',
                ['unit_kerja' => $insert->unit_kerja],
                $request->user()?->id
            );

            return response()->json([
                'success' => true,
                'message' => 'Permintaan berhasil dikirim.',
                'data' => [
                    'id' => $insert->id,
                    'ticket_no' => $kode,
                    'email_sent' => $mailResult['email_sent'],
                ],
                'meta' => null,
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            return $this->serverErrorResponse('Gagal menyimpan permintaan', $e);
        }
    }

    public function getPermintaanStatus(Request $request, string $ticketNo): JsonResponse
    {
        $detail = Permintaan::with('status')
            ->where('ticket_no', $ticketNo)
            ->first();

        /** @var User $viewer */
        $viewer = $request->user();
        if ($detail && !$this->isPermintaanOwnedByViewer($detail, $viewer)) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Detail tiket hanya dapat dilihat oleh pemilik atau petugas IT.',
                'data' => null,
                'meta' => null,
            ], 403);
        }

        if (!$detail) {
            return response()->json([
                'success' => false,
                'message' => 'Tiket permintaan tidak ditemukan.',
                'data' => null,
                'meta' => null,
            ], 404);
        }

        $exp = HelpdeskTicketRules::evaluateAndEnforceExpiration($detail, false);

        $history = History_permintaan::where('permintaan_id', $detail->id)
            ->orderBy('id', 'desc')
            ->get()
            ->map(function ($row) {
                $arr = $row->toArray();
                $arr['status'] = $this->permintaanStatusNameFromId(
                    isset($arr['status_id']) ? (int) $arr['status_id'] : null
                );
                $arr['file_urls'] = $this->serializeAttachmentList($row->file);
                return $arr;
            })
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'message' => 'Detail permintaan ditemukan',
            'data' => [
                'detail' => [
                    'id' => $detail->id,
                    'ticket_no' => $detail->ticket_no,
                    'unit_kerja' => $detail->unit_kerja,
                    'permintaan' => $detail->permintaan,
                    'pic' => $detail->pic,
                    'email' => $detail->email,
                    'no_telpon' => $detail->no_telpon,
                    'keterangan' => $detail->keterangan,
                    'tanggal_estimasi' => $detail->tanggal_estimasi,
                    'status_id' => $detail->status_id,
                    'status' => $detail->status?->status
                        ?? $this->permintaanStatusNameFromId($detail->status_id ? (int) $detail->status_id : null),
                    'file_dukung_urls' => $this->serializeAttachmentList($detail->file_dukung),
                    'created_at' => $detail->created_at,
                    'expires_at' => $exp['expires_at'],
                    'remaining_seconds' => $exp['remaining_seconds'],
                    'is_expired' => $exp['is_expired'],
                ],
                'history' => $history,
            ],
            'meta' => null,
        ]);
    }

    /**
     * Unduh / preview aman lampiran file Permintaan & Juknis Aplikasi SIMRS.
     * - Whitelist prefix direktori yang diizinkan.
     * - Untuk lampiran tiket (`permintaan_files/`, `permintaan_results/`),
     *   hanya pemilik tiket atau staf IT yang diizinkan mengunduh (mencegah IDOR).
     */
    public function downloadAttachment(Request $request)
    {
        $path = trim((string) $request->query('path', ''));
        $normalized = str_replace('\\', '/', $path);
        if (
            $normalized === ''
            || str_contains($normalized, "\0")
            || str_contains($normalized, '..')
            || str_starts_with($normalized, '/')
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Path lampiran tidak valid.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        $publicPrefixes = ['aplikasi_images/', 'aplikasi_juknis/'];
        $ticketPrefixes = ['permintaan_files/', 'permintaan_results/'];

        $isPublicAsset = false;
        foreach ($publicPrefixes as $prefix) {
            if (str_starts_with($normalized, $prefix)) {
                $isPublicAsset = true;
                break;
            }
        }

        $isTicketAttachment = false;
        foreach ($ticketPrefixes as $prefix) {
            if (str_starts_with($normalized, $prefix)) {
                $isTicketAttachment = true;
                break;
            }
        }

        if (!$isPublicAsset && !$isTicketAttachment) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Direktori file tidak diizinkan.',
                'data' => null,
                'meta' => null,
            ], 403);
        }

        /** @var User|null $viewer */
        $viewer = $request->user();
        if ($isTicketAttachment && ($viewer === null || !MobileRoles::isStaff($viewer))) {
            $authorized = false;
            if ($viewer !== null) {
                $baseNeedle = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], basename($normalized));
                $matchesPath = function (mixed $rawFiles) use ($normalized): bool {
                    foreach ($this->serializeAttachmentList($rawFiles) as $entry) {
                        if (str_replace('\\', '/', $entry['path']) === $normalized) {
                            return true;
                        }
                    }
                    return false;
                };

                $permintaans = Permintaan::where('file_dukung', 'like', "%{$baseNeedle}%")->get();
                foreach ($permintaans as $p) {
                    if ($matchesPath($p->file_dukung) && $this->isPermintaanOwnedByViewer($p, $viewer)) {
                        $authorized = true;
                        break;
                    }
                }
                if (!$authorized) {
                    $histRows = History_permintaan::where('file', 'like', "%{$baseNeedle}%")->get();
                    $histPermIds = [];
                    foreach ($histRows as $hr) {
                        if ($matchesPath($hr->file)) {
                            $histPermIds[] = (int) $hr->permintaan_id;
                        }
                    }
                    $histPermIds = array_values(array_unique($histPermIds));
                    if ($histPermIds !== []) {
                        foreach (Permintaan::whereIn('id', $histPermIds)->get() as $p) {
                            if ($this->isPermintaanOwnedByViewer($p, $viewer)) {
                                $authorized = true;
                                break;
                            }
                        }
                    }
                }
            }

            if (!$authorized) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak. Anda tidak memiliki izin mengunduh lampiran tiket ini.',
                    'data' => null,
                    'meta' => null,
                ], 403);
            }
        }

        $disks = array_values(array_unique([$this->mobileStorageDisk(), 'public']));
        foreach ($disks as $disk) {
            try {
                if (Storage::disk($disk)->exists($normalized)) {
                    return Storage::disk($disk)->download($normalized, basename($normalized));
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return response()->json([
            'success' => false,
            'message' => 'File lampiran tidak ditemukan.',
            'data' => null,
            'meta' => null,
        ], 404);
    }

    public function listKomplain(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 15), 1), 50);
        $query = Permintaan_komplain::with(['teknisi', 'assignRecords.user'])
            ->orderBy('id', 'desc');

        /** @var User $viewer */
        $viewer = $request->user();
        if (!MobileRoles::isStaff($viewer)) {
            $identityNames = MobileProfileStore::identityNamesForUser($viewer);
            if ($identityNames === []) {
                $query->whereRaw('1 = 0');
            } else {
                $placeholders = implode(', ', array_fill(0, count($identityNames), '?'));
                $query->whereRaw("LOWER(TRIM(pic)) IN ({$placeholders})", $identityNames);
            }
        }

        // Tab mobile & Web RSAB:
        // - open: tiket baru (Dibuat) yang belum di-assign (semua staf melihat)
        // - ditugaskan / proses: tiket berjalan tampil untuk semua staf agar teknisi lain bisa join
        // - histori: hanya tiket selesai/batal/hangus yang pernah dikerjakan akun yang login
        $tab = strtolower(trim((string) $request->query('tab', '')));
        if ($tab === 'open') {
            $query->where('status_id', HelpdeskTicketRules::STATUS_DIBUAT_ID);
        } elseif ($tab === 'ditugaskan') {
            $query->where(function ($sub) use ($viewer) {
                $sub->where('status_id', HelpdeskTicketRules::STATUS_DITUGASKAN_ID)
                    ->orWhere(function ($q) use ($viewer) {
                        $q->where('status_id', HelpdeskTicketRules::STATUS_PROSES_ID)
                            ->whereHas('assignRecords', function ($assign) use ($viewer) {
                                $assign->where('user_id', $viewer->id)->whereNull('proses_at');
                            });
                    });
            });
        } elseif ($tab === 'proses') {
            $query->where(function ($sub) use ($viewer) {
                $sub->whereIn('status_id', [
                    HelpdeskTicketRules::STATUS_PROSES_ID,
                    HelpdeskTicketRules::STATUS_PENDING_ID,
                ])->orWhere(function ($q) use ($viewer) {
                    $q->where('status_id', HelpdeskTicketRules::STATUS_SELESAI_ID)
                        ->whereHas('assignRecords', function ($assign) use ($viewer) {
                            $assign->where('user_id', $viewer->id)
                                ->where('is_end', 0);
                        })
                        ->where(function ($activeV4) {
                            // Selaras InteractsWithHelpdeskTickets::serializeKomplain:
                            // Tampilkan di tab Proses jika belum diulas ATAU ada teknisi
                            // pada tiket ini yang sudah masuk siklus v4 (is_end=1 / proses_at!=null).
                            $activeV4->whereNull('ulasan_at')
                                ->orWhereHas('assignRecords', function ($anyAssign) {
                                    $anyAssign->where('is_end', 1)
                                        ->orWhereNotNull('proses_at');
                                });
                        });
                });
            });
        } elseif ($tab === 'histori') {
            $query->whereHas('assignRecords', function ($assign) use ($viewer) {
                $assign->where('user_id', $viewer->id);
            })->where(function ($sub) use ($viewer) {
                $sub->whereIn('status_id', [
                    HelpdeskTicketRules::STATUS_BATAL_ID,
                    HelpdeskTicketRules::STATUS_EXPIRED_ID,
                    HelpdeskTicketRules::STATUS_SELESAI_USER_ID,
                ])->orWhere(function ($q) use ($viewer) {
                    $q->where('status_id', HelpdeskTicketRules::STATUS_SELESAI_ID)
                        ->where(function ($done) use ($viewer) {
                            $done->whereHas('assignRecords', function ($assign) use ($viewer) {
                                $assign->where('user_id', $viewer->id)->where('is_end', 1);
                            })->orWhere(function ($legacy) {
                                // Hanya data legacy pre-v4 yang belum pernah punya is_end=1/proses_at
                                $legacy->whereNotNull('ulasan_at')
                                    ->whereDoesntHave('assignRecords', function ($anyAssign) {
                                        $anyAssign->where('is_end', 1)
                                            ->orWhereNotNull('proses_at');
                                    });
                            });
                        });
                });
            });
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('ticket_no', 'ilike', "%{$search}%")
                    ->orWhere('unit_kerja', 'ilike', "%{$search}%")
                    ->orWhere('pic', 'ilike', "%{$search}%")
                    ->orWhere('kerusakan', 'ilike', "%{$search}%")
                    ->orWhere('keterangan', 'ilike', "%{$search}%");
            });
        }
        if ($statusId = $request->query('status_id')) {
            $query->where('status_id', $statusId);
        }
        if ($kategori = trim((string) $request->query('kategori', ''))) {
            $query->where('permintaan', $kategori);
        }
        if ($unitKerja = $request->query('unit_kerja')) {
            $query->where('unit_kerja', $unitKerja);
        }
        if ($start = $request->query('tanggal_awal')) {
            $query->whereDate('created_at', '>=', $start);
        }
        if ($end = $request->query('tanggal_akhir')) {
            $query->whereDate('created_at', '<=', $end);
        }

        $paginator = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Komplain retrieved',
            'data' => collect($paginator->items())
                ->map(fn ($k) => $this->serializeKomplain($k, $viewer))
                ->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function storeKomplain(Request $request): JsonResponse
    {
        $request->validate([
            'permintaan' => 'required|string',
            'no_telepon' => 'required|string',
            'kerusakan' => 'required|string',
            'keterangan' => 'required|string',
            'ruangan' => 'nullable|string|max:150',
            'qr_payload' => 'nullable|string|max:2000',
        ]);

        try {
            DB::beginTransaction();

            $last = Permintaan_komplain::lockForUpdate()->orderBy('id', 'desc')->first();
            $permintaan = (string) $request->input('permintaan');
            $kodeHuruf = match ($permintaan) {
                'Hardware' => 'A',
                'Jaringan' => 'R',
                default => 'D',
            };

            if (!$last || empty($last->ticket_no)) {
                $kode = $kodeHuruf . '00000001';
            } else {
                $num = (int) substr((string) $last->ticket_no, 1);
                $kode = $kodeHuruf . str_pad((string) ($num + 1), 8, '0', STR_PAD_LEFT);
            }

            $jenis = $request->input('jenis_pelapor', 'internal');
            $unitKerja = $jenis === 'external'
                ? (string) $request->input('lokasi_external', '-')
                : (string) $request->input('unit_kerja_internal', $request->input('unit_kerja', '-'));
            if (strcasecmp(trim($unitKerja), 'Lainnya') === 0) {
                $lainnya = trim((string) $request->input('unit_kerja_lainnya', ''));
                if ($lainnya !== '') {
                    $unitKerja = $lainnya;
                }
            }
            $defaultPic = $request->user()?->name ?? '-';
            $pic = $jenis === 'external'
                ? trim((string) $request->input('pic_eksternal', ''))
                : trim((string) $request->input('pic_internal', $request->input('pic', '')));
            if ($pic === '') {
                $pic = $defaultPic;
            }

            $insert = Permintaan_komplain::create([
                'unit_kerja' => $unitKerja,
                'permintaan' => $permintaan,
                'pic' => $pic,
                'no_telepon' => str_replace('-', '', (string) $request->input('no_telepon')),
                'extension' => $request->input('extension'),
                'kerusakan' => $request->input('kerusakan'),
                'keterangan' => $request->input('keterangan'),
                'status_id' => 1,
                'ticket_no' => $kode,
            ]);

            History_permintaan_komplain::create([
                'permintaan_id' => $insert->id,
                'status_id' => 1,
                'keterangan' => $request->input('keterangan'),
                'user_input' => -1,
            ]);

            $officer = null;
            $qrFallbackReason = null;
            $rawQr = trim((string) $request->input('qr_payload', ''));
            if ($rawQr !== '') {
                $parsedDuty = HelpdeskTicketRules::parseDutyQrPayload($rawQr);
                if ($parsedDuty !== null && $parsedDuty['teknisi_id']) {
                    $candidate = User::where('id', $parsedDuty['teknisi_id'])
                        ->where('is_teknisi', 1)
                        ->where('is_active', 1)
                        ->first(['id', 'name', 'username', 'email', 'is_on_duty', 'on_duty_since']);
                    if ($candidate && $candidate->is_on_duty) {
                        $officer = $candidate;
                    } elseif ($candidate && !$candidate->is_on_duty) {
                        $qrFallbackReason = "Petugas {$candidate->name} sedang Off-Duty, tiket dialihkan ke antrean IT.";
                    }
                }
            }
            if ($officer) {
                $now = Carbon::now();
                Assign_Komplain::create([
                    'permintaan_id' => $insert->id,
                    'user_id' => $officer->id,
                    'status' => 1,
                    'proses_at' => $now,
                    'is_end' => 0,
                ]);
                $insert->update([
                    'status_id' => HelpdeskTicketRules::STATUS_PROSES_ID,
                    'proses_at' => $now,
                    'keterangan_proses' => "Tiket ditugaskan otomatis via QR Petugas ({$officer->name}).",
                ]);
                History_permintaan_komplain::create([
                    'permintaan_id' => $insert->id,
                    'status_id' => HelpdeskTicketRules::STATUS_PROSES_ID,
                    'keterangan' => "Tiket ditugaskan otomatis via QR Petugas ({$officer->name}).",
                    'user_input' => $officer->id,
                ]);
            }

            DB::commit();

            if ($officer) {
                HelpdeskNotifier::notifyUsers(
                    [$officer->id],
                    'ticket_assigned',
                    "Tugas Baru via QR #{$kode}",
                    "{$insert->unit_kerja}: {$insert->kerusakan}",
                    $kode,
                    'Komplain',
                    ['unit_kerja' => $insert->unit_kerja, 'via_qr' => true],
                    $request->user()?->id
                );
            } else {
                HelpdeskNotifier::notifyActiveTechniciansAndAdmins(
                    'ticket_created',
                    "Komplain Baru #{$kode}",
                    "{$insert->unit_kerja}: {$insert->kerusakan}",
                    $kode,
                    'Komplain',
                    ['unit_kerja' => $insert->unit_kerja],
                    $request->user()?->id
                );
            }

            return response()->json([
                'success' => true,
                'message' => $qrFallbackReason
                    ? "Komplain berhasil dikirim. {$qrFallbackReason}"
                    : 'Komplain berhasil dikirim.',
                'data' => [
                    'id' => $insert->id,
                    'ticket_no' => $kode,
                    'assigned_officer' => $officer ? MobileRoles::cleanDisplayName($officer->name) : null,
                    'qr_fallback_reason' => $qrFallbackReason,
                ],
                'meta' => null,
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            return $this->serverErrorResponse('Gagal menyimpan komplain', $e);
        }
    }

    public function getKomplainStatus(Request $request, string $ticketNo): JsonResponse
    {
        $detail = Permintaan_komplain::with(['teknisi', 'assignRecords.user'])
            ->where('ticket_no', $ticketNo)
            ->first();

        /** @var User $viewer */
        $viewer = $request->user();
        if ($detail && !$this->isKomplainOwnedByViewer($detail, $viewer)) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Detail tiket hanya dapat dilihat oleh pemilik atau petugas IT.',
                'data' => null,
                'meta' => null,
            ], 403);
        }

        if (!$detail) {
            return response()->json([
                'success' => false,
                'message' => 'Tiket komplain tidak ditemukan.',
                'data' => null,
                'meta' => null,
            ], 404);
        }

        $serialized = $this->serializeKomplain($detail, $viewer);

        $history = History_permintaan_komplain::with('user:id,name')
            ->where('permintaan_id', $detail->id)
            ->orderBy('id', 'desc')
            ->get()
            ->map(function ($row) {
                $arr = $row->toArray();
                $arr['status'] = $this->statusNameFromId(
                    isset($arr['status_id']) ? (int) $arr['status_id'] : null
                );
                $arr['user_name'] = $row->user?->name
                    ? MobileRoles::cleanDisplayName($row->user->name)
                    : ((int) ($row->user_input ?? -1) === -1 ? 'Sistem' : 'Admin IT');
                return $arr;
            })
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'message' => 'Detail komplain ditemukan',
            'data' => [
                'detail' => $serialized,
                'history' => $history,
            ],
            'meta' => null,
        ]);
    }

    public function submitUlasan(Request $request, string $ticketNo): JsonResponse
    {
        $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'ulasan_kategori' => 'required_without:ulasan_kategoris|nullable|string|max:255',
            'ulasan_kategoris' => 'required_without:ulasan_kategori|nullable|array|min:1',
            'ulasan_kategoris.*' => 'string|max:60',
            'ulasan' => 'nullable|string|max:1000',
        ]);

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

        /** @var User $pelapor */
        $pelapor = $request->user();
        if (!$pelapor || !$this->isKomplainOwnedByViewer($ticket, $pelapor)) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Ulasan hanya dapat diberikan oleh pemilik tiket.',
                'data' => null,
                'meta' => null,
            ], 403);
        }

        if ($ticket->ulasan_at !== null) {
            return response()->json([
                'success' => false,
                'message' => 'Ulasan untuk tiket ini sudah pernah dikirim.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        // Selaras Web RSAB (`DashboardUserController::submit_ulasan` di `dde271b`):
        // ulasan diberikan saat tiket berstatus Selesai (4) dan belum diulas.
        if ((int) $ticket->status_id !== HelpdeskTicketRules::STATUS_SELESAI_ID) {
            return response()->json([
                'success' => false,
                'message' => 'Tiket belum selesai ditindaklanjuti sehingga belum dapat diberi ulasan.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        $rawList = $request->input('ulasan_kategoris');
        if (is_array($rawList) && count($rawList) > 0) {
            $kategori = implode(', ', array_values(array_unique(array_filter(
                array_map(fn ($v) => trim((string) $v), $rawList),
                fn ($v) => $v !== ''
            ))));
        } else {
            $kategori = trim((string) $request->input('ulasan_kategori', ''));
        }
        $kategori = mb_substr($kategori, 0, 255);
        $ulasanNote = trim((string) $request->input('ulasan', ''));
        $formattedUlasan = HelpdeskTicketRules::formatWebUlasan($kategori, $ulasanNote);
        $ratingVal = $request->integer('rating');
        $now = Carbon::now();

        try {
            DB::beginTransaction();

            $ticket->update([
                'rating' => $ratingVal,
                'ulasan' => $formattedUlasan,
                'ulasan_at' => $now,
            ]);

            // Selaras Web RSAB (`dde271b`): salin ulasan ke semua teknisi dengan is_end = 1
            Assign_Komplain::where('permintaan_id', $ticket->id)
                ->where('is_end', 1)
                ->update([
                    'rating' => $ratingVal,
                    'ulasan' => $formattedUlasan,
                    'ulasan_at' => $now,
                ]);

            History_permintaan_komplain::create([
                'permintaan_id' => $ticket->id,
                'status_id' => HelpdeskTicketRules::STATUS_SELESAI_ID,
                'keterangan' => "Pelapor memberikan ulasan ({$ratingVal}/5, {$kategori}).",
                'user_input' => (int) $pelapor->id,
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            return $this->serverErrorResponse('Gagal menyimpan ulasan', $e);
        }

        $ticket->load(['teknisi', 'assignRecords.user']);

        $ratedTechIds = $ticket->assignRecords
            ->filter(fn (Assign_Komplain $rec) => (int) ($rec->is_end ?? 0) === 1)
            ->pluck('user_id')
            ->map(static fn ($id) => (int) $id)
            ->all();
        if ($ratedTechIds === []) {
            $ratedTechIds = $ticket->assignRecords->pluck('user_id')->map(static fn ($id) => (int) $id)->all();
        }
        $ratingBody = "Pelapor {$ticket->pic} memberi rating {$ratingVal}/5 ({$kategori}).";
        HelpdeskNotifier::notifyUsers(
            $ratedTechIds,
            'ticket_rated',
            "Rating Baru #{$ticket->ticket_no} ({$ratingVal}/5)",
            $ratingBody,
            (string) $ticket->ticket_no,
            'Komplain',
            ['rating' => $ratingVal, 'kategori' => $kategori],
            (int) $pelapor->id
        );
        HelpdeskNotifier::notifyAdmins(
            'ticket_rated',
            "Rating Baru #{$ticket->ticket_no} ({$ratingVal}/5)",
            $ratingBody,
            (string) $ticket->ticket_no,
            'Komplain',
            ['rating' => $ratingVal, 'kategori' => $kategori],
            (int) $pelapor->id
        );

        return response()->json([
            'success' => true,
            'message' => 'Terima kasih, ulasan berhasil disimpan dan tiket dinyatakan Selesai.',
            'data' => $this->serializeKomplain($ticket, $pelapor),
            'meta' => null,
        ]);
    }

    /**
     * Selaras Web RSAB (`AdminPermintaanController::update_user`):
     * User dapat menyelesaikan sendiri komplain berstatus Dibuat (1) dengan
     * verifikasi 4 digit terakhir nomor telepon -> status menjadi 7 (Selesai).
     */
    public function userCompleteKomplain(Request $request, string $ticketNo): JsonResponse
    {
        $validated = $request->validate([
            'validasi_nohp' => 'required|digits:4',
            'keterangan_selesai' => 'required|string|min:3|max:1000',
        ], [
            'validasi_nohp.required' => '4 digit terakhir nomor telepon wajib diisi.',
            'validasi_nohp.digits' => '4 digit terakhir nomor telepon harus 4 angka.',
            'keterangan_selesai.required' => 'Keterangan selesai wajib diisi.',
        ]);

        /** @var User $pelapor */
        $pelapor = $request->user();
        $ticket = Permintaan_komplain::with(['teknisi', 'assignRecords.user'])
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

        if (!$this->isKomplainOwnedByViewer($ticket, $pelapor)) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Hanya pemilik tiket yang dapat menyelesaikan komplain ini.',
                'data' => null,
                'meta' => null,
            ], 403);
        }

        $exp = HelpdeskTicketRules::evaluateAndEnforceExpiration($ticket, true);
        if ($exp['is_expired']) {
            return response()->json([
                'success' => false,
                'message' => 'Tiket sudah hangus (melewati batas 24 jam).',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        if ((int) $ticket->status_id !== HelpdeskTicketRules::STATUS_DIBUAT_ID) {
            return response()->json([
                'success' => false,
                'message' => 'Komplain hanya dapat diselesaikan oleh user saat status masih Dibuat.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        $digitsOnly = preg_replace('/\D+/', '', (string) $ticket->getRawOriginal('no_telepon'));
        $last4 = substr($digitsOnly, -4);
        if ($last4 === '' || $validated['validasi_nohp'] !== $last4) {
            return response()->json([
                'success' => false,
                'message' => '4 digit terakhir nomor telepon tidak sesuai.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        $note = trim((string) $validated['keterangan_selesai']);

        try {
            DB::beginTransaction();

            $existingNote = trim((string) ($ticket->keterangan_selesai ?? ''));
            $combinedNote = $existingNote !== '' ? ($existingNote . "\n" . $note) : $note;

            $ticket->update([
                'status_id' => HelpdeskTicketRules::STATUS_SELESAI_USER_ID, // 7 = Selesai By User (selaras Web)
                'keterangan_selesai' => $combinedNote,
                'selesai_at' => Carbon::now(),
            ]);

            History_permintaan_komplain::create([
                'permintaan_id' => $ticket->id,
                'status_id' => HelpdeskTicketRules::STATUS_SELESAI_USER_ID,
                'keterangan' => "Diselesaikan oleh pelapor: {$note}",
                'user_input' => (int) $pelapor->id,
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            return $this->serverErrorResponse('Gagal menyelesaikan komplain', $e);
        }

        $ticket->load(['teknisi', 'assignRecords.user']);

        HelpdeskNotifier::notifyKomplainStatusChanged(
            $ticket,
            HelpdeskTicketRules::STATUS_SELESAI_USER_ID,
            $pelapor,
            $note
        );

        return response()->json([
            'success' => true,
            'message' => 'Komplain berhasil diselesaikan oleh pelapor.',
            'data' => $this->serializeKomplain($ticket, $pelapor),
            'meta' => null,
        ]);
    }

    /**
     * v3: daftar tiket milik pengguna yang sedang login (Pelapor).
     * Dipakai halaman "Tiket Saya" sekaligus banner rating/reopen.
     */
    public function myTickets(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $perPage = min(max((int) $request->query('per_page', 20), 1), 50);
        $identityNames = MobileProfileStore::identityNamesForUser($user);
        $emailLower = mb_strtolower(trim((string) ($user->email ?? '')));
        $placeholders = implode(', ', array_fill(0, count($identityNames), '?'));

        $query = Permintaan_komplain::with(['teknisi', 'assignRecords.user'])
            ->when(
                $identityNames !== [],
                fn ($q) => $q->whereRaw("LOWER(TRIM(pic)) IN ({$placeholders})", $identityNames),
                fn ($q) => $q->whereRaw('1 = 0')
            )
            ->orderBy('id', 'desc');

        if ($statusId = $request->query('status_id')) {
            $query->where('status_id', $statusId);
        }

        $paginator = $query->paginate($perPage);

        $tickets = collect($paginator->items())->map(function (Permintaan_komplain $ticket) use ($user) {
            $serialized = $this->serializeKomplain($ticket, $user);
            $serialized['key'] = 'komplain-' . $ticket->id;
            $serialized['jenis'] = 'Komplain';

            return $serialized;
        })->values()->all();

        $permintaans = Permintaan::where(function ($sub) use ($identityNames, $placeholders, $emailLower) {
            if ($identityNames !== []) {
                $sub->whereRaw("LOWER(TRIM(pic)) IN ({$placeholders})", $identityNames);
            }
            if ($emailLower !== '') {
                $sub->orWhereRaw('LOWER(TRIM(email)) = ?', [$emailLower]);
            }
        })
            ->orderBy('id', 'desc')
            ->limit(100)
            ->get()
            ->map(function (Permintaan $p) {
                $exp = HelpdeskTicketRules::evaluateAndEnforceExpiration($p, false);

                return [
                    'key' => 'permintaan-' . $p->id,
                    'jenis' => 'Permintaan',
                    'id' => $p->id,
                    'ticket_no' => $p->ticket_no,
                    'unit_kerja' => $p->unit_kerja,
                    'permintaan' => $p->permintaan,
                    'keterangan' => $p->keterangan,
                    'no_telepon' => $p->no_telpon,
                    'pic' => $p->pic,
                    'status_id' => (int) $p->status_id,
                    'status' => $this->permintaanStatusNameFromId((int) $p->status_id),
                    'created_at' => $p->created_at,
                    'expires_at' => $exp['expires_at'],
                    'remaining_seconds' => $exp['remaining_seconds'],
                    'is_expired' => $exp['is_expired'],
                    'can_review' => false,
                    'can_reopen' => false,
                ];
            })
            ->values()
            ->all();

        $allMyTickets = array_merge($tickets, $permintaans);

        return response()->json([
            'success' => true,
            'message' => 'Tiket saya berhasil diambil.',
            'data' => [
                'tickets' => $allMyTickets,
                'summary' => [
                    'total' => (int) $paginator->total() + count($permintaans),
                    'needs_rating' => collect($tickets)->filter(fn ($t) => $t['can_review'])->count(),
                    'rated' => collect($tickets)->filter(fn ($t) => $t['rating'] !== null)->count(),
                    'in_progress' => collect($allMyTickets)->filter(function ($t) {
                        $st = (int) ($t['status_id'] ?? 0);
                        if (($t['jenis'] ?? '') === 'Permintaan') {
                            // Permintaan: 1=Dibuat, 2=Proses, 3=Selesai, 4=Ditolak, 5=Batal
                            return in_array($st, [1, 2], true);
                        }
                        return in_array($st, [1, 8, 2, 3], true);
                    })->count(),
                ],
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function reopenKomplain(Request $request, string $ticketNo): JsonResponse
    {
        $validated = $request->validate([
            'alasan' => 'required|string|min:5|max:1000',
        ], [
            'alasan.required' => 'Alasan membuka ulang tiket wajib diisi.',
            'alasan.min' => 'Alasan membuka ulang tiket minimal 5 karakter.',
        ]);

        /** @var User $pelapor */
        $pelapor = $request->user();
        $ticket = Permintaan_komplain::where('ticket_no', $ticketNo)->first();

        if (!$ticket) {
            return response()->json([
                'success' => false,
                'message' => 'Tiket komplain tidak ditemukan.',
                'data' => null,
                'meta' => null,
            ], 404);
        }

        if (!$this->isKomplainOwnedByViewer($ticket, $pelapor)) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Hanya pemilik tiket yang dapat membuka ulang.',
                'data' => null,
                'meta' => null,
            ], 403);
        }

        $statusId = (int) $ticket->status_id;
        if ($statusId !== HelpdeskTicketRules::STATUS_SELESAI_ID || $ticket->ulasan_at !== null) {
            return response()->json([
                'success' => false,
                'message' => 'Tiket tidak dapat dibuka ulang pada status saat ini.',
                'data' => null,
                'meta' => null,
            ], 422);
        }

        $alasan = trim($validated['alasan']);

        try {
            DB::beginTransaction();

            $ticket->update([
                'status_id' => HelpdeskTicketRules::STATUS_PROSES_ID,
                'selesai_at' => null,
                'keterangan_selesai' => null,
            ]);

            Assign_Komplain::where('permintaan_id', $ticket->id)->update([
                'is_end' => 0,
                'selesai_at' => null,
            ]);

            History_permintaan_komplain::create([
                'permintaan_id' => $ticket->id,
                'status_id' => HelpdeskTicketRules::STATUS_PROSES_ID,
                'keterangan' => 'Pelapor membuka ulang tiket (belum tuntas): ' . $alasan,
                'user_input' => (int) $pelapor->id,
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            return $this->serverErrorResponse('Gagal membuka ulang tiket', $e);
        }

        $ticket->load(['teknisi', 'assignRecords.user']);

        HelpdeskNotifier::notifyKomplainStatusChanged(
            $ticket,
            HelpdeskTicketRules::STATUS_PROSES_ID,
            $pelapor,
            $alasan,
            [],
            'reopened'
        );

        return response()->json([
            'success' => true,
            'message' => 'Tiket dibuka ulang untuk ditindaklanjuti.',
            'data' => $this->serializeKomplain($ticket, $pelapor),
            'meta' => null,
        ]);
    }

    public function downloadPendingNoteTxt(Request $request, string $ticketNo)
    {
        $ticket = Permintaan_komplain::where('ticket_no', $ticketNo)->first();

        if (!$ticket) {
            return response()->json([
                'success' => false,
                'message' => 'Tiket komplain tidak ditemukan.',
                'data' => null,
                'meta' => null,
            ], 404);
        }

        /** @var User $viewer */
        $viewer = $request->user();
        if (!$this->isKomplainOwnedByViewer($ticket, $viewer)) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Catatan tiket hanya dapat dilihat pemilik atau petugas IT.',
                'data' => null,
                'meta' => null,
            ], 403);
        }

        $safeNo = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $ticket->ticket_no) ?: 'ticket';
        $relativePath = "catatan_komplain/{$safeNo}.txt";
        if (!Storage::disk('public')->exists($relativePath)) {
            $content = $this->buildPendingNoteTxtContent($ticket);
            Storage::disk('public')->put($relativePath, $content);
        } else {
            $content = (string) Storage::disk('public')->get($relativePath);
        }

        if ($request->query('format') === 'json') {
            return response()->json([
                'success' => true,
                'message' => 'Catatan file teks berhasil dimuat.',
                'data' => [
                    'ticket_no' => $ticket->ticket_no,
                    'filename' => "catatan-{$safeNo}.txt",
                    'content' => $content,
                ],
                'meta' => null,
            ]);
        }

        return response($content, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => "inline; filename=\"catatan-{$safeNo}.txt\"",
        ]);
    }
}
