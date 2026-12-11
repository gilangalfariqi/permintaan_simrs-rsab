<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Permintaan;
use App\Models\Permintaan_komplain;
use App\Models\User;
use App\Support\HelpdeskNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * Filter notifikasi agar hanya menampilkan notifikasi sistem (tanpa ticket_no)
     * atau notifikasi yang tiket rujukannya masih ada di tabel sesuai jenisnya.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function filterActiveNotifications(array $items): array
    {
        if ($items === []) {
            return [];
        }

        $komplainNos = [];
        $permintaanNos = [];
        foreach ($items as $item) {
            $no = trim((string) ($item['ticket_no'] ?? ''));
            if ($no === '') {
                continue;
            }
            $jenis = mb_strtolower((string) ($item['ticket_jenis'] ?? 'komplain'));
            if (str_contains($jenis, 'permintaan')) {
                $permintaanNos[$no] = true;
            } else {
                $komplainNos[$no] = true;
            }
        }

        $existingKomplain = $komplainNos !== []
            ? array_flip(Permintaan_komplain::whereIn('ticket_no', array_keys($komplainNos))->pluck('ticket_no')->all())
            : [];
        $existingPermintaan = $permintaanNos !== []
            ? array_flip(Permintaan::whereIn('ticket_no', array_keys($permintaanNos))->pluck('ticket_no')->all())
            : [];

        $filtered = [];
        foreach ($items as $item) {
            $no = trim((string) ($item['ticket_no'] ?? ''));
            if ($no === '') {
                $filtered[] = $item;
                continue;
            }
            $jenis = mb_strtolower((string) ($item['ticket_jenis'] ?? 'komplain'));
            $exists = str_contains($jenis, 'permintaan')
                ? isset($existingPermintaan[$no])
                : isset($existingKomplain[$no]);
            if ($exists) {
                $filtered[] = $item;
            }
        }

        return $filtered;
    }

    /**
     * Format satu item notifikasi ke kontrak API Mobile.
     *
     * @param  array<string, mixed>  $n
     * @return array<string, mixed>
     */
    private function formatItem(array $n): array
    {
        $readAt = $n['read_at'] ?? null;
        $rawData = $n['data'] ?? [];

        return [
            'id' => (int) ($n['id'] ?? 0),
            'type' => (string) ($n['type'] ?? 'ticket_status_changed'),
            'title' => (string) ($n['title'] ?? ''),
            'body' => (string) ($n['body'] ?? ''),
            'ticket_no' => $n['ticket_no'] ?? null,
            'ticket_jenis' => (string) ($n['ticket_jenis'] ?? 'Komplain'),
            'data' => is_array($rawData) && $rawData !== [] ? $rawData : (object) [],
            'is_read' => $readAt !== null,
            'read_at' => $readAt,
            'created_at' => $n['created_at'] ?? null,
        ];
    }

    /**
     * Pusat Notifikasi: daftar notifikasi milik pengguna yang login
     * (termasuk sinkronisasi perubahan status teknisi dari Web browser).
     */
    public function notifications(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        HelpdeskNotifier::syncWebStatusTransitionsForUser($user);

        $perPage = min(max((int) $request->query('per_page', 25), 1), 50);
        $page = max((int) $request->query('page', 1), 1);
        $unreadOnly = filter_var($request->query('unread_only', false), FILTER_VALIDATE_BOOLEAN);

        $allActive = $this->filterActiveNotifications(HelpdeskNotifier::getInbox((int) $user->id));
        $unreadCount = 0;
        foreach ($allActive as $item) {
            if (($item['read_at'] ?? null) === null) {
                $unreadCount++;
            }
        }

        $source = $unreadOnly
            ? array_values(array_filter($allActive, static fn (array $i) => ($i['read_at'] ?? null) === null))
            : $allActive;

        $total = count($source);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;
        $slice = array_slice($source, $offset, $perPage);

        return response()->json([
            'success' => true,
            'message' => 'Notifikasi berhasil diambil.',
            'data' => [
                'notifications' => array_map(fn (array $n) => $this->formatItem($n), $slice),
                'unread_count' => $unreadCount,
            ],
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'last_page' => $lastPage,
                'total' => $total,
            ],
        ]);
    }

    /**
     * Endpoint ringan untuk polling badge unread & toast notifikasi saat app aktif.
     */
    public function notificationUnreadCount(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        HelpdeskNotifier::syncWebStatusTransitionsForUser($user);

        $allActive = $this->filterActiveNotifications(HelpdeskNotifier::getInbox((int) $user->id));
        $unreadItems = array_values(array_filter(
            $allActive,
            static fn (array $item) => ($item['read_at'] ?? null) === null
        ));
        $unreadCount = count($unreadItems);
        $latest = $unreadCount > 0 ? $unreadItems[0] : null;

        return response()->json([
            'success' => true,
            'message' => 'Jumlah notifikasi belum dibaca.',
            'data' => [
                'unread_count' => $unreadCount,
                'latest' => $latest ? [
                    'id' => (int) ($latest['id'] ?? 0),
                    'type' => (string) ($latest['type'] ?? 'ticket_status_changed'),
                    'title' => (string) ($latest['title'] ?? ''),
                    'body' => (string) ($latest['body'] ?? ''),
                    'ticket_no' => $latest['ticket_no'] ?? null,
                    'ticket_jenis' => (string) ($latest['ticket_jenis'] ?? 'Komplain'),
                    'created_at' => $latest['created_at'] ?? null,
                ] : null,
            ],
            'meta' => null,
        ]);
    }

    /**
     * Tandai 1 notifikasi sebagai sudah dibaca (hanya milik user login).
     */
    public function markNotificationRead(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $result = HelpdeskNotifier::markRead((int) $user->id, $id);

        if ($result === null) {
            return response()->json([
                'success' => false,
                'message' => 'Notifikasi tidak ditemukan.',
                'data' => null,
                'meta' => null,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Notifikasi ditandai sudah dibaca.',
            'data' => [
                'id' => $result['id'],
                'is_read' => true,
                'unread_count' => $result['unread_count'],
            ],
            'meta' => null,
        ]);
    }

    /**
     * Tandai seluruh notifikasi milik user login sebagai sudah dibaca.
     */
    public function markAllNotificationsRead(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $marked = HelpdeskNotifier::markAllRead((int) $user->id);

        return response()->json([
            'success' => true,
            'message' => 'Semua notifikasi ditandai sudah dibaca.',
            'data' => [
                'marked_count' => $marked,
                'unread_count' => 0,
            ],
            'meta' => null,
        ]);
    }
}
