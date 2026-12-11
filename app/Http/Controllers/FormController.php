<?php

namespace App\Http\Controllers;

use App\Mail\SendMail;
use App\Models\Email_error_log;
use App\Models\History_permintaan;
use App\Models\Permintaan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class FormController extends Controller
{
    //
    public function index()
    {
        return view('home');
    }

    public function form()
    {
        $path = public_path('assets/json/unit_kerja.json');
        $data['list_unit'] = json_decode(file_get_contents($path));
        // $data['role'] = DB::table('user_roles')->get();
        return view('form', $data);
    }

    public function cek_status()
    {
        return view('cek_status');
    }

    public function store(Request $request)
    {
        try {
            $last = Permintaan::lockForUpdate()->orderBy('id', 'desc')->first();

            $kode_huruf = '';
            if($request->permintaan == 'Pembuatan Aplikasi Baru') {
                $kode_huruf = 'A';
            } else if($request->permintaan == 'Pengembangan Aplikasi'){
                $kode_huruf = 'R';
            } else {
                $kode_huruf = 'D';
            }

            if (!$last) {
                $kode = $kode_huruf .'00000001'; // default awal
            } else {
                $num  = (int) substr($last->ticket_no, 1); // ambil angka setelah huruf
                $next = $num + 1;
                $kode = $kode_huruf . '' . str_pad($next, 8, '0', STR_PAD_LEFT);
            }

            $file_list = [];
            if ($request->file('file_upload')) {
                $file = $request->file('file_upload');

                foreach ($file as $key => $value) {
                    $path = Storage::disk('s3')->putFile('', $value);
                    $file_list[] = $path;
                }

            }
            $unit_kerja = $request->unit_kerja;

            if($unit_kerja == 'Lainnya') {
                $unit_kerja = $request->unit_kerja_lainnya;
            }   

            DB::beginTransaction();
            $insert = Permintaan::create([
                'unit_kerja' => $unit_kerja,
                'permintaan' => $request->permintaan,
                'pic' => $request->pic,
                'email' => $request->email,
                'no_telpon' => $request->no_telpon,
                'keterangan' => $request->keterangan,
                'file_dukung' => json_encode($file_list),
                'ticket_no' => $kode
            ]);

            $insert_history = History_permintaan::create([
                'permintaan_id' => $insert->id,
                'status_id' => 1,
                'is_send_email' => 0,
                'keterangan' => $request->keterangan,
                'file' => json_encode($file_list),
                'user_input' => -1
            ]);
            $this->send_email($insert_history->id);
            
            DB::commit();

            return redirect('/info')->with('info', $kode);
        } catch (\Throwable $e) {
            // dd($e);
            DB::rollBack();
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function info_setelah_submit()
    {
        return view('info');
    }

    public function get_status(Request $request)
    {
        $detail_permintaan = Permintaan::where('ticket_no', $request->ticket_no)->first();
        if(!$detail_permintaan){
            return response()->json([
                'status' => false,
                'data' => null,
                'msg' => 'Data tidak ditemukan'
            ], 404);
        }

        $history = History_permintaan::with(['status', 'permintaan', 'user'])->where('permintaan_id', $detail_permintaan->id)->orderBy('created_at', 'asc')->get()->toArray();

        $data = [
            'detail' => $detail_permintaan,
            'history' => $history
        ];

        return response()->json([
            'status' => true,
            'data' => $data,
            'msg' => null
        ], 200);
    }

    private function send_email($id)
    {
        $get_history = History_permintaan::with(['permintaan', 'status'])->find($id);

        if(!$get_history){
            return false;
        }

        try {
            Mail::to($get_history->permintaan->email)->send(new SendMail($get_history));
            $get_history->update([
                'is_send_email' => 1
            ]);

            return true;
        } catch (\Exception $e) {
            Email_error_log::create([
                'email_tujuan' => $get_history->permintaan->email,
                'history_id' => $get_history->id,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }
}
