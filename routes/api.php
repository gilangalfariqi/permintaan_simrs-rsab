<?php

use App\Http\Controllers\AdminPermintaanController;
use App\Http\Controllers\Api\V1\AdminSystemController;
use App\Http\Controllers\Api\V1\AdminTicketController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\QrController;
use App\Http\Controllers\Api\V1\TechnicianController;
use App\Http\Controllers\Api\V1\TicketController;
use App\Http\Controllers\LaporanKomplainController;
use App\Models\status_permintaan_komplain;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// REST API v1 untuk aplikasi Flutter (c:\mobile-req)
Route::prefix('v1')->group(function () {
    Route::get('/ping', [AuthController::class, 'ping']);
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1,auth_login');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1,auth_register');
    Route::post('/logout', [AuthController::class, 'logout']);

    // Seluruh endpoint data/aplikasi wajib login. Hanya ping, login, register,
    // dan logout yang tetap publik.
    Route::middleware('mobile.auth')->group(function () {
        Route::get('/options', [TicketController::class, 'options']);
        Route::get('/dashboard', [TicketController::class, 'dashboard']);
        Route::get('/announcements/active', [TicketController::class, 'activeAnnouncements']);
        Route::get('/aplikasi', [TicketController::class, 'publicAplikasi']);
        Route::get('/files/download', [TicketController::class, 'downloadAttachment']);
        Route::get('/qr/on-duty', [QrController::class, 'qrOnDuty']);
        Route::post('/qr/verify', [QrController::class, 'verifyDutyQr'])
            ->middleware('throttle:mobile_qr');
        // v3 Tahap 4: QR stiker ruangan statis; petugas on-duty diputuskan server saat scan.
        Route::get('/qr/ruangan', [QrController::class, 'qrRooms']);
        Route::post('/qr/ruangan/scan', [QrController::class, 'scanRoomQr'])
            ->middleware('throttle:mobile_qr');

        Route::post('/permintaan', [TicketController::class, 'storePermintaan'])
            ->middleware('throttle:mobile_ticket_submit');
        Route::get('/permintaan/status/{ticketNo}', [TicketController::class, 'getPermintaanStatus']);

        Route::get('/komplain', [TicketController::class, 'listKomplain']);
        Route::post('/komplain', [TicketController::class, 'storeKomplain'])
            ->middleware('throttle:mobile_ticket_submit');
        Route::get('/komplain/status/{ticketNo}', [TicketController::class, 'getKomplainStatus']);
        Route::get('/komplain/{ticketNo}/catatan-txt', [TicketController::class, 'downloadPendingNoteTxt']);

        // Endpoint pengguna terautentikasi (Pelapor, Teknisi, & Admin)
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/auth/firebase-token', [AuthController::class, 'firebaseToken'])
            ->middleware('throttle:mobile_ticket_action');
        Route::get('/profile', [AuthController::class, 'getProfile']);
        Route::put('/profile', [AuthController::class, 'updateProfile']);
        // v3: tiket milik pengguna + rating/reopen hanya untuk pemilik tiket.
        Route::get('/my/tickets', [TicketController::class, 'myTickets']);
        Route::post('/komplain/{ticketNo}/ulasan', [TicketController::class, 'submitUlasan'])
            ->middleware('throttle:mobile_ticket_action');
        Route::post('/komplain/{ticketNo}/selesai-user', [TicketController::class, 'userCompleteKomplain'])
            ->middleware('throttle:mobile_ticket_action');
        Route::post('/komplain/{ticketNo}/buka-ulang', [TicketController::class, 'reopenKomplain'])
            ->middleware('throttle:mobile_ticket_action');

        // Pusat Notifikasi Mandiri (semua role terautentikasi)
        Route::get('/notifications', [NotificationController::class, 'notifications']);
        Route::get('/notifications/unread-count', [NotificationController::class, 'notificationUnreadCount']);
        Route::post('/notifications/{id}/read', [NotificationController::class, 'markNotificationRead']);
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllNotificationsRead']);
    });

    // v3 Tahap 3: antrean & aksi khusus Teknisi IT (is_teknisi = 1)
    Route::middleware('mobile.teknisi')->group(function () {
        Route::get('/teknisi/antrean', [TechnicianController::class, 'technicianQueue']);
        Route::get('/teknisi/riwayat', [TechnicianController::class, 'technicianHistory']);
        Route::post('/komplain/{ticketNo}/klaim', [TechnicianController::class, 'claimKomplain'])
            ->middleware('throttle:mobile_ticket_action');
        Route::post('/komplain/{ticketNo}/join', [TechnicianController::class, 'joinKomplain'])
            ->middleware('throttle:mobile_ticket_action');
        Route::post('/komplain/{ticketNo}/lanjutkan', [TechnicianController::class, 'resumeKomplain'])
            ->middleware('throttle:mobile_ticket_action');
    });

    // Aksi tiket: Admin IT maupun Teknisi IT (mobile.staff = role_id > 0 atau is_teknisi = 1)
    Route::middleware('mobile.staff')->group(function () {
        Route::post('/admin/on-duty', [QrController::class, 'toggleOnDuty']);
        Route::post('/komplain/{ticketNo}/mulai-proses', [TechnicianController::class, 'startProcessKomplain'])
            ->middleware('throttle:mobile_ticket_action');
        Route::post('/komplain/{ticketNo}/batal', [TechnicianController::class, 'cancelKomplain'])
            ->middleware('throttle:mobile_ticket_action');
        Route::post('/admin/komplain/{ticketNo}/tindak-lanjut', [AdminTicketController::class, 'adminTindakLanjut']);
        Route::post('/admin/komplain/{ticketNo}/complete', [AdminTicketController::class, 'adminCompleteKomplain']);
        Route::post('/admin/komplain/{ticketNo}/pending-note', [AdminTicketController::class, 'adminPendingNote']);
    });

    // Endpoint khusus Admin IT (role_id > 0): dashboard, monitoring, master & laporan
    Route::middleware(['mobile.admin', 'throttle:mobile_admin'])->group(function () {
        Route::post('/admin/permintaan/{ticketNo}/status', [AdminTicketController::class, 'adminUpdatePermintaanStatus']);
        Route::post('/admin/permintaan/{ticketNo}/send-email', [AdminTicketController::class, 'adminResendPermintaanEmail']);
        Route::post('/admin/komplain/import', [AdminTicketController::class, 'adminImportKomplain']);
        Route::put('/admin/komplain/{ticketNo}', [AdminTicketController::class, 'adminUpdateKomplain']);
        Route::get('/admin/dashboard-komplain', [AdminTicketController::class, 'adminDashboardKomplain']);
        Route::get('/admin/laporan-rating', [AdminTicketController::class, 'adminRatingReport']);
        Route::get('/admin/monitoring-smart', [AdminSystemController::class, 'adminMonitoringSmart']);
        Route::post('/admin/monitoring-smart/cancel', [AdminSystemController::class, 'adminMonitoringSmartCancel'])
            ->middleware('throttle:mobile_sensitive');
        Route::get('/admin/serenic/unsent-encounters', [AdminSystemController::class, 'adminSerenicUnsentEncounters']);
        Route::get('/admin/serenic/detail', [AdminSystemController::class, 'adminSerenicDetail']);
        Route::post('/admin/serenic/post-encounter', [AdminSystemController::class, 'adminSerenicPostEncounter']);
        Route::post('/admin/serenic/update-encounter', [AdminSystemController::class, 'adminSerenicUpdateEncounter']);
        Route::post('/admin/serenic/send/{action}', [AdminSystemController::class, 'adminSerenicSend'])
            ->whereIn('action', ['prerequisites', 'new-ecounter', 'completed-ecounter']);
        Route::get('/admin/users', [AdminSystemController::class, 'adminUsers']);
        Route::patch('/admin/users/{id}/toggle-active', [AdminSystemController::class, 'adminToggleUserActive'])->whereNumber('id');
        Route::post('/admin/users/{id}/reset-password', [AdminSystemController::class, 'adminResetUserPassword'])
            ->middleware('throttle:mobile_sensitive');
        Route::get('/admin/aplikasi', [AdminSystemController::class, 'adminAplikasi']);
        Route::post('/admin/aplikasi', [AdminSystemController::class, 'adminStoreAplikasi']);
        Route::put('/admin/aplikasi/{id}', [AdminSystemController::class, 'adminUpdateAplikasi'])->whereNumber('id');
        Route::post('/admin/aplikasi/{id}', [AdminSystemController::class, 'adminUpdateAplikasi'])->whereNumber('id');
        Route::delete('/admin/aplikasi/{id}', [AdminSystemController::class, 'adminDeleteAplikasi'])->whereNumber('id');
        Route::get('/admin/reports/export', [AdminTicketController::class, 'adminExportMonthlyReport']);
        Route::get('/admin/sla-alerts', [AdminTicketController::class, 'adminSlaAlerts']);
        Route::get('/admin/teknisi-shift', [AdminTicketController::class, 'adminTeknisiShift']);
        // Tools Admin: Selesai Tiket (Finish Backdate untuk penugasan is_end = 0)
        Route::get('/admin/tools/unclosed-assignments', [AdminTicketController::class, 'adminUnclosedAssignments']);
        Route::post('/admin/tools/finish-backdate', [AdminTicketController::class, 'adminFinishBackdate']);
        Route::get('/admin/announcements', [AdminSystemController::class, 'adminListAnnouncements']);
        Route::post('/admin/announcements', [AdminSystemController::class, 'adminCreateAnnouncement']);
        Route::patch('/admin/announcements/{id}/toggle', [AdminSystemController::class, 'adminToggleAnnouncement']);
        Route::delete('/admin/announcements/{id}', [AdminSystemController::class, 'adminDeleteAnnouncement']);
        Route::get('/admin/audit-logs', [AdminSystemController::class, 'adminAuditLogs']);
    });
});

Route::middleware('webview.only')->group(function () {
        Route::post('/get_list_komplain', [AdminPermintaanController::class, 'get_list_komplain']);
        Route::post('/get_rekap_komplain', [LaporanKomplainController::class, 'get_rekap_komplain']);
        Route::get('/status', function(){
            $data =  status_permintaan_komplain::select(['id', 'status as status_name'])->orderBy('id', 'asc')->get();
            return response([
                'status' => true,
                'data' => $data
            ]);
        });
        
        Route::get('/teknisi', function(){
            $data =  User::select(['id', 'name as teknisi_name'])->where('is_teknisi', 1)->orderBy('name', 'asc')->get();
            return response([
                'status' => true,
                'data' => $data
            ]);
        });
        
        Route::get('/ruangan', function(){
            $path = public_path('assets/json/ruangan.json');
            $data = json_decode(file_get_contents($path));
        
            return response([
                'status' => true,
                'data' => $data
            ]);
        });
    });

