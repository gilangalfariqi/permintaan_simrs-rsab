@extends('template.layout_admin')
@section('custom_css')
<style>
    .card-stats {
        transition: transform 0.2s;
        cursor: default;
    }

    .card-stats:hover {
        transform: translateY(-3px);
        box-shadow: 0 0.5rem 1.5rem rgba(0, 0, 0, 0.12);
    }

    .target-achieved {
        background-color: #d4edda;
        color: #155724;
        padding: 2px 10px;
        border-radius: 20px;
        font-weight: 600;
        font-size: 0.85rem;
    }

    .target-not-achieved {
        background-color: #f8d7da;
        color: #721c24;
        padding: 2px 10px;
        border-radius: 20px;
        font-weight: 600;
        font-size: 0.85rem;
    }

    .progress-thin {
        height: 6px;
    }

    .rank-badge {
        width: 32px;
        height: 32px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        font-weight: 700;
        font-size: 0.85rem;
    }

    .rank-1 {
        background: #ffd700;
        color: #000;
    }

    .rank-2 {
        background: #c0c0c0;
        color: #000;
    }

    .rank-3 {
        background: #cd7f32;
        color: #fff;
    }
</style>
@endsection

@section('content')
<!--begin::Alert Info-->
<div class="alert alert-dismissible bg-light-primary border border-primary d-flex flex-column flex-sm-row p-5 mb-8">
    <i class="ki-duotone ki-chart-line fs-2hx text-primary me-4 mb-5 mb-sm-0"><span class="path1"></span><span class="path2"></span><span class="path3"></span></i>
    <div class="d-flex flex-column pe-0 pe-sm-10">
        <h5 class="mb-1">Dashboard Monitoring Komplain IT</h5>
        <span>Ringkasan statistik komplain dan performa teknisi pada bulan yang dipilih.</span>
    </div>
</div>

<!-- Filter Bulan -->
<div class="mb-8">
    <form method="GET" action="/admin/dashboard_komplain" id="filterForm" class="row align-items-end g-3">
        <div class="col-auto">
            <label class="fw-semibold fs-6 mb-2">Periode Bulan</label>
            <input type="month" class="form-control form-control-sm" name="bulan" id="filter_bulan" value="{{ $bulan }}">
        </div>
        <div class="col-auto d-flex align-items-end">
            <button type="submit" class="btn btn-primary btn-sm">
                <i class="fa-solid fa-filter me-1"></i> Tampilkan
            </button>
        </div>
    </form>
</div>

<!-- Row 1: Stat Cards -->
<div class="row g-5 mb-8">
    <!-- Dibuat -->
    <div class="col-md-2 col-6">
        <div class="card card-stats border border-primary bg-light-primary">
            <div class="card-body text-center py-6">
                <i class="fa-solid fa-file-circle-plus fs-2x text-primary mb-3"></i>
                <span class="text-muted fw-semibold d-block">Dibuat</span>
                <span class="text-primary fw-boldest fs-2x">{{ $total_hari_ini['dibuat'] }}</span>
            </div>
        </div>
    </div>
    <!-- Proses -->
    <div class="col-md-2 col-6">
        <div class="card card-stats border border-info bg-light-info">
            <div class="card-body text-center py-6">
                <i class="fa-solid fa-gears fs-2x text-info mb-3"></i>
                <span class="text-muted fw-semibold d-block">Proses</span>
                <span class="text-info fw-boldest fs-2x">{{ $total_hari_ini['proses'] }}</span>
            </div>
        </div>
    </div>
    <!-- Pending -->
    <div class="col-md-2 col-6">
        <div class="card card-stats border border-warning bg-light-warning">
            <div class="card-body text-center py-6">
                <i class="fa-solid fa-clock fs-2x text-warning mb-3"></i>
                <span class="text-muted fw-semibold d-block">Pending</span>
                <span class="text-warning fw-boldest fs-2x">{{ $total_hari_ini['pending'] }}</span>
            </div>
        </div>
    </div>
    <!-- Selesai -->
    <div class="col-md-2 col-6">
        <div class="card card-stats border border-success bg-light-success">
            <div class="card-body text-center py-6">
                <i class="fa-solid fa-circle-check fs-2x text-success mb-3"></i>
                <span class="text-muted fw-semibold d-block">Menunggu Ulasan</span>
                <span class="text-success fw-boldest fs-2x">{{ $total_hari_ini['menunggu_ulasan'] }}</span>
            </div>
        </div>
    </div>
    <!-- Selesai (User) -->
    <div class="col-md-2 col-6">
        <div class="card card-stats border border-dark bg-light">
            <div class="card-body text-center py-6">
                <i class="fa-solid fa-user-check fs-2x text-dark mb-3"></i>
                <span class="text-muted fw-semibold d-block">Selesai</span>
                <span class="text-dark fw-boldest fs-2x">{{ $total_hari_ini['selesai'] }}</span>
            </div>
        </div>
    </div>
    <!-- Total Periode -->
    <div class="col-md-2 col-6">
        <div class="card card-stats border border-primary bg-light">
            <div class="card-body text-center py-6">
                <i class="fa-solid fa-calculator fs-2x text-primary mb-3"></i>
                <span class="text-muted fw-semibold d-block">Total Periode</span>
                <span class="text-primary fw-boldest fs-2x">{{ $total_hari_ini['total'] }}</span>
            </div>
        </div>
    </div>
