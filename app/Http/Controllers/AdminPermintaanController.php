<?php

namespace App\Http\Controllers;

use App\Mail\SendMail;
use App\Models\Assign_Komplain;
use App\Models\User;
use App\Models\Email_error_log;
use App\Models\History_permintaan;
use App\Models\History_permintaan_komplain;
use App\Models\Permintaan;
use App\Models\Permintaan_komplain;
use App\Models\Status_permintaan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Yajra\DataTables\DataTables;
use App\Exports\KomplainExport;
use Maatwebsite\Excel\Facades\Excel;
use PhpParser\Node\Stmt\TryCatch;

class AdminPermintaanController extends Controller
{
    //

    public function index()
    {
        $data['title'] = 'List Permintaan';
        $data['status'] = Status_permintaan::orderBy('id', 'asc')->get();
        $data['users'] = User::orderBy('name', 'asc')->where('is_teknisi', 1)->get();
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
        return view('admin.permintaan.index', $data);
    }
    public function index_komplain()
    {
        if (session('is_teknisi') != 1) {
            die('Akses ini khusus teknisi aja ya ges');
        }

        $data['title'] = 'List Komplain';
        $data['status'] = Status_permintaan::orderBy('id', 'asc')->get();
        $data['users'] = User::orderBy('name', 'asc')->where('is_teknisi', 1)->get();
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

        return view('admin.permintaan.komplain', $data);
    }

    public function get_list_permintaan(Request $request)
    {
        $query = Permintaan::with('status')->orderBy('created_at', 'asc');

        if ($request->status) {
            if (is_array($request->status)) {
                $query->whereIn('status_id', $request->status);
            } else {
                $query->where('status_id', $request->status);
            }
        }

        if ($request->tanggal) {
            $explode_tanggal = explode(' to ', $request->tanggal);

            if (count($explode_tanggal) == 2) {
                $start = $explode_tanggal[0];
                $end = $explode_tanggal[1];

                $startDate = Carbon::createFromFormat('d-m-Y', trim($start))->startOfDay();
                $endDate   = Carbon::createFromFormat('d-m-Y', trim($end))->endOfDay();
            } else {
                $startDate = Carbon::createFromFormat('d-m-Y', trim($request->tanggal))->startOfDay();
                $endDate   = Carbon::createFromFormat('d-m-Y', trim($request->tanggal))->endOfDay();
            }

            $query->whereBetween('created_at', [$startDate, $endDate]);
        } else {
            $query->limit(100);
        }

        return DataTables::of($query)
            ->addColumn('action', function ($row) {
                $string = '<div class="d-flex gap-2">';
                $string .= '<button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#history_modal" data-id="' . $row->id . '">History</button>';
                if (in_array($row->status_id, [1, 2])) {
                    $string .= ' <button type="button" class="btn btn-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#rubah_status_modal" data-id="' . $row->id . '">Ubah Status</button>';
                }
                $string .= '</div>';
                return $string;
            })
            ->make(true);
    }

    public function get_total()
    {
        $total = Permintaan_komplain::where('status_id', 1)->count();
        return response()->json([
            'total' => $total
        ]);
    }

    public function get_total_tugas()
    {
        $total = Permintaan_komplain::
        with('teknisi')
        ->whereHas('teknisi', function ($query) {
            $query->where('user_id', session('user_id'));
            $query->where('proses_at', null);
        })
        ->whereIn('status_id', [2, 8])
        ->count();

        return response()->json([
            'total' => $total
        ]);
    }

