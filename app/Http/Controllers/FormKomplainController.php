<?php

namespace App\Http\Controllers;

use App\Mail\SendMail;
use App\Models\Email_error_log;
use App\Models\History_permintaan;
use App\Models\History_permintaan_komplain;
use App\Models\Permintaan_komplain;
use App\Models\Permintaan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;

class FormkomplainController extends Controller
{
    //
    public function index()
    {
        return view('home');
    }

    public function formKomplain()
    {
        $path = public_path('assets/json/ruangan.json');
        $pathUnit = public_path('assets/json/unit_kerja.json');
        $data['list_unit'] = DB::connection('dbSmartv1')->table('public.unitkerjapegawai_m')->select(['name'])->where('statusenabled', true)->get();
        $data['ruangan'] = json_decode(file_get_contents($path));
        $data['captcha'] = random_int(1000, 9999);
        Session::put([
            'captcha' => $data['captcha']
        ]);
        // $data['role'] = DB::table('user_roles')->get();
        return view('form_komplain', $data);
    }

    public function cek_status()
    {
        return view('cek_status');
    }

    public function store(Request $request)
    {
        try {
            $last = permintaan_komplain::lockForUpdate()->orderBy('id', 'desc')->first();

            $kode_huruf = '';
            if($request->permintaan_komplain == 'Hardware') {
                $kode_huruf = 'A';
            } else if($request->permintaan_komplain == 'Jaringan'){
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

            // $file_list = [];
            // if ($request->file('file_upload')) {
            //     $file = $request->file('file_upload');

            //     foreach ($file as $key => $value) {
            //         $path = Storage::disk('s3')->putFile('', $value);
            //         $file_list[] = $path;
            //     }

            // }
            // dd($request->all());
            $unit_kerja = $request->unit_kerja;

            if($unit_kerja == 'Lainnya') {
                $unit_kerja = $request->unit_kerja_lainnya;
            }
            
            DB::beginTransaction();
            $insert = permintaan_komplain::create([
                // 'jenis_pelapor' => $request->jenis_pelapor,
                'unit_kerja' => $unit_kerja,
                'permintaan' => $request->permintaan,
                'pic' => $request->pic,
                'no_telepon'  => str_replace('-', '', $request->no_telepon),
                'extension' => $request->extension,
                'kerusakan' => $request->kerusakan,
                'keterangan' => $request->keterangan,
                'ticket_no' => $kode
            ]);

            $insert_history = history_permintaan_komplain::create([
                'permintaan_id' => $insert->id,
                'status_id' => 1,
                // 'is_send_email' => 0,
                'keterangan' => $request->keterangan,
                // 'file' => json_encode($file_list),
                'user_input' => -1
            ]);
            // $this->send_email($insert_history->id);
            
            DB::commit();

            return redirect('/Dashboard_user');
        } catch (\Throwable $e) {
            DB::rollBack();
            // dd($e);
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function info_setelah_submit()
    {
        return view('info');
    }

    public function get_status(Request $request)
    {
        $detail_permintaan = permintaan_komplain::where('ticket_no', $request->ticket_no)->first();
        if(!$detail_permintaan){
            return response()->json([
                'status' => false,
                'data' => null,
                'msg' => 'Data tidak ditemukan'
            ], 404);
        }

        $history = History_permintaan_komplain::with(['status', 'permintaan', 'user'])->where('permintaan_id', $detail_permintaan->id)->orderBy('created_at', 'asc')->get()->toArray();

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

    public function get_ruangan(Request $request)
    {
        if(!$request->ajax()){
            return response()->json([
                'status' => true,
                'data' => null,
                'msg' => null
            ], 400);
        }

        try {
            $data = DB::connection('dbSmartv1')->table('ruangan_m as r')
            ->leftJoin('unitkerjapegawai_m as u', 'r.objectunitkerjafk', '=', 'u.id')
            ->select([
                'r.namaruangan as name',
            ])
            ->where('u.name', $request->unit)
            ->get()
            ->toArray();

            if(count($data) == 0){
                array_push($data, ['name' => $request->unit]);
            }

            return response()->json([
                'status' => true,
                'data' => $data,
                'msg' => null,
            ], 200);
        } catch (\Throwable $th) {
            dd($th);
            return response()->json([
                'status' => false,
                'data' => null,
                'msg' => 'Oops something wrong!!',
                'msg_dev' => $th
            ], 500);
        }
    }

    public function get_pegawai(Request $request)
    {
        if(!$request->ajax()){
            return response()->json([
                'status' => false,
                'data' => null,
                'msg' => null
            ], 400);
        }

        try {
            //code...
            $query = DB::connection('dbSmartv1')->table('public.mappegawaijabatantounitkerja_m as mm')
            ->select([
                'pm.namalengkap'
            ])
            ->leftJoin('public.pegawai_m as pm', 'pm.id', '=', 'mm.objectpegawaifk')
            ->leftJoin('public.unitkerjapegawai_m as uk', 'uk.id', '=', 'mm.objectunitkerjapegawaifk')
            ->leftJoin('public.pegawai_m as pm2', 'pm2.id', '=', 'mm.objectgradefk')
            ->leftJoin('public.pegawai_m as pm3', 'pm3.id', '=', 'mm.objectatasanlangsungfk')
            ->where('mm.statusenabled', true)
            ->where('pm.statusenabled', true)
            ->where('uk.name', 'ILIKE', '%' . $request->unit . '%')
            ->whereNotIn('pm.id', [320263, 320264, 2001, 13505, 89093, 23477, 80909, 320271, 320270, 23922])
            ->groupBy('pm.namalengkap');
            
            $data = $query->get()->toArray();
            
            return response()->json([
                'status' => true,
                'data' => $data,
                'msg' => null,
            ], 200);
        } catch (\Throwable $th) {
            dd($th);
            return response()->json([
                'status' => false,
                'data' => null,
                'msg' => 'Oops something wrong!!',
                'msg_dev' => $th
            ], 500);
        }

        

    }

    // private function send_email($id)
    // {
    //     $get_history = History_permintaan_komplain::with(['permintaan', 'status'])->find($id);

    //     if(!$get_history){
    //         return false;
    //     }

    //     try {
    //         Mail::to($get_history->permintaan->email)->send(new SendMail($get_history));
    //         $get_history->update([
    //             'is_send_email' => 1
    //         ]);

    //         return true;
    //     } catch (\Exception $e) {
    //         Email_error_log::create([
    //             'email_tujuan' => $get_history->permintaan->email,
    //             'history_id' => $get_history->id,
    //             'error' => $e->getMessage()
    //         ]);
    //         return false;
    //     }
    // }
}