</div>

<!-- Row 2: Performa Teknisi -->
<div class="card shadow-sm mb-8">
    <div class="card-header bg-white py-4">
        <h3 class="card-title fw-boldest">
            <i class="fa-solid fa-chart-simple text-primary me-2"></i>
            Performa Teknisi - {{ \Carbon\Carbon::parse($bulan.'-01')->translatedFormat('F Y') }}
        </h3>
        <span class="text-muted fs-7">Data berdasarkan komplain dengan status <strong>Selesai</strong></span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-row-bordered table-hover gy-4">
                <thead>
                    <tr class="fw-boldest text-gray-700">
                        <th class="text-center">No</th>
                        <th>Nama Teknisi</th>
                        <th class="text-center">Total Selesai</th>
                        <th class="text-center">Rating Rata-rata</th>
                        <th class="text-center">Jumlah Ulasan</th>
                        <th class="text-center">Proses < 15 Menit</th>
                        <th class="text-center">Proses &ge; 15 Menit</th>
                        <th class="text-center">Selesai < 30 Menit</th>
                        <th class="text-center">Selesai &ge; 30 Menit</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($teknisi_performa as $index => $t)
                    <tr>
                        <td class="text-center">{{ $index + 1 }}</td>
                        <td class="fw-bold">{{ $t->name }}</td>
                        <td class="text-center fw-bold">{{ $t->total_komplain }}</td>
                        <td class="text-center">{{ $t->rating_rata_rata ?? '—' }}</td>
                        <td class="text-center">{{ $t->jumlah_ulasan }}</td>
                        <td class="text-center">
                            <span class="badge badge-light-success">{{ $t->kurang_15_menit }}</span>
                        </td>
                        <td class="text-center">
                            <span class="badge badge-light-danger">{{ $t->lebih_15_menit }}</span>
                        </td>
                        <td class="text-center">
                            <span class="badge badge-light-success">{{ $t->proses_kurang_30_menit }}</span>
                        </td>
                        <td class="text-center">
                            <span class="badge badge-light-danger">{{ $t->proses_lebih_30_menit }}</span>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="9" class="text-center text-muted py-5">
                            <i class="fa-solid fa-inbox fs-2x d-block mb-2"></i>
                            Belum ada data komplain selesai pada bulan ini.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Row 3: Ranking Bulanan Teknisi -->
<div class="card shadow-sm">
    <div class="card-header bg-white py-4">
        <h3 class="card-title fw-boldest">
            <i class="fa-solid fa-trophy text-warning me-2"></i>
            Ranking Teknisi Bulanan - {{ \Carbon\Carbon::parse($bulan.'-01')->translatedFormat('F Y') }}
        </h3>
        <span class="text-muted fs-7">Target: <strong>60 komplain selesai</strong> per teknisi per bulan</span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-row-bordered table-hover gy-4">
                <thead>
                    <tr class="fw-boldest text-gray-700">
                        <th class="text-center" style="width: 60px;">Rank</th>
                        <th>Nama Teknisi</th>
                        <th class="text-center">Total Selesai</th>
                        <th class="text-center">Target</th>
                        <th class="text-center">Persentase</th>
                        <th class="text-center">Capaian</th>
                        <th>Progress</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($teknisi_ranking as $index => $t)
                    @php
                    $rankClass = $index < 3 ? 'rank-' . ($index + 1) : 'bg-light text-dark' ;
                        $isAchieved=$t->status_target === 'Tercapai';
                        $progressPercent = min($t->persentase, 100);
                        $progressColor = $isAchieved ? 'bg-success' : ($progressPercent >= 50 ? 'bg-warning' : 'bg-danger');
                        @endphp
                        <tr>
                            <td class="text-center">
                                <span class="rank-badge {{ $rankClass }}">
                                    {{ $index + 1 }}
                                </span>
                            </td>
                            <td class="fw-bold">{{ $t->name }}</td>
                            <td class="text-center fw-bold fs-5">{{ $t->total_komplain }}</td>
                            <td class="text-center">{{ $t->target }}</td>
                            <td class="text-center fw-bold">{{ $t->persentase }}%</td>
                            <td class="text-center">
                                <span class="{{ $isAchieved ? 'target-achieved' : 'target-not-achieved' }}">
                                    <i class="fa-solid {{ $isAchieved ? 'fa-check-circle' : 'fa-times-circle' }} me-1"></i>
                                    {{ $t->status_target }}
                                </span>
                            </td>
                            <td style="min-width: 150px;">
                                <div class="progress progress-thin">
                                    <div
                                        class="progress-bar {{ $progressColor }}"
                                        role="progressbar"
                                        style="width: {{ $progressPercent }}%;"
                                        aria-valuenow="{{ $progressPercent }}"
                                        aria-valuemin="0"
                                        aria-valuemax="100">
                                    </div>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-5">
                                <i class="fa-solid fa-inbox fs-2x d-block mb-2"></i>
                                Belum ada data untuk ranking bulan ini.
                            </td>
                        </tr>
                        @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@section('custom_js')
<script>
    // Auto-refresh setiap 30 detik
    setTimeout(function() {
        location.reload();
    }, 30000);
</script>
@endsection
