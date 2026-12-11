<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Mail\SendMail;
use App\Models\Assign_Komplain;
use App\Models\User;
use App\Models\Email_error_log;
use App\Models\History_permintaan;
use App\Models\History_permintaan_komplain;
use App\Models\Permintaan;
use App\Models\Permintaan_komplain;
use App\Models\Status_permintaan;
use App\Models\status_permintaan_komplain;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Yajra\DataTables\DataTables;

class LaporanKomplainController extends Controller
{
    public function index_LaporanKomplain_web_view()
    {
        $data['title'] = 'Laporan Komplain';
        $data['status'] = status_permintaan_komplain::orderBy('id', 'asc')->get();
        $data['users'] = User::orderBy('name', 'asc')->get();
        $path = public_path('assets/json/ruangan.json');
        $data['ruangan'] = json_decode(file_get_contents($path));
        $data['assign_komplains'] = Assign_Komplain::join(
            'users',
            'users.id',
            '=',
            'assign_komplains.user_id'
        )
            ->select(
                'assign_komplains.id',
                'assign_komplains.permintaan_id',
                'assign_komplains.user_id',
                'users.name'
            )
            ->get();

        $today = Carbon::today('Asia/Jakarta');
        $weekStart = $today->copy()->startOfWeek();
        $weekEnd = $today->copy()->endOfWeek();
        $monthStart = $today->copy()->startOfMonth();

        $data['first_date'] = date('Y-m-01');
        $data['today'] = date('Y-m-d');

        // $data['rekap'] = [
        //     'hari' => Permintaan_komplain::whereDate('created_at', $today)->count(),
        //     'minggu' => Permintaan_komplain::whereBetween('created_at', [$weekStart->startOfDay(), $weekEnd->endOfDay()])->count(),
        //     'dibuat' => Permintaan_komplain::where('status_id', 1)
        //         ->whereBetween('created_at', [$monthStart->startOfDay(), $today->endOfDay()])
        //         ->count(),
        //     'selesai' => Permintaan_komplain::where('status_id', 4)
        //         ->whereBetween('created_at', [$monthStart->startOfDay(), $today->endOfDay()])
        //         ->count(),
        //     'pending' => Permintaan_komplain::where('status_id', 3)
        //         ->whereBetween('created_at', [$monthStart->startOfDay(), $today->endOfDay()])
        //         ->count(),
        //     'selesai_user' => Permintaan_komplain::where('status_id', 7)
        //         ->whereBetween('created_at', [$monthStart->startOfDay(), $today->endOfDay()])
        //         ->count(),
        //     'bulan' => Permintaan_komplain::whereIn('status_id', [1, 4])
        //         ->whereBetween('created_at', [$monthStart->startOfDay(), $today->endOfDay()])
        //         ->count(),
        //     'semua' => Permintaan_komplain::count(),
        //     'kurang_15' => Permintaan_komplain::whereNotNull('proses_at')
        //         ->whereNotNull('selesai_at')
        //         ->whereRaw("DATE_PART('minute', (selesai_at - proses_at)) < 15")
        //         ->count(),
        //     'kurang_30' => Permintaan_komplain::whereNotNull('proses_at')
        //         ->whereNotNull('selesai_at')
        //         ->whereRaw("DATE_PART('minute', (selesai_at - proses_at)) < 30")
        //         ->count(),
        // ];

        return view('LaporanKomplainWebView', $data);
    }
    public function index_LaporanKomplain()
    {
        $data['title'] = 'Laporan Komplain';
        $data['status'] = status_permintaan_komplain::orderBy('id', 'asc')->get();
        $data['users'] = User::orderBy('name', 'asc')->get();
        $path = public_path('assets/json/ruangan.json');
        $data['ruangan'] = json_decode(file_get_contents($path));
        $data['assign_komplains'] = Assign_Komplain::join(
            'users',
            'users.id',
            '=',
            'assign_komplains.user_id'
        )
            ->select(
                'assign_komplains.id',
                'assign_komplains.permintaan_id',
                'assign_komplains.user_id',
                'users.name'
            )
            ->get();

        $today = Carbon::today('Asia/Jakarta');
        $weekStart = $today->copy()->startOfWeek();
        $weekEnd = $today->copy()->endOfWeek();
        $monthStart = $today->copy()->startOfMonth();

        $data['rekap'] = [
            'hari' => Permintaan_komplain::whereDate('created_at', $today)->count(),
            'minggu' => Permintaan_komplain::whereBetween('created_at', [$weekStart->startOfDay(), $weekEnd->endOfDay()])->count(),
            'dibuat' => Permintaan_komplain::where('status_id', 1)
                ->whereBetween('created_at', [$monthStart->startOfDay(), $today->endOfDay()])
                ->count(),
            'selesai' => Permintaan_komplain::where('status_id', 4)
                ->whereBetween('created_at', [$monthStart->startOfDay(), $today->endOfDay()])
                ->count(),
            'pending' => Permintaan_komplain::where('status_id', 3)
                ->whereBetween('created_at', [$monthStart->startOfDay(), $today->endOfDay()])
                ->count(),
            'selesai_user' => Permintaan_komplain::where('status_id', 7)
                ->whereBetween('created_at', [$monthStart->startOfDay(), $today->endOfDay()])
                ->count(),
            'bulan' => Permintaan_komplain::whereIn('status_id', [1, 4])
                ->whereBetween('created_at', [$monthStart->startOfDay(), $today->endOfDay()])
                ->count(),
            'semua' => Permintaan_komplain::count(),
            'kurang_15' => Permintaan_komplain::whereNotNull('proses_at')
                ->whereNotNull('selesai_at')
                ->whereRaw("DATE_PART('minute', (selesai_at - proses_at)) < 15")
                ->count(),
            'kurang_30' => Permintaan_komplain::whereNotNull('proses_at')
                ->whereNotNull('selesai_at')
                ->whereRaw("DATE_PART('minute', (selesai_at - proses_at)) < 30")
                ->count(),
        ];

        return view('admin.permintaan.LaporanKomplain', $data);
    }

