@extends('template.layout_admin')
@section('content')
    <div class="row mb-3">
        <div class="col-md-3">
            <div class="card card-bordered h-100">
                <!-- Header -->
                <div class="card-header align-items-center justify-content-between">
                    <h3 class="card-title mb-0">
                        Monitoring SmartV1
                    </h3>

                    <a href="http://172.16.44.35:5088/"
                    target="_blank"
                    class="btn btn-sm btn-primary">
                        Apache
                    </a>
                </div>

                <!-- Body -->
                <div class="card-body">
                    <!-- Status Section -->
                    <div class="d-flex align-items-center mb-5">
                        <div class="symbol symbol-45px me-4">
                            <span class="symbol-label bg-light-secondary" id="icon-bg-smartv1">
                                <i class="ki-duotone ki-loading fs-2 text-muted" id="icon-smartv1"></i>
                            </span>
                        </div>

                        <div class="flex-grow-1">
                            <div class="fw-bold fs-5" id="status-smartv1">
                                Checking...
                            </div>
                            <div class="text-muted fs-7" id="last-check-smartv1">
                                -
                            </div>
                        </div>
                    </div>

                    <!-- Divider -->
                    <div class="separator separator-dashed my-4"></div>

                    <!-- Info -->
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted fs-7">Status Code</span>
                        <span class="fw-semibold" id="code-smartv1">-</span>
                    </div>

                    <div class="d-flex justify-content-between">
                        <span class="text-muted fs-7">Latency</span>
                        <span class="fw-semibold" id="latency-smartv1">-</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card card-bordered h-100">
                <!-- Header -->
                <div class="card-header align-items-center justify-content-between">
                    <h3 class="card-title mb-0">
                        Monitoring DATOL
                    </h3>
                </div>

                <!-- Body -->
                <div class="card-body">
                    <!-- Status Section -->
                    <div class="d-flex align-items-center mb-5">
                        <div class="symbol symbol-45px me-4">
                            <span class="symbol-label bg-light-secondary" id="icon-bg-datol">
                                <i class="ki-duotone ki-loading fs-2 text-muted" id="icon-datol"></i>
                            </span>
                        </div>

                        <div class="flex-grow-1">
                            <div class="fw-bold fs-5" id="status-datol">
                                Checking...
                            </div>
                            <div class="text-muted fs-7" id="last-check-datol">
                                -
                            </div>
                        </div>
                    </div>

                    <!-- Divider -->
                    <div class="separator separator-dashed my-4"></div>

                    <!-- Info -->
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted fs-7">Status Code</span>
                        <span class="fw-semibold" id="code-datol">-</span>
                    </div>

                    <div class="d-flex justify-content-between">
                        <span class="text-muted fs-7">Latency</span>
                        <span class="fw-semibold" id="latency-datol">-</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card card-bordered h-100">
                <!-- Header -->
                <div class="card-header align-items-center justify-content-between">
                    <h3 class="card-title mb-0">
                        Monitoring Java(P)
                    </h3>
                </div>

                <!-- Body -->
                <div class="card-body">
                    <!-- Status Section -->
                    <div class="d-flex align-items-center mb-5">
                        <div class="symbol symbol-45px me-4">
                            <span class="symbol-label bg-light-secondary" id="icon-bg-javap">
                                <i class="ki-duotone ki-loading fs-2 text-muted" id="icon-javap"></i>
                            </span>
                        </div>

                        <div class="flex-grow-1">
                            <div class="fw-bold fs-5" id="status-javap">
                                Checking...
                            </div>
                            <div class="text-muted fs-7" id="last-check-javap">
                                -
                            </div>
                        </div>
                    </div>

                    <!-- Divider -->
                    <div class="separator separator-dashed my-4"></div>

                    <!-- Info -->
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted fs-7">Status Code</span>
                        <span class="fw-semibold" id="code-javap">-</span>
                    </div>

                    <div class="d-flex justify-content-between">
                        <span class="text-muted fs-7">Latency</span>
                        <span class="fw-semibold" id="latency-javap">-</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card card-bordered h-100">
                <!-- Header -->
                <div class="card-header align-items-center justify-content-between">
                    <h3 class="card-title mb-0">
                        Monitoring Java(S)
                    </h3>
                </div>

                <!-- Body -->
                <div class="card-body">
                    <!-- Status Section -->
                    <div class="d-flex align-items-center mb-5">
                        <div class="symbol symbol-45px me-4">
                            <span class="symbol-label bg-light-secondary" id="icon-bg-javas">
                                <i class="ki-duotone ki-loading fs-2 text-muted" id="icon-javas"></i>
                            </span>
                        </div>

                        <div class="flex-grow-1">
                            <div class="fw-bold fs-5" id="status-javas">
                                Checking...
                            </div>
                            <div class="text-muted fs-7" id="last-check-javas">
                                -
                            </div>
                        </div>
                    </div>

                    <!-- Divider -->
                    <div class="separator separator-dashed my-4"></div>

                    <!-- Info -->
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted fs-7">Status Code</span>
                        <span class="fw-semibold" id="code-javas">-</span>
                    </div>

                    <div class="d-flex justify-content-between">
                        <span class="text-muted fs-7">Latency</span>
                        <span class="fw-semibold" id="latency-javas">-</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card card-bordered mb-10">
    <!--begin::Card header-->
    <div class="card-header">
        <div class="card-title">
            <h3 class="card-label">Monitoring Database SMART</h3>
        </div>
    </div>

    <!--begin::Card body-->
    <div class="card-body">
        <!--begin::Row-->
        {{-- Top Metrics  --}}
        <div class="row g-6 mb-8">
            <!--begin::Col-->
            <div class="col-12 col-md-4">
                <!--begin::Card-->
                <div class="card bg-light-primary h-100">
                    <div class="card-body d-flex align-items-center justify-content-between">
                        <div>
                            <div class="text-muted fw-semibold mb-1">Cek Status</div>
                            <div class="fs-2 fw-bold" id='status_code'>
                            </div>
                            <div class="text-muted small">
                                Terakhir update: <span id="last_updated"></span>
                            </div>
                        </div>

                    </div>
                </div>
                <!--end::Card-->
            </div>
            <!--begin::Col-->

            <!--end::Col-->
            <div class="col-12 col-md-4">
                <!--begin::Card-->
                <div class="card bg-light-primary h-100">
                    <div class="card-body d-flex align-items-center justify-content-between">
                        <div>
                            <div class="text-muted fw-semibold mb-1">Total Koneksi Active</div>
                            <div class="fs-2 fw-bold" id='total_koneksi'>
                            </div>
                        </div>

                    </div>
                </div>
                <!--end::Card-->
            </div>
            <!--begin::Col-->

            <!--end::Col-->
            <div class="col-12 col-md-4">
                <!--begin::Card-->
                <div class="card bg-light-primary h-100">
                    <div class="card-body d-flex align-items-center justify-content-between">
                        <div>
                            <div class="text-muted fw-semibold mb-1">Query berjalan diatas 2 menit</div>
                            <div class="fs-2 fw-bold" id='over_2min_query'>
                            </div>
                        </div>

                    </div>
                </div>
                <!--end::Card-->
            </div>
            <!--end::Col-->
        </div>
        <!--end::Row-->
        <div class="row g-6 mb-8">
            <div class="col-12">
                <div class="table-responsive">
                    <div class="justify-content-between align-items-center mt-4">
                        <div>
                            <button
                                type="button"
                                class="btn btn-info text-white"
                                onclick="cancelLongRunning('60')">
                                Cancel All Query &gt; 1 Menit
                            </button>
                            <button
                                type="button"
                                class="btn btn-warning text-black"
                                onclick="cancelLongRunning('120')">
                                Cancel All Query &gt; 2 Menit
                            </button>
                            <button
                                type="button"
                                class="btn btn-danger text-white"
                                onclick="cancelAllLongRunning()">
                                Cancel All
                            </button>
                        </div>

                        <small class="text-muted">
                            <ul>
                                <li>
                                     Berlaku hanya untuk query <b>active</b> dengan durasi &gt; 120 detik
                                </li>
                                <li>
                                     Berlaku hanya semua query <b>active</b>
                                </li>
                            </ul>
                        </small>
                    </div>

                    <table id="table_open" class="table table-row-bordered gy-5">
                        <thead>
                            <tr>
                                <th>Name DB</th>
                                <th>Usename</th>
                                <th>Client Address</th>
                                <th>Pid</th>
                                <th>Duration</th>
                                <th>Status</th>
                                <th>Query</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                    </table>
                    <div class="alert alert-info mt-3">
                        <strong class="text-black">Penjelasan:</strong>
                        <ul class="mb-0 ps-3 text-black">
                            <li>Data di atas menampilkan <b>query yang sedang berjalan (active)</b>.</li>
                            <li>Tombol <b>Cancel All Query &gt; 1 Menit</b> akan menghentikan
                                <b>SEMUA query</b> yang berjalan lebih dari <b>60 detik</b>.</li>
                            <li>Tombol <b>Cancel All Query &gt; 2 Menit</b> akan menghentikan
                                <b>SEMUA query</b> yang berjalan lebih dari <b>120 detik</b>.</li>
                            <li>Cancel <b>tidak memutus koneksi database</b>, hanya menghentikan query.</li>
                        </ul>
                    </div>

                    <div class="alert alert-warning text-black">
                        <strong>Peringatan:</strong>
                        <ul class="mb-0 ps-3">
                            <li>Gunakan fitur ini hanya jika terjadi <b>query macet / blocking</b>.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!--end::Card body-->