    public function get_list_komplain(Request $request)
    {
        // dd($request->all());
        $query = Permintaan_komplain::with('status')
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
                'permintaan_komplains.no_telepon',
                'permintaan_komplains.extension',
                'permintaan_komplains.proses_at',
                'permintaan_komplains.rating',
                'permintaan_komplains.ulasan',
                'permintaan_komplains.ulasan_at',
                DB::raw("STRING_AGG(users.name, ', ') as teknisi"),
                DB::raw("CASE
                            WHEN permintaan_komplains.status_id = 1 THEN permintaan_komplains.keterangan
                            WHEN permintaan_komplains.status_id = 2 THEN permintaan_komplains.keterangan_proses
                            WHEN permintaan_komplains.status_id = 3 THEN permintaan_komplains.keterangan_pending
                            WHEN permintaan_komplains.status_id = 4 THEN permintaan_komplains.keterangan_selesai
                            WHEN permintaan_komplains.status_id = 5 THEN permintaan_komplains.keterangan_batal
                            WHEN permintaan_komplains.status_id = 7 THEN permintaan_komplains.keterangan_selesai
                            ELSE '-'
                        END AS keterangan_komplain
                        ")
            ])
            ->leftJoin('assign_komplains', 'assign_komplains.permintaan_id', '=', 'permintaan_komplains.id')
            ->leftJoin('users', 'users.id', '=', 'assign_komplains.user_id')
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
                'permintaan_komplains.proses_at',
                'permintaan_komplains.ulasan_at',
                'permintaan_komplains.rating',
                'permintaan_komplains.ulasan',
                'permintaan_komplains.no_telepon',
                'permintaan_komplains.extension',
                'assign_komplains.user_id'
            ])
            ->orderBy(
                'permintaan_komplains.created_at',
                'desc'
            );

        if ($request->status) {
            if (is_array($request->status)) {
                $query->whereIn('permintaan_komplains.status_id', $request->status);
            } else {
                $query->where('status_id', $request->status);
            }
        }

        if ($request->filled('kategori')) {
            $query->where('permintaan_komplains.permintaan', $request->kategori);
        }

        if ($request->filled('tanggal_awal')) {
            $query->whereDate('permintaan_komplains.created_at', '>=', $request->tanggal_awal);
        }

        if ($request->filled('tanggal_akhir')) {
            $query->whereDate('permintaan_komplains.created_at', '<=', $request->tanggal_akhir);
        }
        if ($request->ruangan != 'Lainnya' && $request->ruangan != null) {
            $query->where('permintaan_komplains.unit_kerja', $request->unit_kerja);
        }
        if ($request->teknisi) {
            $query->where('assign_komplains.user_id', $request->teknisi);
        }

        return DataTables::of($query)
            ->addColumn('action', function ($row) {
                // Selesai
                if ($row->status_id == 4) {
                    return '<span class="badge bg-primary text-white">Status Selesai</span>';
                }

                // Batal
                if ($row->status_id == 5) {
                    return '<span class="badge bg-danger">Dibatalkan</span>';
                }
                // Selesai by user
                if ($row->status_id == 7) {
                    return '<span class="badge bg-success">Selesai By User</span>';
                }
                $string = '
                <div class="dropdown">
                    <button
                        class="btn btn-primary btn-sm dropdown-toggle"
                        type="button"
                        data-bs-toggle="dropdown">
                        <i class="bi bi-gear"></i>
                        Pilih Status
                    </button>

                    <ul class="dropdown-menu shadow-sm border-0">
                ';
                //dibuat
                if ($row->status_id == 1) {
                    $string .= '
                        <li>
                            <button type="button"
                            class="text-primary dropdown-item"
                            data-bs-toggle="modal"
                            data-bs-target="#proses_modal"
                            data-id="' . $row->id . '"
                            data-teknisi="' . $row->teknisi . '">
                                Penugasan
                            </button>
                        </li>
                     ';
                }
                //proses
                elseif ($row->status_id == 2) {
                    $string .= '
                    <li>
                        <button type="button"
                            class="dropdown-item text-success"
                            data-bs-toggle="modal"
                            data-bs-target="#selesai_modal"
                            data-id="' . $row->id . '"
                            data-teknisi="' . $row->teknisi . '">
                            Selesai
                        </button>
                    </li>';
                    $string .= '
                        <li>
                            <button type="button" class="dropdown-item text-warning" data-bs-toggle="modal" data-bs-target="#pending_modal" data-id="' . $row->id . '" data-teknisi="' . $row->teknisi . '">Pending</button>
                        </li>
                        <li>
                            <button type="button" class="dropdown-item text-danger" data-bs-toggle="modal" data-bs-target="#batal_modal" data-id="' . $row->id . '" data-teknisi="' . $row->teknisi . '">Batal</button>
                        </li>';
                }
                //pending
                elseif ($row->status_id == 5) {
                    $string .= '
                         <li>
                            <button type="button"
                            class="text-primary dropdown-item"
                            data-bs-toggle="modal"
                            data-bs-target="#proses_modal"
                            data-id="' . $row->id . '"
                            data-teknisi="' . $row->teknisi . '">
                                Proses
                            </button>
                        </li>
                        ' . ($row->ulasan_at ? '<li><button type="button" class="dropdown-item text-success" data-bs-toggle="modal" data-bs-target="#selesai_modal" data-id="' . $row->id . '" data-teknisi="' . $row->teknisi . '">Selesai</button></li>' : '<li><span class="dropdown-item-text text-muted">Menunggu ulasan user</span></li>') . '
                        <li>
                            <button type="button"
                                class="dropdown-item text-danger"
                                data-bs-toggle="modal"
                                data-bs-target="#batal_modal"
                                data-id="' . $row->id . '"
                                data-teknisi="' . $row->teknisi . '">
                                Batal
                            </button>
                        </li>
                    ';
                }
                $string .= '
                        </ul>
                    </div>
                    ';
                return $string;
            })
            ->addColumn('action_user', function ($row) {
                //dibuat
                $string = '';
                if ($row->status_id == 1) {
                    $string .= '
                    <button type="button"
                        class="btn btn-success btn-sm"
                        data-bs-toggle="modal"
                        data-bs-target="#selesai_modal"
                        data-id="' . $row->id . '">
                        Selesai
                    </button>';
                } elseif ($row->status_id == 4 && !$row->ulasan_at) {
                    $string .= '
                    <button type="button"
                        class="btn btn-primary btn-sm btn-ulasan"
                        data-id="' . $row->id . '"
                        data-ticket="' . e($row->ticket_no) . '">
                        Beri Ulasan
                    </button>';
                } elseif (in_array((int) $row->status_id, [4, 7])) {
                    $label = $row->ulasan_at ? 'Sudah Beri Ulasan' : 'Selesai';
                    $string .= '<span class="badge bg-success">' . $label . '</span>';
                }
                return $string;
            })
            ->rawColumns(['action', 'action_user'])
            ->make(true);
    }

    public function get_list_komplain_ditugaskan(Request $request)
    {
        // dd($request->all());
        $query = Permintaan_komplain::with('status')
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
                'permintaan_komplains.no_telepon',
                'permintaan_komplains.extension',
                'permintaan_komplains.proses_at',
                'permintaan_komplains.rating',
                'permintaan_komplains.ulasan',
                'permintaan_komplains.ulasan_at',
                'assign_komplains.id as assign_id',
                'assign_komplains.is_end',
                DB::raw("STRING_AGG(users.name, ', ') as teknisi"),
                DB::raw("CASE
                            WHEN permintaan_komplains.status_id = 1 THEN permintaan_komplains.keterangan
                            WHEN permintaan_komplains.status_id = 2 THEN permintaan_komplains.keterangan_proses
                            WHEN permintaan_komplains.status_id = 3 THEN permintaan_komplains.keterangan_pending
                            WHEN permintaan_komplains.status_id = 4 THEN permintaan_komplains.keterangan_selesai
                            WHEN permintaan_komplains.status_id = 5 THEN permintaan_komplains.keterangan_batal
                            WHEN permintaan_komplains.status_id = 7 THEN permintaan_komplains.keterangan_selesai
                            ELSE '-'
                        END AS keterangan_komplain
                        ")
            ])
            ->leftJoin('assign_komplains', 'assign_komplains.permintaan_id', '=', 'permintaan_komplains.id')
            ->leftJoin('users', 'users.id', '=', 'assign_komplains.user_id')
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
                'permintaan_komplains.proses_at',
                'permintaan_komplains.ulasan_at',
                'permintaan_komplains.rating',
                'permintaan_komplains.ulasan',
                'permintaan_komplains.no_telepon',
                'permintaan_komplains.extension',
                'assign_komplains.user_id',
                'assign_komplains.id',
                'assign_komplains.is_end'
            ])
            ->whereIn('permintaan_komplains.status_id', [2, 8])
            ->where('assign_komplains.user_id', session('user_id'))
            ->where('assign_komplains.proses_at', null)
            ->orderBy(
                'permintaan_komplains.created_at',
                'desc'
            );

        if ($request->filled('tanggal_awal')) {
            $query->whereDate('permintaan_komplains.created_at', '>=', $request->tanggal_awal);
        }

        if ($request->filled('tanggal_akhir')) {
            $query->whereDate('permintaan_komplains.created_at', '<=', $request->tanggal_akhir);
        }
        if ($request->ruangan != 'Lainnya' && $request->ruangan != null) {
            $query->where('permintaan_komplains.unit_kerja', $request->unit_kerja);
        }
        if ($request->teknisi) {
            $query->where('assign_komplains.user_id', $request->teknisi);
        }

        return DataTables::of($query)
            ->addColumn('action', function ($row) {
                $string = '<button class="btn btn-primary btn-sm" onclick="proses_new('. $row->id .', '. $row->assign_id .')">Proses</button>';
                return $string;
            })
            ->addColumn('teknisi_lain', function ($row){
                $data = DB::table('assign_komplains as ak')
                ->join('users as u', 'u.id', '=', 'ak.user_id')
                ->where('ak.permintaan_id', $row->id)
                ->select(
                    'ak.*',
                    'u.name as name'
                )
                ->orderBy('u.name')
                ->pluck('u.name');

                $html = '<ul>';

                foreach ($data as $nama) {
                    $class = 'fs-5';
                    if($nama == $row->teknisi){
                        $class .= ' fw-bold';
                    }
                    $html .= '<li class="'. $class .'">' . e($nama) . '</li>';
                }

                $html .= '</ul>';

                return $html;
            })
            ->rawColumns(['action', 'teknisi_lain'])
            ->make(true);
    }

    public function get_list_komplain_proses(Request $request)
    {
        // dd($request->all());
        $query = Permintaan_komplain::with('status')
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
                'permintaan_komplains.no_telepon',
                'permintaan_komplains.extension',
                'permintaan_komplains.proses_at',
                'permintaan_komplains.rating',
                'permintaan_komplains.ulasan',
                'permintaan_komplains.ulasan_at',
                'assign_komplains.is_end',
                DB::raw("STRING_AGG(users.name, ', ') as teknisi"),
                DB::raw("CASE
                            WHEN permintaan_komplains.status_id = 1 THEN permintaan_komplains.keterangan
                            WHEN permintaan_komplains.status_id = 2 THEN permintaan_komplains.keterangan_proses
                            WHEN permintaan_komplains.status_id = 3 THEN permintaan_komplains.keterangan_pending
                            WHEN permintaan_komplains.status_id = 4 THEN permintaan_komplains.keterangan_selesai
                            WHEN permintaan_komplains.status_id = 5 THEN permintaan_komplains.keterangan_batal
                            WHEN permintaan_komplains.status_id = 7 THEN permintaan_komplains.keterangan_selesai
                            ELSE '-'
                        END AS keterangan_komplain
                        ")
            ])
            ->leftJoin('assign_komplains', 'assign_komplains.permintaan_id', '=', 'permintaan_komplains.id')
            ->leftJoin('users', 'users.id', '=', 'assign_komplains.user_id')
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
                'permintaan_komplains.proses_at',
                'permintaan_komplains.ulasan_at',
                'permintaan_komplains.rating',
                'permintaan_komplains.ulasan',
                'permintaan_komplains.no_telepon',
                'permintaan_komplains.extension',
                'assign_komplains.user_id',
                'assign_komplains.is_end'
            ])
            ->whereIn('permintaan_komplains.status_id', [2])
            ->whereDate('assign_komplains.proses_at', today())
            ->where('assign_komplains.user_id', session('user_id'))
            ->where('assign_komplains.is_end', 0)
            ->orderBy(
                'permintaan_komplains.created_at',
                'desc'
            );

        if ($request->filled('tanggal_awal')) {
            $query->whereDate('permintaan_komplains.created_at', '>=', $request->tanggal_awal);
        }

        if ($request->filled('tanggal_akhir')) {
            $query->whereDate('permintaan_komplains.created_at', '<=', $request->tanggal_akhir);
        }
        if ($request->ruangan != 'Lainnya' && $request->ruangan != null) {
            $query->where('permintaan_komplains.unit_kerja', $request->unit_kerja);
        }
        if ($request->teknisi) {
            $query->where('assign_komplains.user_id', $request->teknisi);
        }

        return DataTables::of($query)
            ->addColumn('action', function ($row) {
                // Selesai
                if ($row->status_id == 4 && $row->is_end == 1) {
                    return '<span class="badge bg-primary text-white">Status Selesai</span>';
                }

                // Batal
                if ($row->status_id == 5) {
                    return '<span class="badge bg-danger">Dibatalkan</span>';
                }
                // Selesai by user
                if ($row->status_id == 7) {
                    return '<span class="badge bg-success">Selesai By User</span>';
                }
                $string = '
                <div class="dropdown">
                    <button
                        class="btn btn-primary btn-sm dropdown-toggle"
                        type="button"
                        data-bs-toggle="dropdown">
                        <i class="bi bi-gear"></i>
                        Pilih Status
                    </button>

                    <ul class="dropdown-menu shadow-sm border-0">
                ';
                //dibuat
                if ($row->status_id == 1) {
                    $string .= '
                        <li>
                            <button type="button"
                            class="text-primary dropdown-item"
                            data-bs-toggle="modal"
                            data-bs-target="#proses_modal"
                            data-id="' . $row->id . '"
                            data-teknisi="' . $row->teknisi . '">
                                Proses
                            </button>
                        </li>
                     ';
                }
                //proses
                elseif ($row->status_id == 2) {
                    $string .= '
                    <li>
                        <button type="button"
                            class="dropdown-item text-success"
                            data-bs-toggle="modal"
                            data-bs-target="#selesai_modal"
                            data-id="' . $row->id . '"
                            data-teknisi="' . $row->teknisi . '">
                            Selesai
                        </button>
                    </li>';
                    $string .= '
                        <li>
                            <button type="button" class="dropdown-item text-warning" data-bs-toggle="modal" data-bs-target="#pending_modal" data-id="' . $row->id . '" data-teknisi="' . $row->teknisi . '">Pending</button>
                        </li>
                        <li>
                            <button type="button" class="dropdown-item text-danger" data-bs-toggle="modal" data-bs-target="#batal_modal" data-id="' . $row->id . '" data-teknisi="' . $row->teknisi . '">Batal</button>
                        </li>';
                }
                //pending
                elseif ($row->status_id == 5) {
                    $string .= '
                         <li>
                            <button type="button"
                            class="text-primary dropdown-item"
                            data-bs-toggle="modal"
                            data-bs-target="#proses_modal"
                            data-id="' . $row->id . '"
                            data-teknisi="' . $row->teknisi . '">
                                Proses
                            </button>
                        </li>
                        ' . ($row->ulasan_at ? '<li><button type="button" class="dropdown-item text-success" data-bs-toggle="modal" data-bs-target="#selesai_modal" data-id="' . $row->id . '" data-teknisi="' . $row->teknisi . '">Selesai</button></li>' : '<li><span class="dropdown-item-text text-muted">Menunggu ulasan user</span></li>') . '
                        <li>
                            <button type="button"
                                class="dropdown-item text-danger"
                                data-bs-toggle="modal"
                                data-bs-target="#batal_modal"
                                data-id="' . $row->id . '"
                                data-teknisi="' . $row->teknisi . '">
                                Batal
                            </button>
                        </li>
                    ';
                } elseif($row->is_end == 0) {
                    $string .= '
                    <li>
                        <button type="button"
                            class="dropdown-item text-success"
                            data-bs-toggle="modal"
                            data-bs-target="#selesai_modal"
                            data-id="' . $row->id . '"
                            data-teknisi="' . $row->teknisi . '">
                            Selesai
                        </button>
                    </li>';
                }
                $string .= '
                        </ul>
                    </div>
                    ';
                return $string;
            })
            ->rawColumns(['action'])
            ->make(true);
    }

    public function get_list_komplain_proses_history(Request $request)
    {
        // dd($request->all());
        $query = Permintaan_komplain::with('status')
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
                'permintaan_komplains.no_telepon',
                'permintaan_komplains.extension',
                'permintaan_komplains.proses_at',
                'permintaan_komplains.rating',
                'permintaan_komplains.ulasan',
                'permintaan_komplains.ulasan_at',
                'assign_komplains.is_end',
                'assign_komplains.id as assign_id',
                DB::raw("STRING_AGG(users.name, ', ') as teknisi"),
                DB::raw("CASE
                            WHEN permintaan_komplains.status_id = 1 THEN permintaan_komplains.keterangan
                            WHEN permintaan_komplains.status_id = 2 THEN permintaan_komplains.keterangan_proses
                            WHEN permintaan_komplains.status_id = 3 THEN permintaan_komplains.keterangan_pending
                            WHEN permintaan_komplains.status_id = 4 THEN permintaan_komplains.keterangan_selesai
                            WHEN permintaan_komplains.status_id = 5 THEN permintaan_komplains.keterangan_batal
                            WHEN permintaan_komplains.status_id = 7 THEN permintaan_komplains.keterangan_selesai
                            ELSE '-'
                        END AS keterangan_komplain
                        ")
            ])
            ->leftJoin('assign_komplains', 'assign_komplains.permintaan_id', '=', 'permintaan_komplains.id')
            ->leftJoin('users', 'users.id', '=', 'assign_komplains.user_id')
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
                'permintaan_komplains.proses_at',
                'permintaan_komplains.ulasan_at',
                'permintaan_komplains.rating',
                'permintaan_komplains.ulasan',
                'permintaan_komplains.no_telepon',
                'permintaan_komplains.extension',
                'assign_komplains.user_id',
                'assign_komplains.is_end',
                'assign_komplains.id'
            ])
            ->whereIn('permintaan_komplains.status_id', [2, 4])
            // ->whereDate('permintaan_komplains.proses_at', today())
            // ->where('assign_komplains.user_id', session('user_id'))
            ->where('assign_komplains.is_end', 0)
            ->orderBy(
                'permintaan_komplains.created_at',
                'desc'
            );

        if ($request->filled('tanggal_awal')) {
            $query->whereDate('permintaan_komplains.created_at', '>=', $request->tanggal_awal);
        }

        if ($request->filled('tanggal_akhir')) {
            $query->whereDate('permintaan_komplains.created_at', '<=', $request->tanggal_akhir);
        }
        if ($request->ruangan != 'Lainnya' && $request->ruangan != null) {
            $query->where('permintaan_komplains.unit_kerja', $request->unit_kerja);
        }
        if ($request->teknisi) {
            $query->where('assign_komplains.user_id', $request->teknisi);
        }

        return DataTables::of($query)
            ->addColumn('action', function ($row) {
                $string = '<button class="btn btn-sm btn-primary" onclick="finish('. $row->id .', '. $row->assign_id .')">Selesai</button>';
                return $string;
            })
            ->rawColumns(['action'])
            ->make(true);
    }

    public function get_keterangan_komplain(Request $request)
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

    public function get_assign_komplain(Request $request)
    {
        $data = Assign_Komplain::with('user')->where('permintaan_id', $request->id)->get();

        return response()->json([
            'status' => true,
            'data' => $data,
            'msg' => null
        ], 200);
    }

    public function show_file($path)
    {
        $get_data_s3 = get_file_s3($path);
        if ($get_data_s3) {
            return response($get_data_s3['file'])->header('Content-Type', $get_data_s3['mime']);
        } else {
            abort(404);
        }
    }
    public function get_teknisi($id)
    {
        $data = Assign_Komplain::with('user')
            ->where('permintaan_id', $id)
            ->get();

        return response()->json($data);
    }

    public function download_file($path)
    {
        $get_data_s3 = get_file_s3($path);

        if (!$get_data_s3) {
            abort(404);
        }

        // Ambil nama file dari path
        $original = basename($path);        // surat.pdf
        $ext = pathinfo($original, PATHINFO_EXTENSION);
        $filename = 'REPORT PERMINTAAN.' . $ext;

        return response()->streamDownload(function () use ($get_data_s3) {
            echo $get_data_s3['file']; // binary
        }, $filename, [
            'Content-Type' => $get_data_s3['mime'],
        ]);
    }


    public function get_permintaan(Request $request)
    {
        $detail_permintaan = Permintaan::find($request->id);
        if (!$detail_permintaan) {
            return response()->json([
                'status' => false,
                'data' => null,
                'msg' => 'Data tidak ditemukan'
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $detail_permintaan,
            'msg' => null
        ], 200);
    }

    public function update_permintaan_komplain(Request $request)
    {
        // dd($request->all());
        $filename = null;
        if(!$request->assign_to && $request->status_id == 8){
            return response()->json([
                'status' => false,
                'data' => null,
                'msg' => 'Teknisi belum dipilih'
            ], 400);
        }
        $query = Permintaan_komplain::select(['permintaan_komplains.*'])->leftJoin('assign_komplains', 'assign_komplains.permintaan_id', '=', 'permintaan_komplains.id');
        if ($request->status_id != 8) {
            $query->where('assign_komplains.user_id', session('user_id'));
        }

        $cek_permintaan = $query->find($request->permintaan_id);
        if (!$cek_permintaan) {
            return response()->json([
                'status' => false,
                'data' => null,
                'msg' => 'Data tidak boleh diubah, karena anda bukan teknisi yang ditugaskan'
            ], 404);
        }
        $current = $cek_permintaan->status_id;
        $next = $request->status_id;
        if ($current == 1 && !in_array($next, [2, 3, 5, 8])) {
            return response()->json([
                'status' => false,
                'msg' => 'Tiket dibuat hanya boleh ke Pending'
            ], 400);
        }
        if ($current == 2 && !in_array($next, [2, 3, 4, 5])) {

            return response()->json([
                'status' => false,
                'msg' => 'Pending hanya boleh ke Proses atau Batal'
            ], 400);
        }

        if ($current == 3 && !in_array($next, [2, 4, 5])) {
            return response()->json([
                'status' => false,
                'msg' => 'Proses hanya boleh ke Selesai atau Batal'
            ], 400);
        }

        // if ($next == 4 && !$cek_permintaan->ulasan_at) {
        //     return response()->json([
        //         'status' => false,
        //         'msg' => 'Komplain belum dapat diselesaikan. User harus mengisi ulasan terlebih dahulu.'
        //     ], 422);
        // }

        // if ($current == 4) {
        //     return response()->json([
        //         'status' => false,
        //         'msg' => 'Status selesai tidak dapat diubah'
        //     ], 400);
        // }

        if ($current == 5) {
            return response()->json([
                'status' => false,
                'msg' => 'Status batal tidak dapat diubah'
            ], 400);
        }

        try {
            // $file_list = [];
            // if ($request->file('file_upload_form')) {
            //     $file = $request->file('file_upload_form');

            //     foreach ($file as $key => $value) {
            //         $path = Storage::disk('s3')->putFile('', $value);
            //         $file_list[] = $path;
            //     }
            // }

            DB::beginTransaction();
            $data_update = [
                'status_id' => $request->status_id,
                'assign_to' => json_encode($request->assign_to),
                // 'keterangan_proses' => $request->keterangan_proses,
                // 'keterangan_selesai' => $request->keterangan_selesai,
                // 'keterangan_pending' => $request->keterangan_pending,
                // 'keterangan_batal' => $request->keterangan_batal,
            ];
            if ($request->status_id == 2) {
                $data_update['keterangan_proses'] = $request->keterangan_proses;
                $data_update['proses_at'] = Carbon::now();
            } elseif ($request->status_id == 3) {
                $data_update['keterangan_pending'] = $request->keterangan_pending;
                $data_update['pending_at'] = Carbon::now();
            } elseif ($request->status_id == 4) {
                $data_update['keterangan_selesai'] = $request->keterangan_selesai;
                $user_id = session('user_id');
                $assign = Assign_Komplain::query()->where('permintaan_id', $request->permintaan_id)->where('user_id', $user_id)->first();
                $assign->update([
                    'is_end' => 1
                ]);
                if($current != 4){
                    $data_update['selesai_at'] = Carbon::now();
                } else {
                    if($cek_permintaan->ulasan_at){
                        $tanggal_ulasan = Carbon::parse($cek_permintaan->ulasan_at);
                        $now = now();
                        if ($tanggal_ulasan->between($now->copy()->subMinutes(10), $now)) {
                            $data_ulasan = [
                                'rating' => $cek_permintaan->rating,
                                'ulasan' => $cek_permintaan->ulasan,
                                'ulasan_at' => $cek_permintaan->ulasan_at
                            ];

                            $assign->update($data_ulasan);
                        }
                    }
                }

            } elseif ($request->status_id == 5) {
                $data_update['keterangan_batal'] = $request->keterangan_batal;
            }
            $cek_permintaan->update($data_update);
            // dd($data_update);

            if ($request->status_id == 8 && !empty($request->assign_to)) {

                Assign_Komplain::where('permintaan_id', $request->permintaan_id)
                    ->delete();

                foreach ($request->assign_to as $userId) {

                    Assign_Komplain::create([
                        'permintaan_id' => $request->permintaan_id,
                        'user_id' => $userId,
                        'status' => 1
                    ]);
                }
            }

            if ($request->status_id == 2){
                Assign_Komplain::query()->where('permintaan_id', $request->permintaan_id)->where('id', $request->assign_id)->update([
                    'proses_at' => Carbon::now()
                ]);
            }

            // $insert_history = History_permintaan_komplain::create([
            //     'permintaan_id' => $request->permintaan_id,
            //     'status_id' =>  $request->status_id,
            //     // 'is_send_email' => 0,
            //     'keterangan' => $request->keterangan,
            //     // 'file' => json_encode($file_list),
            //     'user_input' => session('user_id') ?? -1
            // ]);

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

    public function update_user(Request $request)
    {
        $permintaan = Permintaan_komplain::find($request->permintaan_id);
        if (!$permintaan) {
            return response()->json([
                'status' => false,
                'data' => null,
                'msg' => 'Data tidak ditemukan'
            ], 404);
        }
        if ((int) $permintaan->status_id !== 1) {
            return response()->json([
                'status' => false,
                'msg' => 'Komplain hanya dapat diselesaikan oleh user saat status masih Dibuat.'
            ], 422);
        }
        $noTelepon = $permintaan->getRawOriginal('no_telepon');
        $empatDigitDatabase = substr($noTelepon, -4);
        if ($request->validasi_nohp !== $empatDigitDatabase) {
            return response()->json([
                'status' => false,
                'msg' => '4 digit terakhir nomor telepon tidak sesuai.'
            ], 422);
        }
        try {
            DB::beginTransaction();
            $data_update = [
                'status_id' => $request->status_id,
                // 'assign_to' => json_encode($request->assign_to),
                // 'keterangan_proses' => $request->keterangan_proses,
                // 'keterangan_selesai' => $request->keterangan_selesai,
                // 'keterangan_pending' => $request->keterangan_pending,
                // 'keterangan_batal' => $request->keterangan_batal,
            ];
            $keterangan = $permintaan->keterangan_selesai;
            $data_update = [
                'status_id' => $request->status_id,
            ];
            if ($request->status_id == 7) {
                $data_update['keterangan_selesai'] =
                    trim(($keterangan ?? '') . "\n" . $request->keterangan_selesai);
                $data_update['selesai_at'] = Carbon::now();
            }
            $permintaan->update($data_update);

            DB::commit();

            return response()->json([
                'status' => true,
                // 'data' => ['assignkomplain' => $insert_history->id],
                'msg' => 'Data Berhasil diupdate'
            ], 200);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'status' => false,
                'data' => null,
                'msg' => 'Data gagal diupdate',
                'msg_dev' => $e->getMessage()
            ], 500);
        }
    }

    public function export(Request $request)
    {
        return Excel::download(
            new KomplainExport(
                $request->tanggal_awal,
                $request->tanggal_akhir,
                $request->status,
                $request->unit_kerja,
                $request->teknisi,
                $request->kategori
            ),
            'laporan.xlsx'
        );
    }

    public function update_permintaan(Request $request)
    {
        $filename = null;
        $cek_permintaan = Permintaan::find($request->permintaan_id);
        if (!$cek_permintaan) {
            return response()->json([
                'status' => false,
                'data' => null,
                'msg' => 'Data tidak ditemukan'
            ], 404);
        }
        if (!in_array($cek_permintaan->status_id, [1, 2])) {
            return response()->json([
                'status' => false,
                'data' => null,
                'msg' => 'Status Permintaan sudah berubah'
            ], 400);
        }

        try {
            $file_list = [];
            if ($request->file('file_upload_form')) {
                $file = $request->file('file_upload_form');

                foreach ($file as $key => $value) {
                    $path = Storage::disk('s3')->putFile('', $value);
                    $file_list[] = $path;
                }
            }

            DB::beginTransaction();

            $data_update = [
                'status_id' => $request->status_form,
                'assign_to' => json_encode($request->assign_to),
            ];
            if ($request->filled('eta_form')) {
                $data_update['tanggal_estimasi'] = Carbon::createFromFormat('d-m-Y', $request->eta_form)->format('Y-m-d');
            }
            $cek_permintaan->update($data_update);

            $insert_history = History_permintaan::create([
                'permintaan_id' => $request->permintaan_id,
                'status_id' =>  $request->status_form,
                'keterangan' => $request->keterangan,
                'user_input' => session('user_id') ?? -1,
                'file' => json_encode($file_list)
            ]);

            DB::commit();

            return response()->json([
                'status' => true,
                'data' => ['history_id' => $insert_history->id],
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

    public function get_history(Request $request)
    {
        $detail_permintaan = Permintaan::find($request->id);
        if (!$detail_permintaan) {
            return response()->json([
                'status' => false,
                'data' => null,
                'msg' => 'Data tidak ditemukan'
            ], 404);
        }

        $history = History_permintaan::with(['status', 'permintaan', 'user'])->where('permintaan_id', $request->id)->orderBy('created_at', 'asc')->get()->toArray();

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

    public function dashboard_komplain()
    {
        $data['title'] = 'Dashboard Komplain';

        // Filter seluruh statistik dashboard berdasarkan bulan yang dipilih.
        $bulan = request('bulan');
        if (!$bulan || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) {
            $bulan = now()->format('Y-m');
        }
        $startDate = Carbon::createFromFormat('!Y-m', $bulan);
        $endDateExclusive = $startDate->copy()->addMonth();
        $monthQuery = fn () => Permintaan_komplain::where('created_at', '>=', $startDate)
            ->where('created_at', '<', $endDateExclusive);

        // 1. Total komplain pada bulan terpilih, dipisahkan berdasarkan tahap alur.
        $data['total_hari_ini'] = [
            'dibuat' => $monthQuery()->where('status_id', 1)->count(),
            // Status Proses yang sudah diulas sedang menunggu teknisi menyelesaikan tiket.
            'proses' => $monthQuery()->where('status_id', 2)->whereNotNull('ulasan_at')->count(),
            'pending' => $monthQuery()->where('status_id', 3)->count(),
            // Ulasan user diberikan saat status Proses; hitung yang belum diulas secara terpisah.
            'menunggu_ulasan' => $monthQuery()->where('status_id', 2)->whereNull('ulasan_at')->count(),
            'selesai' => $monthQuery()->whereIn('status_id', [4, 7])->count(),
            'total' => $monthQuery()->count(),
        ];

        // 2. Performa teknisi per hari (untuk bulan yang dipilih)
        $data['teknisi_performa'] = DB::select("
            SELECT
                u.id,
                u.name,
                COUNT(DISTINCT pk.id) AS total_komplain,
                ROUND(AVG(pk.rating)::numeric, 2) AS rating_rata_rata,
                COUNT(DISTINCT pk.id) FILTER (WHERE pk.rating IS NOT NULL) AS jumlah_ulasan,
                COUNT(*) FILTER (
                    WHERE ak.proses_at - pk.created_at < INTERVAL '15 minutes'
                ) AS kurang_15_menit,
                COUNT(*) FILTER (
                    WHERE ak.proses_at - pk.created_at >= INTERVAL '15 minutes'
                ) AS lebih_15_menit,
                COUNT(*) FILTER (
                    WHERE ak.selesai_at - pk.proses_at < INTERVAL '30 minutes'
                ) AS proses_kurang_30_menit,
                COUNT(*) FILTER (
                    WHERE ak.selesai_at - pk.proses_at >= INTERVAL '30 minutes'
                ) AS proses_lebih_30_menit
            FROM assign_komplains AS ak
            LEFT JOIN permintaan_komplains AS pk ON ak.permintaan_id = pk.id
            LEFT JOIN users AS u ON u.id = ak.user_id
            WHERE pk.status_id IN (4, 7)
              AND pk.created_at >= ?
              AND pk.created_at < ?
              AND ak.is_end = 1
            GROUP BY u.id, u.name
            ORDER BY total_komplain DESC
        ", [$startDate, $endDateExclusive]);

        // 3. Ranking teknisi bulanan (target 60 per orang)
        $data['teknisi_ranking'] = DB::select("
            SELECT
                u.id,
                u.name,
                COUNT(DISTINCT pk.id) AS total_komplain,
                ROUND(AVG(pk.rating)::numeric, 2) AS rating_rata_rata,
                COUNT(DISTINCT pk.id) FILTER (WHERE pk.rating IS NOT NULL) AS jumlah_ulasan,

                CASE
                    WHEN u.id IN (15, 12, 11, 10, 8) THEN 60
                    WHEN u.id IN (14, 13, 9) THEN 30
                    ELSE 60
                END AS target,

                ROUND(
                    (
                        COUNT(DISTINCT pk.id)::decimal /
                        CASE
                            WHEN u.id IN (15, 12, 11, 10, 8) THEN 60
                            WHEN u.id IN (14, 13, 9) THEN 30
                            ELSE 60
                        END
                    ) * 100,
                    1
                ) AS persentase,

                CASE
                    WHEN COUNT(DISTINCT pk.id) >=
                        CASE
                            WHEN u.id IN (15, 12, 11, 10, 8) THEN 60
                            WHEN u.id IN (14, 13, 9) THEN 30
                            ELSE 60
                        END
                    THEN 'Tercapai'
                    ELSE 'Belum Tercapai'
                END AS status_target

            FROM assign_komplains AS ak

            LEFT JOIN permintaan_komplains AS pk
                ON ak.permintaan_id = pk.id

            LEFT JOIN users AS u
                ON u.id = ak.user_id

            WHERE pk.status_id IN (4, 7)
                AND pk.created_at >= ?
                AND pk.created_at < ?
                AND ak.is_end = 1

            GROUP BY u.id, u.name

            ORDER BY total_komplain DESC
            ", [$startDate, $endDateExclusive]);

        $data['bulan'] = $bulan;

        return view('admin.permintaan.dashboard_komplain', $data);
    }

    public function send_email(Request $request)
    {
        $get_history = History_permintaan::with(['permintaan', 'status'])->find($request->id);

        if (!$get_history) {
            return response()->json([
                'status' => false,
                'data' => null,
                'msg' => 'Data tidak ditemukan'
            ], 404);
        }

        try {
            Mail::to($get_history->permintaan->email)->send(new SendMail($get_history));
            $get_history->update([
                'is_send_email' => 1
            ]);

            return response()->json([
                'status' => true,
                'data' => null,
                'msg' => 'Email berhasil terkirim'
            ], 200);
        } catch (\Exception $e) {
            Email_error_log::create([
                'email_tujuan' => $get_history->permintaan->email,
                'history_id' => $get_history->id,
                'error' => $e->getMessage()
            ]);
            return response()->json([
                'status' => false,
                'data' => null,
                'msg' => 'Data gagal diupdate',
                'msg_dev' => $e->getMessage()
            ], 500);
        }
    }
}