    public function get_rekap_komplain(Request $request)
    {
        $query = Permintaan_komplain::query()->leftJoin('assign_komplains', 'assign_komplains.permintaan_id', '=', 'permintaan_komplains.id');
        $queryRata = DB::table('permintaan_komplains as pk')
            ->leftJoin('assign_komplains as ak', 'pk.id', '=', 'ak.permintaan_id')
            ->where('pk.status_id', 4)
            ->selectRaw("
                COUNT(*) AS total,
                COUNT(DISTINCT DATE(pk.created_at)) AS total_hari,
                COUNT(DISTINCT ak.user_id) AS total_user,
                CEIL(
                    (COUNT(*)::numeric / COUNT(DISTINCT DATE(pk.created_at)))
                ) AS rata_rata
            ");

        if ($request->filled('tanggal_awal')) {
            $query->whereDate('permintaan_komplains.created_at', '>=', $request->tanggal_awal);
            $queryRata->whereDate('pk.created_at', '>=', $request->tanggal_awal);
        }

        if ($request->filled('tanggal_akhir')) {
            $query->whereDate('permintaan_komplains.created_at', '<=', $request->tanggal_akhir);
            $queryRata->whereDate('pk.created_at', '<=', $request->tanggal_akhir);
        }

        if ($request->filled('status')) {
            $query->where('permintaan_komplains.status_id', $request->status);
        }

        if ($request->filled('kategori')) {
            $query->where('permintaan_komplains.permintaan', $request->kategori);
            $queryRata->where('pk.permintaan', $request->kategori);
        }

        if ($request->ruangan != 'Lainnya') {
            $query->where('permintaan_komplains.unit_kerja', $request->ruangan);
        }

        if ($request->filled('teknisi')) {
            $query->whereIn('id', function ($sub) use ($request) {
                $sub->select('permintaan_id')
                    ->from('assign_komplains')
                    ->where('user_id', $request->teknisi);
            });
        }

        $today = Carbon::today('Asia/Jakarta');
        $weekStart = $today->copy()->startOfWeek();
        $weekEnd = $today->copy()->endOfWeek();
        $monthStart = $today->copy()->startOfMonth();

        $rekap = [
            'hari' => (clone $query)->whereDate('permintaan_komplains.created_at', $today)->count(),
            'minggu' => (clone $query)->whereBetween('permintaan_komplains.created_at', [$weekStart->startOfDay(), $weekEnd->endOfDay()])->count(),
            'dibuat' => (clone $query)->where('status_id', 1)->whereBetween('permintaan_komplains.created_at', [$monthStart->startOfDay(), $today->endOfDay()])->count(),
            'selesai' => (clone $query)->where('status_id', 4)->whereBetween('permintaan_komplains.created_at', [$monthStart->startOfDay(), $today->endOfDay()])->count(),
            'pending' => (clone $query)->where('status_id', 3)->whereBetween('permintaan_komplains.created_at', [$monthStart->startOfDay(), $today->endOfDay()])->count(),
            'selesai_user' => (clone $query)->where('status_id', 7)->whereBetween('permintaan_komplains.created_at', [$monthStart->startOfDay(), $today->endOfDay()])->count(),
            'bulan' => (clone $query)->whereIn('status_id', [1, 4])->whereBetween('permintaan_komplains.created_at', [$monthStart->startOfDay(), $today->endOfDay()])->count(),
            'semua' => (clone $query)->count(),
            'kurang_15' => (clone $query)->whereNotNull('proses_at')->whereNotNull('permintaan_komplains.selesai_at')->whereRaw("DATE_PART('minute', (selesai_at - proses_at)) < 15")->count(),
            'kurang_30' => (clone $query)->whereNotNull('proses_at')->whereNotNull('permintaan_komplains.selesai_at')->whereRaw("DATE_PART('minute', (selesai_at - proses_at)) < 30")->count(),
            'rata_rata' => $queryRata->first()->rata_rata
        ];

        return response()->json($rekap);
    }

    public function get_list_laporan()
    {
        $data['title'] = 'Laporan Komplain';
        $data['status'] = status_permintaan_komplain::orderBy('id', 'asc')->get();

        $path = public_path('assets/json/ruangan.json');
        $data['unit_kerja'] = json_decode(file_get_contents($path));

        $data['komplains'] = Permintaan_komplain::with('status')
            ->select([
                'permintaan_komplains.id',
                'permintaan_komplains.ticket_no',
                'permintaan_komplains.unit_kerja',
                'permintaan_komplains.pic',
                'permintaan_komplains.permintaan',
                'permintaan_komplains.kerusakan',
                'permintaan_komplains.keterangan',
                'permintaan_komplains.keterangan_proses',
                'permintaan_komplains.keterangan_pending',
                'permintaan_komplains.keterangan_selesai',
                'permintaan_komplains.keterangan_batal',
                'permintaan_komplains.status_id',
                'permintaan_komplains.tanggal_estimasi',
                'permintaan_komplains.pending_at',
                'permintaan_komplains.selesai_at',
                'permintaan_komplains.batal_at',
                'permintaan_komplains.created_at',
                'permintaan_komplains.updated_at',
                'permintaan_komplains.proses_at',
                'permintaan_komplains.*',
                'users.name as teknisi'
            ])
            ->leftJoin(
                'assign_komplains',
                'assign_komplains.permintaan_id',
                '=',
                'permintaan_komplains.id'
            )
            ->leftJoin(
                'users',
                'users.id',
                '=',
                'assign_komplains.user_id'
            )
            ->groupBy([
                'permintaan_komplains.id',
                'permintaan_komplains.ticket_no',
                'permintaan_komplains.unit_kerja',
                'permintaan_komplains.pic',
                'permintaan_komplains.permintaan',
                'permintaan_komplains.kerusakan',
                'permintaan_komplains.keterangan',
                'permintaan_komplains.keterangan_proses',
                'permintaan_komplains.keterangan_pending',
                'permintaan_komplains.keterangan_selesai',
                'permintaan_komplains.keterangan_batal',
                'permintaan_komplains.status_id',
                'permintaan_komplains.tanggal_estimasi',
                'permintaan_komplains.pending_at',
                'permintaan_komplains.selesai_at',
                'permintaan_komplains.batal_at',
                'permintaan_komplains.created_at',
                'permintaan_komplains.updated_at',
                'permintaan_komplains.proses_at'
            ])
            ->orderBy('permintaan_komplains.created_at', 'desc')
            ->get();

        return view('admin.laporan.index', $data);
    }
}