</div>
@endsection
@section('custom_js')
<script>

    var tblActivity = null;
    var timerActivity = null;
    var loadingActivity = false;

    function humanDuration(sec){
        sec = parseInt(sec || 0, 10);
        if (sec < 60) return sec + 's';

        var m = Math.floor(sec / 60);
        var s = sec % 60;
        if (m < 60) return m + 'm ' + s + 's';

        var h = Math.floor(m / 60);
        var rm = m % 60;
        return h + 'h ' + rm + 'm';
    }

    function initActivityTable(){
        tblActivity = $('#table_open').DataTable({
            processing: true,
            paging: true,
            pageLength: 10,
            searching: true,
            ordering: false,
            ajax: {
                url: '/admin/monitoring',
                dataSrc: function(json){
                    document.getElementById('status_code').innerText = json.status_code ?? 200;
                    document.getElementById('total_koneksi').innerText = json.active_total ?? 0;
                    document.getElementById('over_2min_query').innerText = json.active_over_2min ?? 0;
                    document.getElementById('last_updated').innerText = json.last_updated ?? 0;
                    return json.data || [];
                },
                error: function (xhr, error, thrown) {
                    if (xhr.status === 401 || xhr.status === 419) {
                        window.location.reload();
                    }
                }
            },
            columns: [
                { data: 'datname', title: 'DB' },
                { data: 'usename', title: 'User' },
                { data: 'client_addr', title: 'Client IP', defaultContent: '-' },
                { data: 'pid', title: 'PID' },
                {
                    data: 'duration_seconds',
                    title: 'Durasi',
                    render: function(d){ return humanDuration(d); }
                },
                { data: 'state', title: 'State' },
                {
                    data: 'query',
                    title: 'Query',
                    render: function(d){
                        var safe = $('<div/>').text(d || '').html();
                        return `
                            <code style="white-space:pre-wrap;
                                         display:block;
                                         max-height:120px;
                                         overflow:auto;">
                                ${safe}
                            </code>`;
                    }
                },
                {
                    data: null,
                    title: 'Action',
                    searchable: false,
                    render: function(row){
                    return `
                        <button type="button"
                        class="btn btn-sm btn-danger btn-kill" onclick="cancelConnection(${row.pid})">
                        Cancel
                        </button>`;
                    }
                }
            ],
            rowCallback: function(row, data){
                // reset dulu (penting saat redraw)
                $(row).removeClass('table-warning table-danger');

                var sec = parseInt(data.duration_seconds || 0, 10);

                if (sec >= 120) {
                    $(row).addClass('table-danger');   // > 2 menit merah
                } else if (sec >= 60) {
                    $(row).addClass('table-warning');  // > 1 menit kuning
                }
            },

        });
    }

    function reloadActivity(){
        if (!tblActivity) return;
        if (loadingActivity) return;

        loadingActivity = true;
        const y = window.scrollY;

        tblActivity.ajax.reload(function(){
            loadingActivity = false;
            window.scrollTo(0, y);
        }, false);
    }

    function startActivityPolling(){
        if (timerActivity) return;

        $('#autoStatus').text('ON');
        reloadActivity();
        timerActivity = setInterval(reloadActivity, 5000); // 10 detik
    }

    function stopActivityPolling(){
        if (!timerActivity) return;

        clearInterval(timerActivity);
        timerActivity = null;
        $('#autoStatus').text('OFF');
    }

    function cancelConnection(pid){
        if(!confirm(`Cancel connection PID ${pid}?`)) return;
            $.ajax({
                url: `/admin/cancel/${pid}`,
                method:'POST',
                dataType: 'json',
                headers:{
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                beforeSend:function(){
                    toastr.info('Menghentikan koneksi ...');
                },
                success:function(res){
                    if(res.ok){
                        toastr.success(`PID ${pid} berhasil diCancel`)
                        tblActivity.ajax.reload(null, false);
                    }else{
                        toastr.warning(res.message || 'Gagal Cancel')
                    }
                },
                error:function(xhr){
                    toastr.error(xhr.responseJSON?.message || 'Error server')
                }
            })
    }

    function cancelTwoMinLongRunning(){
        if(!confirm('Cancel SEMUA query yang berjalan lebih dari 2 menit?')) return;

        $.ajax({
            url: '/admin/monitoring-cancel-twomin',
            type: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            data: {
                min_seconds: 120
            },
            beforeSend: function(){
                toastr.info('Membatalkan query yang berjalan lama...');
            },
            success: function(res){
                if(res.ok){
                    toastr.success(
                        `Cancel selesai. ${res.canceled_count} query dibatalkan`
                    );
                    tblActivity.ajax.reload(null, false);
                } else {
                    toastr.warning(res.message || 'Gagal cancel query');
                }
            },
            error: function(xhr){
                toastr.error(xhr.responseJSON?.message || 'Terjadi kesalahan');
            }
        });
    }
    function cancelLongRunning(variable){

        if(!confirm(`Cancel SEMUA query yang berjalan lebih dari ${variable} detik?`)) return;

        $.ajax({
            url: `/admin/monitoring-cancel-twomin`,
            type: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            data: {
                min_seconds: variable
            },
            beforeSend: function(){
                toastr.info('Membatalkan query yang berjalan lama...');
            },
            success: function(res){
                if(res.ok){
                    toastr.success(
                        `Cancel selesai. ${res.canceled_count} query dibatalkan`
                    );
                    tblActivity.ajax.reload(null, false);
                } else {
                    toastr.warning(res.message || 'Gagal cancel query');
                }
            },
            error: function(xhr){
                toastr.error(xhr.responseJSON?.message || 'Terjadi kesalahan');
            }
        });
    }

    function cancelAllLongRunning(){
        if(!confirm('Cancel semua query yang berjalan')) return;
        $.ajax({
            url: '/admin/monitoring-cancel-all',
            type: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            data: {
                limit: 1000
            },
            beforeSend: function(){
                toastr.info('Membatalkan query yang berjalan lama...');
            },
            success: function(res){
                if(res.ok){
                    toastr.success(
                        `Cancel selesai. ${res.canceled_count} query dibatalkan`
                    );
                    tblActivity.ajax.reload(null, false);
                } else {
                    toastr.warning(res.message || 'Gagal cancel query');
                }
            },
            error: function(xhr){
                toastr.error(xhr.responseJSON?.message || 'Terjadi kesalahan');
            }
        });
    }
    // INIT
    $(document).ready(function(){
        initActivityTable();
        startActivityPolling();

        // stop polling saat tab tidak aktif
        document.addEventListener('visibilitychange', function(){
            if (document.hidden) stopActivityPolling();
            else startActivityPolling();
        });
    });


    // cek health smart
   function resetHealthUI({ statusEl, iconBgEl, iconEl }) {
        statusEl.className = 'fw-bold fs-5';
        iconBgEl.classList.remove(
            'bg-light-success',
            'bg-light-warning',
            'bg-light-danger',
            'bg-light-secondary'
        );
        iconEl.className = 'ki-duotone fs-2';
        }

        function renderHealth(health, els, opts = {}) {
        const latencyWarnMs = opts.latencyWarnMs ?? 2000;

        const {
            statusEl, codeEl, latencyEl, timeEl,
            iconBgEl, iconEl
        } = els;

        codeEl.innerText = health?.status_code ?? '-';
        latencyEl.innerText = health?.latency_ms != null ? `${health.latency_ms} ms` : '-';
        timeEl.innerText = `Last check: ${health?.checked_at ?? '-'}`;

        resetHealthUI({ statusEl, iconBgEl, iconEl });

        const code = health?.status_code ?? 0;
        const latency = health?.latency_ms ?? 999999;
        const ok = !!health?.is_ok;

        if (ok && latency < latencyWarnMs) {
            statusEl.innerText = 'SEHAT';
            statusEl.classList.add('text-success');
            iconBgEl.classList.add('bg-light-success');
            iconEl.classList.add('ki-shield-tick', 'text-success');
            return;
        }

        if (code === 0 || code >= 500) {
            statusEl.innerText = 'DOWN';
            statusEl.classList.add('text-danger');
            iconBgEl.classList.add('bg-light-danger');
            iconEl.classList.add('ki-cross-circle', 'text-danger');
            return;
        }

        statusEl.innerText = 'WARNING';
        statusEl.classList.add('text-warning');
        iconBgEl.classList.add('bg-light-warning');
        iconEl.classList.add('ki-warning-2', 'text-warning');
    }

    function setHealthError(els, msg = 'ERROR') {
        els.statusEl.innerText = msg;
        els.statusEl.className = 'fw-bold fs-5 text-danger';
    }

    function getHealthEls(prefix) {
        return {
            statusEl:  document.getElementById(`status-${prefix}`),
            codeEl:    document.getElementById(`code-${prefix}`),
            latencyEl: document.getElementById(`latency-${prefix}`),
            timeEl:    document.getElementById(`last-check-${prefix}`),
            iconBgEl:  document.getElementById(`icon-bg-${prefix}`),
            iconEl:    document.getElementById(`icon-${prefix}`),
        };
    }

    async function loadHealth() {
        const smartEls = getHealthEls('smartv1');
        const datolEls = getHealthEls('datol');
        const javapEls = getHealthEls('javap');
        const javasEls = getHealthEls('javas');

        try {
            const res = await fetch('/admin/monitoring-smartv1', { cache: 'no-store' });
            const d = await res.json();
            renderHealth(d.smartV1, smartEls, { latencyWarnMs: 2000 });
            renderHealth(d.daftarOnline, datolEls, { latencyWarnMs: 2000 });
            renderHealth(d.monitoringJavaP, javapEls, { latencyWarnMs: 2000 });
            renderHealth(d.monitoringJavaS, javasEls, { latencyWarnMs: 2000 });
        } catch (e) {
            setHealthError(smartEls);
            setHealthError(datolEls);
            setHealthError(javapEls);
            setHealthError(javasEls);
        }
    }

    loadHealth();
    setInterval(loadHealth, 5000); // 5 detik


</script>
@endsection
