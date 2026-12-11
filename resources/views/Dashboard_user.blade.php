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

    .rating-dialog {
        max-width: 430px;
    }

    .rating-modal-content {
        border: 0;
        border-radius: 12px;
        overflow: hidden;
    }

    .rating-section {
        padding: 20px 24px;
        border-bottom: 1px solid #e9ecef;
    }

    .rating-stars {
        display: flex;
        justify-content: center;
        gap: 9px;
    }

    .rating-star {
        border: 0;
        background: transparent;
        color: #d7dce1;
        font-size: 38px;
        line-height: 1;
        padding: 0;
    }

    .rating-star.active {
        color: #ffb52e;
    }

    .rating-chip {
        border: 1px solid #e2e5e9;
        border-radius: 24px;
        background: #fff;
        padding: 8px 14px;
        font-weight: 600;
    }

    .rating-chip.active {
        border-color: #198754;
        background: #eaf6ee;
        color: #146c43;
    }

    .rating-comment {
        min-height: 100px;
        resize: vertical;
        border-radius: 12px;
    }

    .rating-submit {
        background: #078b18;
        border-color: #078b18;
        border-radius: 28px;
        font-weight: 700;
        padding: 12px;
    }

    .rating-submit:hover {
        background: #067414;
        border-color: #067414;
    }
</style>
@endsection

