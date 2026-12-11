@extends('template.layout')
@section('custom_css')
<style>
    .text-expand {
        display: -webkit-box;
        -webkit-line-clamp: 3;
        /* jumlah baris */
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    .text-expand.expanded {
        -webkit-line-clamp: unset;
    }

</style>
@endsection
@section('content')

<div class="p-10">
    <div class="mb-10 d-flex align-items-end gap-3 overflow-auto pb-5">
        <div style="min-width: 15rem;">
            <label class="fw-semibold fs-6 mb-2">Tanggal Awal</label>
            <input type="text" class="form-control form-control-sm form-control-date" id="tanggal_awal" name="tanggal_awal" value="{{ $first_date }}">
        </div>
        <div style="min-width: 15rem;">
            <label class="fw-semibold fs-6 mb-2">Tanggal Akhir</label>
            <input type="text" class="form-control form-control-sm form-control-date" id="tanggal_akhir" name="tanggal_akhir" value="{{ $today }}">
        </div>
        <div style="min-width: 15rem;">
            <label class="fw-semibold fs-6 mb-2">Status</label>
            <select class="form-control form-control-sm" name="status_filter" id="status_filter">
                <option value="">Pilih Status</option>
                @foreach ($status as $item)
                <option value="{{ $item->id }}">{{ $item->status }}</option>
                @endforeach
            </select>
        </div>
        <div style="min-width: 15rem;">
            <label class="fw-semibold fs-6 mb-2">Teknisi</label>
            <select class="form-control form-control-sm" id="teknisi_filter">
                <option value="">Semua Teknisi</option>
                @foreach($users as $user)
                <option value="{{ $user->id }}">{{ $user->name }}</option>
                @endforeach
            </select>
        </div>
        <div style="min-width: 15rem;">
            <label class="fw-semibold fs-6 mb-2">Ruangan</label>
            <select class="form-select form-select-sm" name="ruangan_filter" id="ruangan_filter">
                <option value="Lainnya">Lainnya</option>
                @foreach ($ruangan as $item)
                <option value="{{ $item->name }}">{{ $item->name }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn btn-primary btn-sm" id="btn_cari">
            Cari
        </button>
        <button class="btn btn-success btn-sm text-nowrap" id="btn_export">
            <i class="fas fa-file-excel me-1"></i>
            Export Excel
        </button>
    </div>
    <div class="row g-4 mb-10">
        <div class="col-md-2 col-6">
            <div class="card border border-success bg-light-success shadow-sm h-100">
                <div class="card-body text-center py-4">
                    <div class="text-muted fw-semibold fs-7 mb-2">Total Semua</div>
                    <div class="fs-2x fw-bold text-success" id="rekap_semua">{{ $rekap['semua'] ?? 0 }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-2 col-6">
            <div class="card border border-secondary bg-light-secondary shadow-sm h-100">
                <div class="card-body text-center py-4">
                    <div class="text-muted fw-semibold fs-7 mb-2">Respon < 15 menit</div>
                            <div class="fs-2x fw-bold text-dark" id="rekap_kurang_15">{{ $rekap['kurang_15'] ?? 0 }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-2 col-6">
                <div class="card border border-danger bg-light-danger shadow-sm h-100">
                    <div class="card-body text-center py-4">
                        <div class="text-muted fw-semibold fs-7 mb-2">Penyelesaian < 30 menit</div>
                                <div class="fs-2x fw-bold text-danger" id="rekap_kurang_30">{{ $rekap['kurang_30'] ?? 0 }}</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="card border border-success bg-light-success shadow-sm h-100">
                        <div class="card-body text-center py-4">
                            <div class="text-muted fw-semibold fs-7 mb-2">Total Permintaan Selesai</div>
                            <div class="fs-2x fw-bold text-success" id="rekap_selesai">{{ $rekap['selesai'] ?? 0 }}</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="card border border-warning bg-light-warning shadow-sm h-100">
                        <div class="card-body text-center py-4">
                            <div class="text-muted fw-semibold fs-7 mb-2">Total Pending</div>
                            <div class="fs-2x fw-bold text-warning" id="rekap_pending">{{ $rekap['pending'] ?? 0 }}</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="card border border-dark bg-light shadow-sm h-100">
                        <div class="card-body text-center py-4">
                            <div class="text-muted fw-semibold fs-7 mb-2">Rata-rata tiket perhari</div>
                            <div class="fs-2x fw-bold text-dark" id="rata_rata_perhari">{{ $rekap['selesai_user'] ?? 0 }}</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="table-responsive">
                <table id="table_open" class="table table-row-bordered gy-5">
                    <thead>
                        <tr>
                            <th>Nomor Tiket</th>
                            <th>Nama Pengusul</th>
                            <th>Unit Kerja</th>
                            <th>Permintaan</th>
                            <th>Kerusakan</th>
                            <th>Teknisi</th>
                            <th>Waktu Dibuat</th>
                            <th>Waktu diproses</th>
                            <th>Waktu Pending</th>
                            <th>Waktu Selesai</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
        @endsection
        @section('custom_js')
        <script>
            let TABLE = null;
            $(document).ready(function() {
                // blockUI.block();
                // blockUIHistory.block();

                let eta_form = $("#eta_form").flatpickr({
                    dateFormat: "d-m-Y"
                    , minDate: "today"
                });

                $(".form-control-date").flatpickr({
                    enableTime: false,
                    dateFormat: "Y-m-d",
                    altInput: true,
                    altFormat: "d-m-Y"
                });

            });

            function getRekapParams() {
                return {
                    tanggal_awal: $('#tanggal_awal').val()
                    , tanggal_akhir: $('#tanggal_akhir').val()
                    , status: $('#status_filter').val()
                    , ruangan: $('#ruangan_filter').val()
                    , teknisi: $('#teknisi_filter').val()
                };
            }

            function loadRekapData() {
                $.ajax({
                    url: '/api/get_rekap_komplain'
                    , type: 'POST'
                    , headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                    , data: getRekapParams()
                    , success: function(response) {
                        $('#rekap_hari').text(response.hari ?? 0);
                        $('#rekap_minggu').text(response.minggu ?? 0);
                        $('#rekap_dibuat').text(response.dibuat ?? 0);
                        $('#rekap_selesai').text(response.selesai ?? 0);
                        $('#rekap_pending').text(response.pending ?? 0);
                        $('#rekap_selesai_user').text(response.selesai_user ?? 0);
                        $('#rekap_semua').text(response.semua ?? 0);
                        $('#rekap_kurang_15').text(response.kurang_15 ?? 0);
                        $('#rekap_kurang_30').text(response.kurang_30 ?? 0);
                        $('#rata_rata_perhari').text(response.rata_rata ?? 0);
                    }
                });
            }

            TABLE = $('#table_open').DataTable({
                processing: true
                , serverSide: true
                , ajax: {
                    url: "/api/get_list_komplain"
                    , type: "POST"
                    , headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                    , data: function(d) {
                        const params = getRekapParams();
                        d.tanggal_awal = params.tanggal_awal;
                        d.tanggal_akhir = params.tanggal_akhir;
                        d.status = params.status;
                        d.ruangan = params.ruangan;
                        d.teknisi = params.teknisi;
                    },
                    error: function (xhr, error, thrown) {
                        if (xhr.status === 401 || xhr.status === 419) {
                            window.location.reload();
                        }
                    }
                }
                , columns: [{
                        data: 'ticket_no'
                        , name: 'ticket_no'
                    }
                    , {
                        data: 'pic'
                        , name: 'pic'
                        , orderable: false
                        , searchable: false
                    }
                    , {
                        data: 'unit_kerja'
                        , name: 'unit_kerja'
                    }
                    , {
                        data: 'permintaan'
                        , name: 'permintaan'
                    }
                    , {
                        data: 'kerusakan'
                        , name: 'kerusakan'
                    }
                    , {
                        data: 'teknisi'
                        , name: 'teknisi'
                    }
                    , {
                        data: 'created_at'
                        , name: 'created_at'
                    }
                    , {
                        data: 'proses_at'
                        , name: 'proses_at'
                    }
                    , {
                        data: 'pending_at'
                        , name: 'pending_at'
                    }
                    , {
                        data: 'selesai_at'
                        , name: 'selesai_at'
                    }
                    , {
                        data: 'status.status'
                        , name: 'status'
                        , render: function(data, type, row) {
                            let classColorBullet = '';
                            let classColorText = '';

                            if (row.status_id == 2) {
                                classColorBullet = 'bg-primary';
                                classColorText = 'text-primary';
                            } else if (row.status_id == 3) {
                                classColorBullet = 'bg-warning';
                                classColorText = 'text-warning';
                            } else if (row.status_id == 4) {
                                classColorBullet = 'bg-success';
                                classColorText = 'text-success';
                            } else if (row.status_id == 5) {
                                classColorBullet = 'bg-danger';
                                classColorText = 'text-danger';
                            }

                            return `<li class="d-flex align-items-center ${classColorText}">
                            <span class="bullet bullet-dot ${classColorBullet} me-2 h-10px w-10px"></span>${data}
                        </li>`;
                        }
                    }
                , ]
            });
            $('#status_filter').trigger('change');
            loadRekapData();
            $('#btn_cari').click(function() {
                TABLE.ajax.reload(function() {
                    loadRekapData();
                });
            });

            $('#btn_export').click(function() {
                const params = new URLSearchParams({
                    tanggal_awal: $('#tanggal_awal').val()
                    , tanggal_akhir: $('#tanggal_akhir').val()
                    , status: $('#status_filter').val()
                    , ruangan: $('#ruangan_filter').val()
                    , teknisi: $('#teknisi_filter').val()
                });

                window.location.href = "/export-komplain?" + params.toString();

            });

            function truncate(text, id, limit = 50) {

                if (!text) return '-'
                return text.length > limit ?
                    text.slice(0, limit) +
                    `... <span data-text="${text}" class="text-primary small toggle-text" onclick="readMore(this, '${id}')" type="button">Lihat selengkapnya</span>` :
                    text
            }

            function readMore(el, id) {
                const $btn = $(el);
                const $text = $btn.closest('.text-expand');

                $text.toggleClass('expanded');
                const textPanjang = $(`#${id}`).attr('title');
                let text = textPanjang + ' ' +
                    `<span data-text="${textPanjang}" class="text-primary small toggle-text" onclick="readMore(this, '${id}')" type="button">Tutup</span>`;

                if (!$text.hasClass('expanded')) {
                    text = truncate(textPanjang, id);
                    console.log(text);

                }
                $(`#${id}`).html(text);
            }

            function safeJsonParse(value) {
                if (typeof value !== 'string') return value;

                try {
                    return JSON.parse(value);
                } catch (e) {
                    return value; // fallback: balikin text as-is
                }
            }

        </script>
        @endsection
