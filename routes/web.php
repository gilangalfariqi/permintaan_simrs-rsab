<?php

use App\Http\Controllers\AdminPermintaanController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AplikasiController;
use App\Http\Controllers\LaporanKomplainController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\FormController;
use App\Http\Controllers\FormKomplainController;
use App\Http\Controllers\DashboardUserController;
use App\Http\Controllers\FormkomplainController as ControllersFormkomplainController;
use App\Http\Controllers\MonitoringSmartV1Controller;
use App\Http\Controllers\SerenicController;
use App\Http\Controllers\ToolsController;
use App\Imports\KomplainImport;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Request;

Route::middleware('web')->group(function () {
    Route::get('/create_pw', function() {
        $password = 'admin';
        $enkrip = Hash::make($password);
        echo $enkrip;
        echo $password;
    });
    Route::get('/login', [AuthController::class, 'login']);
    Route::post('/do_login', [AuthController::class, 'do_login']);
    Route::get('/logout', [AuthController::class, 'logout']);
    Route::get('/', [FormController::class, 'index']);
    Route::get('/form', [FormController::class, 'form']);
    Route::get('/form_komplain', [FormKomplainController::class, 'formKomplain']);
    Route::get('/Dashboard_user', [DashboardUserController::class, 'dashboard_user']);
    Route::get('/cek_status', [FormController::class, 'cek_status']);
    Route::get('/export-komplain', [AdminPermintaanController::class, 'export'])->name('export.komplain');
    Route::post('/get_status', [FormController::class, 'get_status']);
    Route::get('/info', [FormController::class, 'info_setelah_submit']);
    Route::post('/store_komplain', [FormkomplainController::class, 'store']);
    Route::post('/store_request', [FormController::class, 'store']);
    Route::post('/admin/get_list_komplain', [AdminPermintaanController::class, 'get_list_komplain']);
    Route::post('/admin/get_list_komplain_ditugaskan', [AdminPermintaanController::class, 'get_list_komplain_ditugaskan']);
    Route::post('/admin/get_list_komplain_proses', [AdminPermintaanController::class, 'get_list_komplain_proses']);
    Route::post('/admin/get_list_komplain_proses_history', [AdminPermintaanController::class, 'get_list_komplain_proses_history']);
    Route::post('/admin/get_rekap_komplain', [LaporanKomplainController::class, 'get_rekap_komplain']);
     Route::post('/admin/update_user', [AdminPermintaanController::class, 'update_user']);
    Route::post('/submit_ulasan', [DashboardUserController::class, 'submit_ulasan']);
    Route::post('/admin/Laporan_Komplain', [LaporanKomplainController::class, 'get_list_laporan']);
    Route::get('/download/{path}', [AdminPermintaanController::class, 'download_file']);
    Route::get('/file_upload/{path}', [AdminPermintaanController::class, 'show_file']);
    Route::post('/update_permintaan', [AdminPermintaanController::class, 'update_permintaan']);
    Route::post('/send_email', [AdminPermintaanController::class, 'send_email']);
    Route::get('/list-aplikasi', [AplikasiController::class, 'index']);
    Route::get('/list-aplikasi/data', [AplikasiController::class, 'get_list_public']);
    Route::get('/preview-dokumen/{filename}', [AplikasiController::class, 'previewDokumen']);
    Route::post('/get_pegawai_by_unit', [FormKomplainController::class, 'get_pegawai']);
    Route::post('/get_ruangan_by_unit', [FormKomplainController::class, 'get_ruangan']);
    Route::get('/upload_komplain', function() {
        return view('upload_komplain');
    });
    Route::post('/upload_komplain', function(Request $request){
        $request->validate([
            'file' => 'required|mimes:xlsx,xls',
        ]);

        Excel::import(new KomplainImport, $request->file('file'));

        return response([
            'msg' => 'BANEEENGGGGGG'
        ], 200);
    })->name('komplain.import');
    Route::get('/reload-captcha', function () {
        return response()->json([
            'captcha' => '/captcha/default?' . time()
        ]);
    });
    Route::post('/check-captcha', function (Request $request) {
        try {
            $request->validate([
                'captcha'    => 'required|captcha'
            ], [
                'captcha.captcha' => 'Captcha yang dimasukkan salah'
            ]);

            return response()->json(['status' => true]);
        } catch (\Throwable $th) {
            return response()->json(['status' => false, 'msg' => 'captcha belum sesuai']);
        }
    });

    Route::post('/check-captcha-v2', function (Request $request) {
        $request->validate([
            'captcha'    => 'required'
        ], [
            'captcha.required' => 'Captcha belum dimasukkan'
        ]);

        $captcha = $request->captcha;
        $captchaSession = session('captcha');

        if($captcha == $captchaSession) {
            return response()->json(['status' => true]);
        } else {
            return response()->json(['status' => false, 'msg' => 'captcha belum sesuai']);
        }
    });

    Route::get('/test-session', function () {
        session(['ok' => 'yes']);
        return response()->json([
            'session_id' => session()->getId(),
            'session' => session()->all(),
        ]);
    });

    Route::get('/cek-https', function () {
        return request()->secure() ? 'HTTPS' : 'HTTP';
    });

    Route::get('/test_web_view', function(){
        return view('test_web_view');
    });

    Route::middleware('webview.only')->group(function () {
        Route::get('/LaporanKomplainWebView', [LaporanKomplainController::class, 'index_LaporanKomplain_web_view']);
        Route::get('/web_view/get_list_komplain', [AdminPermintaanController::class, 'get_list_komplain']);
        Route::get('/web_view/get_rekap_komplain', [LaporanKomplainController::class, 'get_rekap_komplain']);
    });

    Route::middleware('ceklogin')->group(function () {
        Route::get('/admin/list_permintaan', [AdminPermintaanController::class, 'index']);
        Route::get('/admin/list_komplain', [AdminPermintaanController::class, 'index_komplain']);
        Route::get('/admin/LaporanKomplain', [LaporanKomplainController::class, 'index_LaporanKomplain']);
        Route::get('/admin/list_permintaan/file_upload/{path}', [AdminPermintaanController::class, 'show_file']);
        Route::get('/admin/get_teknisi/{id}', [AdminPermintaanController::class,'get_teknisi']);
        Route::post('/admin/get_list_permintaan', [AdminPermintaanController::class, 'get_list_permintaan']);
        Route::post('/admin/LaporanKomplain', [AdminPermintaanController::class, 'get_list_laporan']);
        Route::post('/admin/get_assign_komplain', [AdminPermintaanController::class, 'get_assign_komplain']);
        Route::post('/admin/get_permintaan', [AdminPermintaanController::class, 'get_permintaan']);
        Route::post('/admin/get_komplain', [AdminPermintaanController::class, 'get_komplain']);
        Route::post('/admin/get_keterangan_komplain', [AdminPermintaanController::class, 'get_keterangan_komplain']);
        Route::post('/admin/update_permintaan', [AdminPermintaanController::class, 'update_permintaan']);
        Route::post('/admin/update_permintaan_komplain', [AdminPermintaanController::class, 'update_permintaan_komplain']);
        Route::post('/admin/get_history', [AdminPermintaanController::class, 'get_history']);
        Route::post('/admin/send_email', [AdminPermintaanController::class, 'send_email']);
        Route::get('/admin/get_total', [AdminPermintaanController::class, 'get_total']);
        Route::get('/admin/get_total_tugas', [AdminPermintaanController::class, 'get_total_tugas']);
        Route::get('/admin/dashboard_komplain', [AdminPermintaanController::class, 'dashboard_komplain']);
        // Route::get('/admin/list_komplain', [AdminPermintaanController::class, 'index_LaporanKomplain']);

        // monitoring smart
        Route::get('/admin/monitoring_smart', [MonitoringSmartV1Controller::class, 'index']);
        Route::get('/admin/monitoring', [MonitoringSmartV1Controller::class, 'monitoringSmartV1']);
        Route::post('/admin/cancel/{pid}', [MonitoringSmartV1Controller::class, 'cancelConnection']);
        Route::post('/admin/monitoring-cancel-twomin', [MonitoringSmartV1Controller::class, 'cancelConnectionTwoMin']);
        Route::post('/admin/monitoring-cancel-all', [MonitoringSmartV1Controller::class, 'cancelAllConnection']);
        Route::get('/admin/monitoring-smartv1', [MonitoringSmartV1Controller::class, 'cekHealthApps']);

        //user
        Route::get('/admin/list_user', [AdminUserController::class, 'index']);
        Route::post('/admin/get_list_user', [AdminUserController::class, 'get_list_user']);

        Route::get('/admin/list_aplikasi', [AplikasiController::class, 'admin']);
        Route::post('/admin/get_list_aplikasi', [AplikasiController::class, 'get_list_aplikasi']);
        Route::post('/admin/aplikasi/store', [AplikasiController::class, 'store']);
        Route::get('/admin/aplikasi/{id}', [AplikasiController::class, 'show'])->whereNumber('id');
        Route::post('/admin/aplikasi/update/{id}', [AplikasiController::class, 'update'])->whereNumber('id');
        Route::delete('/admin/aplikasi/delete/{id}', [AplikasiController::class, 'destroy'])->whereNumber('id');


        // serenic
        Route::get('/admin/monitoring_serenic', [SerenicController::class, 'index']);
        Route::get('/admin/data_serenic', [SerenicController::class, 'data']);
        Route::get('/admin/detail_serenic', [SerenicController::class, 'detail']);
        Route::get('/admin/serenic/unsent-encounters', [SerenicController::class, 'unsentEncounters']);
        Route::post('/admin/serenic/post-encounter', [SerenicController::class, 'postEncounter']);
        Route::post('/admin/serenic/update-encounter', [SerenicController::class, 'postUpdateEncounter']);
        Route::post('/admin/serenic/send/{action}', [SerenicController::class, 'send'])
            ->whereIn('action', ['prerequisites', 'new-ecounter', 'completed-ecounter']);

        //Tools
        Route::get('/admin/finish_backdate', [ToolsController::class, 'selesai_backdate']);
        Route::post('/admin/finish_backdate/update', [ToolsController::class, 'selesai_action']);
    });
});

Route::get('/webview', function () {

    $baseUrl = 'https://permintaan-it.rsabhk.co.id/';

    $html = Http::get($baseUrl .'/LaporanKomplainWebView')->body();

    $html = preg_replace(
        '/<head([^>]*)>/i',
        '<head$1><base href="' . $baseUrl . '">',
        $html,
        1
    );

    return response($html)
        ->header('Content-Type', 'text/html');
});
