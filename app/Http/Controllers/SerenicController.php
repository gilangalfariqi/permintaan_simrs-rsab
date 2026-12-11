<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

class SerenicController extends Controller
{
    public function index(){
        return view('admin.serenic.index');
    }

    public function send(string $action)
    {
        $endpoints = [
            'prerequisites' => 'prerequisites',
            'new-ecounter' => 'new-ecounter',
            'completed-ecounter' => 'completed-ecounter',
        ];

        abort_unless(isset($endpoints[$action]), 404);

        $url = rtrim(config('services.serenic.base_url'), '/')
            . '/service/serenic/v2/' . $endpoints[$action];

        try {
            $response = Http::connectTimeout(10)
                ->timeout(120)
                ->acceptJson()
                ->get($url);

            return response()->json([
                'success' => $response->successful(),
                'status_code' => $response->status(),
                'body' => mb_substr($response->body(), 0, 10000),
            ], $response->successful() ? 200 : 502);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Tidak dapat menghubungi layanan Serenic. Periksa koneksi atau log server.',
            ], 502);
        }
    }

    public function unsentEncounters(Request $request)
    {
        $validated = Validator::make($request->all(), [
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'page' => 'sometimes|integer|min:1',
            'search' => 'nullable|string|max:100',
        ])->validate();

        $query = DB::connection('dbSmartv1')
            ->table('pasiendaftar_t as pd')
            ->leftJoin('store_encounter as se', 'pd.norec', '=', 'se.norec')
            ->selectRaw('pd.tglregistrasi::date as tglregistrasi')
            ->addSelect('pd.noregistrasi', 'pd.norec', 'pd.objectkelompokpasienlastfk', 'pd.statusenabled')
            ->selectSub(function ($query) {
                $query->from('pemakaianasuransi_t as pa')
                    ->selectRaw("COALESCE(MAX(CASE WHEN UPPER(pa.nosep) LIKE '%BATAL%' THEN TRIM(pa.nosep) END), MAX(NULLIF(TRIM(pa.nosep), '')))")
                    ->whereColumn('pa.noregistrasifk', 'pd.norec');
            }, 'nosep')
            ->where('pd.statusenabled', true)
            ->where('pd.objectkelompokpasienlastfk', 2)
            ->whereNull('se.id')
            ->whereRaw('pd.tglregistrasi::date BETWEEN ? AND ?', [$validated['start_date'], $validated['end_date']]);

        $search = trim($validated['search'] ?? '');
        if ($search !== '') {
            $term = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $query->where(function ($query) use ($term) {
                $query->where('pd.noregistrasi', 'ILIKE', $term)
                    ->orWhereRaw('pd.norec::text ILIKE ?', [$term])
                    ->orWhereExists(function ($query) use ($term) {
                        $query->selectRaw('1')
                            ->from('pemakaianasuransi_t as search_pa')
                            ->whereColumn('search_pa.noregistrasifk', 'pd.norec')
                            ->where('search_pa.nosep', 'ILIKE', $term);
                    });
            });
        }

        $data = $query
            ->orderByDesc('pd.tglregistrasi')
            ->orderByDesc('pd.norec')
            ->simplePaginate(20);

        return response()->json([
            'data' => $data->items(),
            'page' => $data->currentPage(),
            'has_more' => $data->hasMorePages(),
        ]);
    }

    public function postEncounter(Request $request)
    {
        $validated = $request->validate([
            'noregistrasi' => 'required|array|min:1|max:20',
            'noregistrasi.*' => 'required|string|max:50|distinct',
        ]);

        $registrations = array_values($validated['noregistrasi']);
        $eligible = DB::connection('dbSmartv1')
            ->table('pasiendaftar_t as pd')
            ->leftJoin('store_encounter as se', 'pd.norec', '=', 'se.norec')
            ->whereIn('pd.noregistrasi', $registrations)
            ->where('pd.statusenabled', true)
            ->where('pd.objectkelompokpasienlastfk', 2)
            ->whereExists(function ($query) {
                $query->selectRaw('1')
                    ->from('pemakaianasuransi_t as pa')
                    ->whereColumn('pa.noregistrasifk', 'pd.norec')
                    ->whereRaw("TRIM(pa.nosep) <> ''")
                    ->whereRaw("UPPER(pa.nosep) NOT LIKE '%BATAL%'");
            })
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('pemakaianasuransi_t as canceled_pa')
                    ->whereColumn('canceled_pa.noregistrasifk', 'pd.norec')
                    ->whereRaw("UPPER(canceled_pa.nosep) LIKE '%BATAL%'");
            })
            ->whereNull('se.id')
            ->distinct()
            ->pluck('pd.noregistrasi')
            ->all();

        $invalid = array_values(array_diff($registrations, $eligible));
        if ($invalid) {
            return response()->json([
                'success' => false,
                'message' => 'Sebagian registrasi tidak ditemukan, No. SEP belum ada atau dibatalkan, atau sudah tercatat di store_encounter. Muat ulang daftar dan coba lagi.',
                'invalid_registrations' => $invalid,
            ], 422);
        }

        $fields = [];
        foreach ($registrations as $index => $registration) {
            $fields["noregistrasi[{$index}]"] = $registration;
        }

        try {
            $response = Http::connectTimeout(10)
                ->timeout(120)
                ->acceptJson()
                ->asMultipart()
                ->post(rtrim(config('services.serenic.base_url'), '/') . '/service/serenic/v2/new-ecounter', $fields);

            return response()->json([
                'success' => $response->successful(),
                'status_code' => $response->status(),
                'body' => mb_substr($response->body(), 0, 10000),
            ], $response->successful() ? 200 : 502);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Tidak dapat menghubungi layanan Serenic. Periksa koneksi atau log server.',
            ], 502);
        }
    }

    public function postUpdateEncounter(Request $request)
    {
        $validated = $request->validate([
            'encounter' => 'required|string|max:255',
            'note_rujukan' => 'nullable|string|max:1000',
        ]);

        $fields = ['encounter[0]' => $validated['encounter']];
        if (!empty($validated['note_rujukan'])) {
            $fields['note_rujukan'] = $validated['note_rujukan'];
        }

        try {
            $response = Http::connectTimeout(10)
                ->timeout(120)
                ->acceptJson()
                ->asMultipart()
                ->post(rtrim(config('services.serenic.base_url'), '/') . '/service/serenic/v2/update-ecounter', $fields);

            return response()->json([
                'success' => $response->successful(),
                'status_code' => $response->status(),
                'body' => mb_substr($response->body(), 0, 10000),
            ], $response->successful() ? 200 : 502);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Tidak dapat menghubungi layanan Serenic. Periksa koneksi atau log server.',
            ], 502);
        }
    }

    public function data(Request $request)
    {
        $defaultEnd = Carbon::today();

        $startDate = $request->input('start_date')
            ?: $defaultEnd->copy()->subDays(10)->toDateString();

        $endDate = $request->input('end_date')
            ?: $defaultEnd->toDateString();

        $validator = Validator::make([
            'start_date' => $startDate,
            'end_date' => $endDate,
        ], [
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'required|date_format:Y-m-d',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Gunakan format tanggal YYYY-MM-DD.',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($startDate > $endDate) {
            return response()->json([
                'message' => 'Tanggal akhir harus sama dengan atau setelah tanggal awal.',
            ], 422);
        }

        $tanggalPush = 'CAST(li.push_datetime AS DATE)';

        $data = DB::connection('dbSmartv1')
            ->table('logging.log_integrasi as li')
            ->select('li.ws_service_name')
            ->selectRaw("$tanggalPush AS tanggal_push")
            ->selectRaw("
                COUNT(*) AS jumlah_dikirim,
                COUNT(*) FILTER (
                    WHERE LOWER(TRIM(li.json_payload->>'status')) = 'success'
                ) AS jumlah_success,
                COUNT(*) FILTER (
                    WHERE LOWER(TRIM(li.json_payload->>'status')) = 'error'
                ) AS jumlah_error,
                COUNT(*) FILTER (
                    WHERE COALESCE(LOWER(TRIM(li.json_payload->>'status')), '') NOT IN ('success', 'error')
                ) AS jumlah_unknown
            ")
            ->whereRaw("$tanggalPush BETWEEN ? AND ?", [$startDate, $endDate])
            ->groupBy('li.ws_service_name', DB::raw($tanggalPush))
            ->orderBy('tanggal_push', 'asc')
            ->orderByDesc('jumlah_error')
            ->orderByDesc('jumlah_unknown')
            ->orderBy('li.ws_service_name', 'asc')
            ->simplePaginate(20);

        return response()->json([
            'data' => $data->items(),
            'page' => $data->currentPage(),
            'has_more' => $data->hasMorePages(),
        ]);
    }

    public function detail(Request $request)
    {
        $validated = $request->validate([
            'service' => 'required|string|max:255',
            'date' => 'required|date_format:Y-m-d',
            'page' => 'sometimes|integer|min:1',
            'search' => 'nullable|string|max:100',
        ]);

        $query = DB::connection('dbSmartv1')
            ->table('logging.log_integrasi as li')
            ->select('li.push_datetime', 'li.json_payload', 'p.nocm', 'pt.noregistrasi')
            ->leftJoin('public.pasiendaftar_t as pt', 'pt.norec', '=', 'li.encounter')
            ->leftJoin('public.pasien_m as p', 'pt.nocmfk', '=', 'p.id')
            ->where('li.ws_service_name', $validated['service'])
            ->whereRaw('CAST(li.push_datetime AS DATE) = ?', [$validated['date']]);

        $search = trim($validated['search'] ?? '');
        if ($search !== '') {
            $term = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $query->where(function ($query) use ($term) {
                $query->where('p.nocm', 'ILIKE', $term)
                    ->orWhere('pt.noregistrasi', 'ILIKE', $term);
            });
        }

        $logs = $query
            ->orderByRaw("CASE
                WHEN LOWER(TRIM(li.json_payload->>'status')) = 'error' THEN 0
                WHEN LOWER(TRIM(li.json_payload->>'status')) = 'success' THEN 2
                ELSE 1
            END")
            ->orderBy('li.push_datetime', 'desc')
            ->simplePaginate(20);

        return response()->json([
            'data' => $logs->items(),
            'page' => $logs->currentPage(),
            'has_more' => $logs->hasMorePages(),
        ]);
    }
}
