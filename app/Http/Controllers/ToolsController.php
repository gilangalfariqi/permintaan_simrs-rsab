<?php

namespace App\Http\Controllers;
use App\Models\Permintaan_komplain;
use App\Models\Assign_Komplain;
use Illuminate\Support\Facades\DB;

use Illuminate\Http\Request;

class ToolsController extends Controller
{
    //
    public function selesai_backdate()
    {
        $data['title'] = 'Selesai Tiket';
        return view('admin.tools.selesai_backdate', $data);
    }

    public function selesai_action(Request $request)
    {
        $komplain = Permintaan_komplain::findOrFail($request->komplain_id);
        $assign = Assign_Komplain::findOrFail($request->assign_id);

        try {
            DB::beginTransaction();
            if($komplain->status_id == 2){
                $komplain->update([
                    'status_id' => 4,
                    'keterangan_selesai' => 'SELESAI DENGAN TOOLS ADMIN',
                    'selesai_at' => now()
                ]);
            }

            $assign->update([
             'is_end' => 1
            ]);
            DB::commit();

            return response()->json([
                'status' => true,
                // 'data' => ['assignkomplain' => $insert_history->id],
                'msg' => 'Data Berhasil diupdate'
            ], 200);
        } catch (\Throwable $e) {
            dd($e);
            DB::rollBack();
            return response()->json([
                'status' => false,
                'data' => null,
                'msg' => 'Data gagal diupdate',
                'msg_dev' => $e->getMessage()
            ], 500);
        }
    }
}
