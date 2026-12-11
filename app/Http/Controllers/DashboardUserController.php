<?php

namespace App\Http\Controllers;

use App\Mail\SendMail;
use App\Models\Assign_komplain;
use App\Models\User;
use App\Models\History_permintaan_komplain;
use App\Models\Permintaan_komplain;
use App\Models\status_permintaan_komplain;
use App\Models\Status_permintaan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Yajra\DataTables\DataTables;

class DashboardUserController extends Controller
{
    public function submit_ulasan(Request $request)
    {
        $validated = $request->validate([
            'permintaan_id' => 'required|integer|exists:permintaan_komplains,id',
            'rating' => 'required|integer|min:1|max:5',
            'ulasan_kategori' => 'required|in:Sangat Buruk,Buruk,Cukup,Baik,Baik Sekali',
            'ulasan' => 'nullable|string|max:2000',
        ]);

        $permintaan = Permintaan_komplain::findOrFail($validated['permintaan_id']);
        if ((int) $permintaan->status_id !== 4 || $permintaan->ulasan_at) {
            return response()->json(['status' => false, 'msg' => 'Ulasan hanya dapat diberikan satu kali saat komplain berstatus Proses.'], 422);
        }

        $permintaan->update([
            'rating' => $validated['rating'],
            'ulasan' => trim($validated['ulasan_kategori'] . (!empty($validated['ulasan']) ? ': ' . $validated['ulasan'] : '')),
            'ulasan_at' => Carbon::now(),
        ]);

        $assign = Assign_komplain::query()->where('permintaan_id', $validated['permintaan_id'])->where('is_end', 1)->update([
            'rating' => $validated['rating'],
            'ulasan' => trim($validated['ulasan_kategori'] . (!empty($validated['ulasan']) ? ': ' . $validated['ulasan'] : '')),
            'ulasan_at' => Carbon::now(),
        ]);

        return response()->json(['status' => true, 'msg' => 'Terima kasih, ulasan berhasil disimpan. Teknisi sekarang dapat menyelesaikan komplain.']);
    }

    public function dashboard_user()
    {   
        $data['title'] = 'List Komplain';
        $data['status'] = status_permintaan_komplain::orderBy('id', 'asc')->get();
        foreach ($data['status'] as $status) {
            if ((int) $status->id === 4) $status->status = 'Beri Ulasan';
            if ((int) $status->id === 7) $status->status = 'Selesai';
        }
        // $data['unit_kerja'] = Permintaan_komplain::select('id', 'unit_kerja')->get();
        $path = public_path('assets/json/ruangan.json');
        $data['unit_kerja'] = json_decode(file_get_contents($path));
        $data['komplains'] = Permintaan_komplain::with('status')
            ->select([
                'permintaan_komplains.id',
                'permintaan_komplains.unit_kerja',
                'permintaan_komplains.permintaan',
                'permintaan_komplains.pic',
                'permintaan_komplains.kerusakan',
                'permintaan_komplains.status_id',
                'permintaan_komplains.ticket_no',
                'permintaan_komplains.created_at',
                'permintaan_komplains.ulasan_at',
                DB::raw("STRING_AGG(users.name, ', ') as teknisi")
            ])
            ->leftJoin('assign_komplains', 'assign_komplains.permintaan_id', '=', 'permintaan_komplains.id')
            ->leftJoin('users', 'users.id', '=', 'assign_komplains.user_id')
            ->groupBy([
                'permintaan_komplains.id',
                'permintaan_komplains.unit_kerja',
                'permintaan_komplains.permintaan',
                'permintaan_komplains.pic',
                'permintaan_komplains.kerusakan',
                'permintaan_komplains.status_id',
                'permintaan_komplains.ticket_no',
                'permintaan_komplains.created_at'
                , 'permintaan_komplains.ulasan_at'
            ])
            ->orderBy('permintaan_komplains.created_at', 'desc')
            ->get();

        return view('Dashboard_user', $data);
    }

    public function get_keterangan(Request $request)
    {
        $permintaan_id = $request->permintaan_id;
        $permintaan = Permintaan_komplain::find($permintaan_id);

        if (!$permintaan) {
            return response()->json(['error' => 'Permintaan not found'], 404);
        }

        $keterangan = '';
        switch ($permintaan->status_id) {
            case 1:
                $keterangan = $permintaan->keterangan;
                break;
            case 2:
                $keterangan = $permintaan->keterangan_proses;
                break;
            case 3:
                $keterangan = $permintaan->keterangan_selesai;
                break;
            case 4:
                $keterangan = $permintaan->keterangan_pending;
                break;
            case 5:
                $keterangan = $permintaan->keterangan_batal;
                break;
            default:
                $keterangan = '';
        }

        return response()->json(['keterangan' => $keterangan]);
    }
}