@section('content')
<div class="p-10">
    <div class="card shadow-sm">
        <div class="row align-items-center mb-8">
            <!-- Logo -->
            <div class="col-md-3 px-5">
                <img alt="Logo"
                    src="{{ asset('assets/img/logo-fullname.png') }}"
                    class="h-75px logo theme-light-show" />
            </div>
            <!-- Judul -->
            <div class="col-md-5 text-center">
                <h1 class="fw-bold mb-1">Daftar Komplain IT</h1>
                <span class="text-muted">
                    Sistem Pelaporan dan Monitoring Komplain IT
                </span>
            </div>
            <div class="col-3"></div>
        </div>
        <div class="mb-10 px-5">
            <div class="row g-3 align-items-end">

                <div class="col-12 col-lg-3">
                    <label class="fw-semibold fs-6 mb-2">Tanggal Awal</label>
                    <input type="date"
                        class="form-control form-control-sm"
                        id="tanggal_awal"
                        name="tanggal_awal">
                </div>

                <div class="col-12 col-lg-3">
                    <label class="fw-semibold fs-6 mb-2">Tanggal Akhir</label>
                    <input type="date"
                        class="form-control form-control-sm"
                        id="tanggal_akhir"
                        name="tanggal_akhir">
                </div>

                <div class="col-12 col-lg-2">
                    <label class="fw-semibold fs-6 mb-2">Status</label>
                    <select class="form-select form-select-sm" id="status_filter">
                        <option value="">Pilih Status</option>
                        @foreach ($status as $item)
                        @php
                        $selected = '';
                        @endphp
                        <option value="{{ $item->id }}" {{ $selected }}>{{ $item->status }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-lg-2">
                    <label class="fw-semibold fs-6 mb-2">Unit Kerja</label>
                    <select class="form-select form-select-sm" id="unit_kerja_filter">
                        <option value="">Pilih Ruangan</option>
                        @foreach ($unit_kerja as $item)
                        <option value="{{ $item->name }}">{{ $item->name }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Tombol -->
                <div class="col-auto">
                    <button class="btn btn-primary btn-sm" id="btn_cari">
                        Cari
                    </button>
                </div>

                <div class="col-auto">
                    <a href="/form_komplain" class="btn btn-success btn-sm text-nowrap">
                        <i class="fas fa-plus"></i> Buat Komplain Baru
                    </a>
                </div>

            </div>
        </div>
        <div class="table-responsive px-5">
            <table id="table_open" class="table table-row-bordered gy-5">
                <thead>
                    <tr>
                        <th>Nomor Tiket</th>
                        <th>Nama Pengusul</th>
                        <th>Ruangan</th>
                        <th>Kategori Komplain</th>
                        <th>Kerusakan</th>
                        <th>Teknisi</th>
                        <th>Status</th>
                        <th>Tanggal Dibuat</th>
                        <th>keterangan</th>
                        <th>#</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>
</div>

<form id="form_selesai_update">
    @csrf
    <input type="hidden" name="permintaan_id" id="permintaan_id_selesai" value="">
    <div class="modal fade" tabindex="-1" id="selesai_modal">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow"> <!-- Header -->
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"> Selesaikan Komplain </h5> <button type="button"
                        class="btn-close btn-close-white" data-bs-dismiss="modal"> </button>
                </div> <!-- Body -->
                <div class="modal-body">
                    <div class="alert alert-warning">
                        <i class="fas fa-shield-alt me-2"></i>
                        Demi keamanan, masukkan <strong>4 digit terakhir nomor telepon</strong>
                        yang digunakan saat membuat komplain.
                    </div>
                    <div class="mb-4">
                        <label class="form-label fw-semibold">
                            4 Digit Terakhir Nomor Telepon
                        </label>
                        <input
                            type="password"
                            class="form-control"
                            id="validasi_nohp"
                            name="validasi_nohp"
                            maxlength="4"
                            placeholder="Contoh : 1234">
                        <small class="text-muted">
                            Masukkan 4 digit terakhir nomor telepon.
                        </small>
                    </div>
                    <div class="row">
                        <div class="col-md-12 mb-3">
                            <div class="col-md-12 mb-3"> <label class="form-label fw-semibold"> Keterangan </label>
                                <textarea name="keterangan_selesai" id="keterangan_selesai" class="form-control" rows="4"
                                    placeholder="Masukkan keterangan proses"></textarea>
                            </div>
                        </div>
                    </div> <!-- Footer -->
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"> Close
                        </button>
                        <button id="form_selesai_submit" type="submit" class="btn btn-primary"> Simpan
                            Selesai
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<div class="modal fade" id="ulasan_modal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable rating-dialog">
        <form id="form_ulasan" class="modal-content rating-modal-content">
            @csrf
            <input type="hidden" name="permintaan_id" id="permintaan_id_ulasan">
            <div class="d-flex align-items-center gap-3 px-4 py-3 border-bottom">
                <button type="button" class="btn p-0 fs-3 text-muted" data-bs-dismiss="modal" aria-label="Tutup">×</button>
                <div>
                    <div class="fw-bold">Ulasan Komplain</div><small class="text-muted" id="ulasan_ticket_title">Beri penilaian untuk layanan teknisi</small>
                </div>
            </div>
            <div class="rating-section text-center">
                <label class="form-label d-block fw-bold mb-3">Bagaimana pengalamanmu?</label>
                <input type="hidden" name="rating" id="rating_ulasan" required>
                <div class="rating-stars" id="pilihan_rating" role="radiogroup" aria-label="Pilih rating bintang">
                    @for ($nilai = 1; $nilai <= 5; $nilai++)
                        <button type="button" class="rating-star" data-rating="{{ $nilai }}" aria-label="{{ $nilai }} bintang" aria-pressed="false">★</button>
                        @endfor
                </div>
                <div id="rating_error" class="text-danger small mt-2" style="display:none">Pilih rating bintang terlebih dahulu.</div>
            </div>
            <div class="rating-section text-center">
                <label class="form-label d-block fw-bold mb-3">Pilih penilaian</label>
                <input type="hidden" name="ulasan_kategori" id="ulasan_kategori" required>
                <div class="d-flex flex-wrap justify-content-center gap-2" id="pilihan_kategori" role="radiogroup" aria-label="Pilih kategori penilaian">
                    @foreach ([1 => 'Sangat Buruk', 2 => 'Buruk', 3 => 'Cukup', 4 => 'Baik', 5 => 'Baik Sekali'] as $nilai => $label)
                    <button type="button" class="rating-chip" data-label="{{ $label }}" aria-pressed="false">
                        {{ $label }}
                    </button>
                    @endforeach
                </div>
            </div>
            <div class="rating-section">
                <label class="form-label d-block fw-bold">
                    Bagaimana penilaian Anda terhadap pelayanan petugas IT dalam menangani komplain atau gangguan ini?
                </label>
                <textarea name="ulasan" id="ulasan_komentar" class="form-control rating-comment" rows="3" maxlength="2000" placeholder="Ceritakan pengalamanmu..."></textarea>
                <small class="text-muted"><span id="ulasan_count">0</span>/2000</small>
            </div>
            <div class="p-3"><button class="btn btn-success rating-submit w-100" type="submit">Simpan</button></div>
        </form>
    </div>
</div>
@endsection

@section('custom_js')
<script>
    let TABLE = null;
    // var target = document.querySelector("#detail_permintaan");
    // var targetHistory = document.querySelector("#history_permintaan");
    // var blockUI = new KTBlockUI(target);
    // var blockUIHistory = new KTBlockUI(targetHistory);
    // let fileList = [];

    // Define form element

    $(document).ready(function() {
        // blockUI.block();
        // blockUIHistory.block();

        $('#validasi_nohp').on('input', function() {
            this.value = this.value.replace(/\D/g, '').slice(0, 4);
        });

        let eta_form = $("#eta_form").flatpickr({
            dateFormat: "d-m-Y",
            minDate: "today"
        });

        $('#date_filter').flatpickr({
            mode: "range",
            dateFormat: "d-m-Y",
        });

        function openModalSelesai(id) {

            $('#permintaan_id_selesai').val(id);

            $.get('/admin/get_teknisi/' + id, function(res) {
                let html = '';
                res.forEach(function(item) {

                    html += `
                <div class="mb-2">
                    <i class="fas fa-user-check text-success me-2"></i>
                    ${item.user.name}
                </div>
            `;
                });
                $('#list_teknisi_selesai').html(html);
                $('#selesai_modal').modal('show');

            });

        }
        $('#selesai_modal').on('show.bs.modal', function(event) {

            // tombol yang diklik
            let button = $(event.relatedTarget);
            // ambil data-id
            let id = button.data('id');
            let teknisi = button.data('teknisi');
            // set value ke hidden input
            $('#permintaan_id_selesai').val(id);
            $('#list_teknisi_selesai').val(teknisi);

        });

        TABLE = $('#table_open').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: "/admin/get_list_komplain",
                type: "POST",
                data: function(d) {
                    d.tanggal_awal = $('#tanggal_awal').val();
                    d.tanggal_akhir = $('#tanggal_akhir').val();
                    d.status = $('#status_filter').val();
                    d.unit_kerja = $('#unit_kerja_filter').val();
                },
                error: function (xhr, error, thrown) {
                    if (xhr.status === 401 || xhr.status === 419) {
                        window.location.reload();
                    }
                },
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]')
                        .attr('content')
                },
            },
            columns: [{
                    data: 'ticket_no',
                    name: 'ticket_no'
                },
                {
                    data: 'pic',
                    name: 'pic',
                    orderable: false,
                    searchable: false
                },
                {
                    data: 'unit_kerja',
                    name: 'unit_kerja'
                },
                {
                    data: 'permintaan',
                    name: 'permintaan'
                },
                {
                    data: 'kerusakan',
                    name: 'kerusakan'
                },
                {
                    data: 'teknisi',
                    name: 'teknisi'
                },
                {
                    data: 'status.status',
                    name: 'status',
                    render: function(data, type, row) {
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
                            data = 'Selesai';
                        } else if (row.status_id == 5) {
                            classColorBullet = 'bg-danger';
                            classColorText = 'text-warning';
                        } else if (row.status_id == 6) {
                            classColorBullet = 'bg-success';
                            classColorText = 'text-danger';
                        } else if (row.status_id == 7) {
                            classColorBullet = 'bg-success';
                            classColorText = 'text-success';
                            data = 'Selesai';
                        }

                        return `<li class="d-flex align-items-center ${classColorText}">
                            <span class="bullet bullet-dot ${classColorBullet} me-2 h-10px w-10px"></span>${data}
                        </li>`;
                    }
                },
                {
                    data: 'created_at',
                    name: 'created_at'
                },
                {
                    data: 'keterangan_komplain',
                    name: 'keterangan_komplain',
                    render: function(data, type, row) {
                        const id = `keterangan-${row.id}`;
                        const truncatedText = truncate(data, id);
                        return `<div class="text-expand" id="${id}" title="${data}">${truncatedText}</div>`;
                    }
                },
                {
                    data: 'action_user',
                    name: 'action_user',
                    orderable: false,
                    searchable: false
                },
            ]
        });

        $('#btn_cari').click(function() {
            TABLE.ajax.reload();
            // TABLE_PROCCESS.ajax.reload();
            // TABLE_FINISHED.ajax.reload();
        });
    });

    $(document).on('click', '.btn-proses', function() {
        let id = $(this).data('id');
        $('#permintaan_id').val(id);

    });

    const form = document.getElementById('form_selesai_update');
    const submitButtonSelesai = document.getElementById('form_selesai_submit');
    const validator = FormValidation.formValidation(form, {
        fields: {
            validasi_nohp: {
                validators: {
                    notEmpty: {
                        message: '4 digit terakhir nomor telepon masih kosong'
                    },
                    stringLength: {
                        min: 4,
                        max: 4,
                        message: '4 digit terakhir nomor telepon harus 4 digit'
                    },
                    regexp: {
                        regexp: /^[0-9]+$/,
                        message: '4 digit terakhir nomor telepon hanya boleh angka'
                    }
                }
            },
            keterangan_selesai: {
                validators: {
                    notEmpty: {
                        message: 'Keterangan masih kosong'
                    }
                }
            }
        },
        plugins: {
            trigger: new FormValidation.plugins.Trigger(),
        }
    });
    submitButtonSelesai.addEventListener('click', function(e) {
        e.preventDefault();
        validator.validate().then(function(status) {
            if (status === 'Valid') {
                submitButtonSelesai.disabled = true;
                submitButtonSelesai.innerHTML = 'Menyimpan...';
                let formData = new FormData(document.getElementById('form_selesai_update'));
                formData.set('status_id', 7);
                formData.set('keterangan', $('#keterangan_selesai').val());
                formData.set('permintaan_id', $('#permintaan_id_selesai').val());
                // Lihat isi FormData
                for (let pair of formData.entries()) {
                    console.log(pair[0] + ' : ' + pair[1]);
                }
                $.ajax({
                    url: '/admin/update_user',
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },

                    beforeSend: function() {
                        console.log('beforeSend');
                    },

                    success: function(response) {

                        console.log('SUCCESS');
                        console.log(response);

                        submitButtonSelesai.disabled = false;
                        submitButtonSelesai.innerHTML = 'Simpan Selesai';

                        if (response.status) {

                            Swal.fire({
                                icon: 'success',
                                title: 'Berhasil',
                                text: response.msg
                            });

                            $('#selesai_modal').modal('hide');
                            TABLE.ajax.reload();

                        }

                    },

                    error: function(xhr) {

                        console.log('ERROR');
                        console.log(xhr);
                        console.log(xhr.responseText);

                        submitButtonSelesai.disabled = false;
                        submitButtonSelesai.innerHTML = 'Simpan Selesai';

                        Swal.fire({
                            icon: 'error',
                            title: 'Gagal',
                            text: xhr.responseJSON?.msg || xhr.responseJSON?.message || 'Terjadi kesalahan saat menyimpan komplain.'
                        });

                    }

                });

            } else {

                console.log('VALIDATOR GAGAL');

            }

        });

    });

    $('#status_filter').trigger('change');

    $('#form_ulasan').on('submit', function(e) {
        e.preventDefault();
        if (!$('#rating_ulasan').val() || !$('#ulasan_kategori').val()) {
            $('#rating_error').text(!$('#rating_ulasan').val() ? 'Pilih rating bintang terlebih dahulu.' : 'Pilih salah satu penilaian.').show();
            return;
        }
        $('#rating_error').hide();
        $.ajax({
            url: '/submit_ulasan',
            type: 'POST',
            data: new FormData(this),
            processData: false,
            contentType: false,
            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
            },
            success: function(res) {
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil',
                    text: res.msg
                });
                $('#ulasan_modal').modal('hide');
                $('#form_ulasan')[0].reset();
                resetRating();
                TABLE.ajax.reload();
            },
            error: function(xhr) {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal',
                    text: xhr.responseJSON?.msg || 'Gagal menyimpan ulasan'
                });
            }
        });
    });

    function resetRating() {
        $('#rating_ulasan').val('');
        $('#ulasan_kategori').val('');
        $('#ulasan_komentar').val('');
        $('#ulasan_count').text('0');
        $('.rating-star').removeClass('active').attr('aria-pressed', 'false');
        $('.rating-chip').removeClass('active').attr('aria-pressed', 'false');
        $('#rating_error').hide();
    }

    $(document).on('click', '.rating-star', function() {
        const rating = Number($(this).data('rating'));
        $('#rating_ulasan').val(rating);
        $('#rating_error').hide();
        $('.rating-star').each(function() {
            const active = Number($(this).data('rating')) <= rating;
            $(this).toggleClass('active', active).attr('aria-pressed', Number($(this).data('rating')) === rating ? 'true' : 'false');
        });
    });

    $(document).on('click', '.rating-chip', function() {
        $('#ulasan_kategori').val($(this).data('label'));
        $('.rating-chip').removeClass('active').attr('aria-pressed', 'false');
        $(this).addClass('active').attr('aria-pressed', 'true');
    });

    $('#ulasan_komentar').on('input', function() {
        $('#ulasan_count').text(this.value.length);
    });

    $('#ulasan_modal').on('hidden.bs.modal', resetRating);
    $(document).on('click', '.btn-ulasan', function() {
        $('#permintaan_id_ulasan').val($(this).data('id'));
        $('#ulasan_ticket_title').text('Tiket ' + $(this).data('ticket'));
        bootstrap.Modal.getOrCreateInstance(document.getElementById('ulasan_modal')).show();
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