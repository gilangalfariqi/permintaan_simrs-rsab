<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class MonitoringSmartV1Controller extends Controller
{
    public function index(){
        return view('admin.monitoring_smartv1.index');
    }

    public function monitoringSmartV1(Request $request){
        $minSeconds = (int) $request->get('min_seconds', 0);
        $limit = (int) $request->get('limit', 50);
        $overSec = (int) $request->get('over_seconds', 120);

        if($limit < 1) $limit = 1;
        if($limit > 200) $limit = 200;
        if($minSeconds < 0) $minSeconds = 0;
        if($overSec < 1) $overSec = 120;

        $sql = "
        WITH base AS (
            SELECT
                a.datname,
                a.usename,
                a.application_name,
                a.client_addr::text AS client_addr,
                a.pid,
                a.state,
                a.query_start,
                EXTRACT(EPOCH FROM (now() - a.query_start))::int AS duration_seconds,
                left(a.query, 2000) AS query
            FROM pg_stat_activity a
            WHERE a.pid <> pg_backend_pid()
                AND a.state = 'active'
                AND a.query_start IS NOT NULL
                AND a.query NOT ILIKE '%autovacuum%'
        ),
        filtered AS (
            SELECT *
            FROM base
            WHERE duration_seconds >= ?
        ),
        top_list AS (
            SELECT *
            FROM filtered
            ORDER BY duration_seconds DESC
            LIMIT ?
        )
        SELECT
            (SELECT COUNT(*)::int FROM filtered) AS active_total,
            (SELECT COUNT(*)::int FROM filtered WHERE duration_seconds > ?) AS active_over_2min,
            (SELECT COALESCE(json_agg(top_list ORDER BY duration_seconds DESC), '[]'::json) FROM top_list) AS data
        ";

        $row = DB::connection('dbSmartv1')->selectOne($sql, [$minSeconds, $limit, $overSec]);

        return response()->json([
            'ok' => true,
            'status_code' => 200,
            'active_total' => $row->active_total ?? 0,
            'active_over_2min' => $row->active_over_2min ?? 0,
            'last_updated' => now()->format('d M Y H:i:s'),
            'data' => json_decode($row->data ?? '[]', true),
        ]);
    }

    public function cancelConnection($pid){
        if ($pid <= 0) {
            return response()->json(['ok' => false, 'message' => 'PID tidak valid'], 422);
        }
        $res = DB::connection('dbSmartv1')->selectOne("SELECT pg_cancel_backend(?) AS canceled", [$pid]);
        if (!$res || !$res->canceled) {
         return response()->json(['ok'=>false,'message'=>'Gagal cancel (permission / PID sudah selesai)'], 403);
        }
        return response()->json(['ok' => true, 'message' => 'Canceled']);
    }

    public function cancelConnectionTwoMin(Request $request){
         $minSeconds = (int) $request->get('min_seconds', 120);
         if ($minSeconds < 1) $minSeconds = 120;
         $rows = DB::connection('dbSmartv1')->select("
            SELECT pid
            FROM pg_stat_activity
            WHERE pid <> pg_backend_pid()
            AND state = 'active'
            AND query_start IS NOT NULL
            AND now() - query_start > (? * interval '1 second')
        ", [$minSeconds]);

        $canceled = 0;
        foreach ($rows as $row) {
            $res = DB::connection('dbSmartv1')->selectOne(
                "SELECT pg_cancel_backend(?) AS canceled",
                [$row->pid]
            );
            if ($res && $res->canceled) {
                $canceled++;
            }
        }

        return response()->json([
            'ok' => true,
            'canceled_count' => $canceled,
            'threshold_seconds' => $minSeconds
        ]);
    }

    public function cancelAllConnection(Request $request){
        $limit = (int) $request->get('limit', 1000);
        if ($limit < 1) $limit = 1;
        if ($limit > 1000) $limit = 1000;

        $rows = DB::connection('dbSmartv1')->select("
            SELECT pid
            FROM pg_stat_activity
            WHERE pid <> pg_backend_pid()
            AND state = 'active'
            AND query_start IS NOT NULL
            ORDER BY now() - query_start DESC
            LIMIT ?
        ", [$limit]);

        $pids = array_map(fn($r) => (int) $r->pid, $rows);

        $canceled = 0;
        foreach ($pids as $pid) {
            $res = DB::connection('dbSmartv1')->selectOne(
                "SELECT pg_cancel_backend(?) AS canceled",
                [$pid]
            );
            if ($res && $res->canceled) $canceled++;
        }

        return response()->json([
            'ok' => true,
            'mode' => 'cancel_all_active',
            'limit' => $limit,
            'canceled_count' => $canceled,
        ]);
    }

    public function cekHealthApps(){
        $apiSmart = 'https://smart.rsabhk.co.id/simrs_harkit/cek-health';
        $apiDaftarOnlineBe ='https://daftar.rsabhk.co.id/api/cek-health';

        $apiMonitoringJavaP = 'http://172.16.44.36:9082/jasamedika-sdm/sdm/cek-health?X-AUTH-TOKEN=eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzUxMiJ9.eyJzdWIiOiJTRE0ifQ.GQlaCrGA3Jvy7O-QnBy4jkQGHwPBWuFkA8aUSxM9c7dcEayxYWfZL6M_iWrWTOXPPuaF9DHBEKU98Pa6tKZjqw';

        $apiMonitoringJavaS ='http://172.16.44.33:9082/jasamedika-sdm/sdm/cek-health?X-AUTH-TOKEN=eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzUxMiJ9.eyJzdWIiOiJTRE0ifQ.GQlaCrGA3Jvy7O-QnBy4jkQGHwPBWuFkA8aUSxM9c7dcEayxYWfZL6M_iWrWTOXPPuaF9DHBEKU98Pa6tKZjqw';

        $smartV1 =$this->healthCheck($apiSmart, 8);
        $daftarOnline =$this->healthCheck($apiDaftarOnlineBe, 8);
        $monitoringJavaP = $this->healthCheck($apiMonitoringJavaP, 8);
        $monitoringJavaS = $this->healthCheck($apiMonitoringJavaS, 8);

        $payload =[
            'smartV1' => $smartV1,
            'daftarOnline' => $daftarOnline,
            'monitoringJavaP' => $monitoringJavaP,
            'monitoringJavaS' => $monitoringJavaS,
        ];
        return response()->json($payload);

    }

    private function healthCheck(string $url, int $timeoutSeconds = 8): array
    {
        $start = microtime(true);
        try {
            $res = Http::timeout($timeoutSeconds)
                ->acceptJson()
                ->get($url);

            $latencyMs = (microtime(true) - $start) * 1000;

            // json() kadang error kalau body bukan JSON valid, jadi amanin:
            $json = null;
            try {
                $json = $res->json();
            } catch (\Throwable $e) {
                $json = null;
            }

            return [
                'url'         => $url,
                'status_code' => $res->status(),
                'is_ok'       => $res->successful(),
                'latency_ms'  => (int) round($latencyMs),
                'body'        => $json ?? $res->body(),
                'checked_at'  => now()->toDateTimeString(),
            ];
        } catch (\Throwable $th) {
            $latencyMs = (microtime(true) - $start) * 1000;

            return [
                'url'         => $url,
                'status_code' => 0,
                'is_ok'       => false,
                'latency_ms'  => (int) round($latencyMs),
                'error'       => $th->getMessage(),
                'checked_at'  => now()->toDateTimeString(),
            ];
        }
    }

}
