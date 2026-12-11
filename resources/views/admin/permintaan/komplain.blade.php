@extends('template.layout_admin')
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
<div class="alert alert-dismissible bg-light-danger border border-danger d-flex flex-column flex-sm-row p-5 mb-10">
    <!--begin::Icon-->
    <i class="ki-duotone ki-search-list fs-2hx text-danger me-4 mb-5 mb-sm-0"><span class="path1"></span><span class="path2"></span><span class="path3"></span></i>
    <!--end::Icon-->
    <!--begin::Wrapper-->
    <div class="d-flex flex-column pe-0 pe-sm-10">
        <!--begin::Title-->
        <h5 class="mb-1">Total Permintaan baru : <span id="total_permintaan_baru"></span> </h5>
        <!--end::Title-->
        <!--begin::Content-->
        <span>Harap segera dilakukan proses komplain, untuk respone komplain.</span>
        <!--end::Content-->
    </div>
    <!--end::Wrapper-->
    <!--begin::Close-->
    <button type="button" class="position-absolute position-sm-relative m-2 m-sm-0 top-0 end-0 btn btn-icon ms-sm-auto" data-bs-dismiss="alert">
        <i class="ki-duotone ki-cross fs-1 text-success"><span class="path1"></span><span class="path2"></span></i>
    </button>
    <!--end::Close-->
</div>
<!--end::Alert-->
<div class="mb-10 w-100 w-md-50 d-flex align-items-end gap-3">
    <!--begin::Alert-->
    <div class="w-25">
        <label class="fw-semibold fs-6 mb-2">Tanggal Awal</label>
        <input type="date"
            class="form-control form-control-sm"
            id="tanggal_awal"
            name="tanggal_awal">
    </div>
    <div class="w-25">
        <label class="fw-semibold fs-6 mb-2">Tanggal Akhir</label>
        <input type="date"
            class="form-control form-control-sm"
            id="tanggal_akhir"
            name="tanggal_akhir">
    </div>
    <div class="w-50">
        <label class="fw-semibold fs-6 mb-2">Status</label>
        <select class="form-control form-control-sm" name="status_filter" id="status_filter">
            <option value="">Pilih Status</option>
            @foreach ($status as $item)
            <option value="{{ $item->id }}">{{ $item->status }}</option>
            @endforeach
        </select>
    </div>
    <button class="btn btn-primary btn-sm" id="btn_cari">Cari</button>
</div>
<div class="table-responsive">
    <table id="table_open" class="table table-row-bordered gy-5">
        <thead>
            <tr>
                <th>Nomor Tiket</th>
                <th>Nama Pengusul</th>
                <th>Ruangan</th>
                <th>Permintaan</th>
                <th>Kerusakan</th>
                <th>Extension</th>
                <th>Teknisi</th>
                <th>Keterangan</th>
                <th>Status</th>
                <th style="min-width: 10rem;">Tanggal dan Waktu Dibuat</th>
                <th>#</th>
            </tr>
        </thead>
    </table>
</div>
<form id="form_update">
    @csrf
    <!-- <input type="hidden" name="permintaan_id" id="permintaan_id"> -->
    <div class="modal fade" tabindex="-1" id="proses_modal">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow"> <!-- Header -->
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"> Proses Komplain </h5> <button type="button"
                        class="btn-close btn-close-white" data-bs-dismiss="modal"> </button>
                </div> <!-- Body -->
                <div class="modal-body">
                    <div class="row"> <!-- Multiple PIC -->
                        <div class="col-md-12 mb-3"> <label class="form-label fw-semibold"> Assign Teknisi / User
                            </label>
                            <input type="hidden" id="permintaan_id_proses" name="permintaan_id">
                            <select name="assign_to[]" data-dropdown-parent="#proses_modal"
                                class="form-select form-select-solid" data-control="select2"
                                data-close-on-select="false" data-placeholder="Select an option" data-allow-clear="true"
                                multiple="multiple">
                                @foreach ($users as $user)
                                <option value="{{ $user->id }}"> {{ $user->name }} </option>
                                @endforeach
                            </select> <small class="text-muted"> Pilih user yang akan jalan </small>
                        </div> <!-- Status -->
                        <div class="col-md-12 mb-3">
                            <label class="form-label fw-semibold">Keterangan Proses</label>
                            <select name="keterangan_proses" id="keterangan_proses"
                                class="form-select form-select-solid">
                                <option value="">-- Pilih Keterangan Proses --</option>
                                <option value="Permintaan Anda sedang diproses.">
                                    Permintaan Anda sedang diproses.
                                </option>
                                <option value="Permintaan telah diterima dan sedang diproses.">
                                    Permintaan telah diterima dan sedang diproses.
                                </option>
                            </select>
                            <small class="text-muted fst-italic">
                                Pilih keterangan proses yang sesuai.
                            </small>
                        </div>
                    </div>
                </div> <!-- Footer -->
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"> Close
                    </button>
                    <button id="form_update_submit" type="submit" class="btn btn-primary"> Simpan
                        Proses
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>
<form id="form_selesai_update">
    @csrf
    <input type="hidden" id="permintaan_id_selesai" name="permintaan_id">
    <div class="modal fade" tabindex="-1" id="selesai_modal">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow"> <!-- Header -->
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"> Selesai Komplain </h5> <button type="button"
                        class="btn-close btn-close-white" data-bs-dismiss="modal"> </button>
                </div> <!-- Body -->
                <div class="modal-body">
                    <div class="row"> <!-- Multiple PIC -->
                        <div class="col-md-12 mb-3">
                            <label class="form-label fw-semibold">
                                Teknisi yang Menangani
                            </label>
                            <div>
                                <input id="list_teknisi_selesai" class="form-control" type="text" placeholder="Masukkan teknisi" disabled />
                            </div>
                        </div>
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
</form>
<form id="form_pending_update">
    <input type="hidden" id="permintaan_id_pending" name="permintaan_id">
    <div class="modal fade" tabindex="-1" id="pending_modal">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow"> <!-- Header -->
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"> Pending Komplain </h5> <button type="button"
                        class="btn-close btn-close-white" data-bs-dismiss="modal"> </button>
                </div> <!-- Body -->
                <div class="modal-body">
                    <div class="row"> <!-- Multiple PIC -->
                        <div class="col-md-12 mb-3"> <label class="form-label fw-semibold"> Assign Teknisi / User
                            </label>
                            <!-- <input type="hidden" id="permintaan_id_pending" name="permintaan_id">
                            <select name="assign_to[]" data-dropdown-parent="#pending_modal"
                                class="form-select form-select-solid" data-control="select2"
                                data-close-on-select="false" data-placeholder="Select an option" data-allow-clear="true"
                                multiple="multiple">
                                @foreach ($users as $user)
                                <option value="{{ $user->id }}"> {{ $user->name }} </option>
                                @endforeach
                            </select> <small class="text-muted"> Pilih user yang akan jalan </small> -->
                        </div> <!-- Status -->
                        <div class="col-md-12 mb-3"> <label class="form-label fw-semibold"> Alasan Pending </label>
                            <textarea name="keterangan_pending" id="keterangan_pending" class="form-control" rows="4"
                                placeholder="Masukkan keterangan pending"></textarea>
                        </div>
                    </div>
                </div> <!-- Footer -->
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"> Close
                    </button>
                    <button id="form_pending_submit" type="submit" class="btn btn-primary"> Simpan
                        Proses
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>
<form id="form_batal_update">
    <input type="hidden" id="permintaan_id_batal" name="permintaan_id">
    <div class="modal fade" tabindex="-1" id="batal_modal">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow"> <!-- Header -->
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"> Batal Komplain </h5> <button type="button"
                        class="btn-close btn-close-white" data-bs-dismiss="modal"> </button>
                </div> <!-- Body -->
                <div class="modal-body">
                    <div class="row"> <!-- Multiple PIC -->
                        <!-- <div class="col-md-12 mb-3"> <label class="form-label fw-semibold"> Assign Teknisi / User
                            </label>
                            <input type="hidden" id="permintaan_id_proses" name="permintaan_id">
                            <select name="assign_to[]" data-dropdown-parent="#proses_modal"
                                class="form-select form-select-solid" data-control="select2"
                                data-close-on-select="false" data-placeholder="Select an option" data-allow-clear="true"
                                multiple="multiple">
                                @foreach ($users as $user)
                                <option value="{{ $user->id }}"> {{ $user->name }} </option>
                                @endforeach
                            </select> <small class="text-muted"> Pilih user yang akan jalan </small>
                        </div> Status -->
                        <div class="col-md-12 mb-3"> <label class="form-label fw-semibold"> Alasan Batal </label>
                            <textarea name="keterangan_batal" id="keterangan_batal" class="form-control" rows="4"
                                placeholder="Alasan batal"></textarea>
                        </div>
                    </div>
                </div> <!-- Footer -->
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"> Close
                    </button>
                    <button id="form_batal_submit" type="submit" class="btn btn-primary"> Simpan
                        Proses
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>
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

    function get_total() {
        $.ajax({
            url: '/admin/get_total',
            type: 'get',
            processData: false,
            contentType: false,
            success: function(response) {
                $('#total_permintaan_baru').html(response.total)
            },
            error: function(xhr) {

            }
        });
    }

    $(document).ready(function() {
        // blockUI.block();
        // blockUIHistory.block();

        get_total()
        setInterval(function() {
            get_total()
            TABLE.ajax.reload()
        }, 20000); // 20 seconds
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

        $('#proses_modal').on('show.bs.modal', function(event) {

            // tombol yang diklik
            let button = $(event.relatedTarget);

            // ambil data-id
            let id = button.data('id');

            console.log(id);

            // set value ke hidden input
            $('#permintaan_id_proses').val(id);

        });
        $('#selesai_modal').on('show.bs.modal', function(event) {

            // tombol yang diklik
            let button = $(event.relatedTarget);

            // ambil data-id
            let id = button.data('id');
            let teknisi = button.data('teknisi');

            console.log(id);

            // set value ke hidden input
            $('#permintaan_id_selesai').val(id);
            $('#list_teknisi_selesai').val(teknisi);

        });
        $('#pending_modal').on('show.bs.modal', function(event) {

            // tombol yang diklik
            let button = $(event.relatedTarget);

            // ambil data-id
            let id = button.data('id');

            console.log(id);

            // set value ke hidden input
            $('#permintaan_id_pending').val(id);

        });

        $('#batal_modal').on('show.bs.modal', function(event) {

            // tombol yang diklik
            let button = $(event.relatedTarget);

            // ambil data-id
            let id = button.data('id');

            console.log(id);

            // set value ke hidden input
            $('#permintaan_id_batal').val(id);

        });

        TABLE = $('#table_open').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: "/admin/get_list_komplain",
                type: "POST",
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                data: function(d) {
                    d.tanggal_awal = $('#tanggal_awal').val();
                    d.tanggal_akhir = $('#tanggal_akhir').val();
                    d.status = $('#status_filter').val();
                    d.unit_kerja = $('#unit_kerja_filter').val();
                }
            },
            columns: [{
                    data: 'ticket_no',
                    name: 'ticket_no',
                    orderable: true,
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
                    data: 'extension',
                    name: 'extension'
                },
                {
                    data: 'teknisi',
                    name: 'teknisi'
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
                        } else if (row.status_id == 5) {
                            classColorBullet = 'bg-danger';
                            classColorText = 'text-danger';
                        } else if (row.status_id == 6) {
                            classColorBullet = 'bg-success';
                            classColorText = 'text-danger';
                        } else if (row.status_id == 7) {
                            classColorBullet = 'bg-success';
                            classColorText = 'text-success';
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
                    data: 'action',
                    name: 'action',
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

    const submitButtonProses = document.getElementById('form_update_submit');
    submitButtonProses.addEventListener('click', function(e) {
        e.preventDefault(); // loading button 
        submitButtonProses.disabled = true;
        submitButtonProses.innerHTML = 'Menyimpan...';
        let formData = new FormData(document.getElementById('form_update'));
        formData.set('status_id', 2); // set status komplain
        $.ajax({
            url: '/admin/update_permintaan_komplain',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]')
                    .attr('content')
            },

            success: function(response) {
                submitButtonProses.disabled = false;
                submitButtonProses.innerHTML =
                    'Simpan Proses';
                if (response.status) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil',
                        text: response.msg,
                        timer: 2000,
                        showConfirmButton: false
                    });
                    setTimeout(function() {
                        location.reload();
                    }, 2000);
                    // tutup modal 
                    $('#proses_modal').modal('hide');
                    // reload datatable 

                    TABLE.ajax.reload();
                }
            },
            error: function(xhr) {
                submitButtonProses.disabled = false;
                submitButtonProses.innerHTML = 'Simpan Proses';
                let msg =
                    xhr.responseJSON?.msg ??
                    'Terjadi kesalahan';

                Swal.fire({
                    icon: 'error',
                    title: 'Gagal',
                    text: msg
                });
            }
        });
    });

    const submitButtonSelesai = document.getElementById('form_selesai_submit');
    submitButtonSelesai.addEventListener('click', function(e) {
        e.preventDefault(); // loading button 
        submitButtonSelesai.disabled = true;
        submitButtonSelesai.innerHTML = 'Menyimpan...';
        let formData = new FormData(document.getElementById('form_selesai_update'));
        formData.set('status_id', 4); // set status komplain
        $.ajax({
            url: '/admin/update_permintaan_komplain',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]')
                    .attr('content')
            },

            success: function(response) {
                submitButtonSelesai.disabled = false;
                submitButtonSelesai.innerHTML =
                    'Simpan Proses';
                if (response.status) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil',
                        text: response.msg,
                        timer: 2000,
                        showConfirmButton: false
                    });
                    setTimeout(function() {
                        location.reload();
                    }, 2000);
                    // tutup modal 
                    $('#selesai_modal').modal('hide');
                    // reload datatable 

                    TABLE.ajax.reload();
                }
            },
            error: function(xhr) {
                submitButtonSelesai.disabled = false;
                submitButtonSelesai.innerHTML = 'Simpan Proses';
                let msg =
                    xhr.responseJSON?.msg ??
                    'Terjadi kesalahan';

                Swal.fire({
                    icon: 'error',
                    title: 'Gagal',
                    text: msg
                });
            }
        });
    });

    const submitButtonPending = document.getElementById('form_pending_submit');
    submitButtonPending.addEventListener('click', function(e) {
        e.preventDefault(); // loading button 
        submitButtonPending.disabled = true;
        submitButtonPending.innerHTML = 'Menyimpan...';
        let formData = new FormData(document.getElementById('form_pending_update'));
        formData.set('status_id', 3); // set status komplain
        $.ajax({
            url: '/admin/update_permintaan_komplain',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]')
                    .attr('content')
            },

            success: function(response) {
                submitButtonPending.disabled = false;
                submitButtonPending.innerHTML =
                    'Simpan Proses';
                if (response.status) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil',
                        text: response.msg,
                        timer: 2000,
                        showConfirmButton: false
                    });
                    setTimeout(function() {
                        location.reload();
                    }, 2000);
                    // tutup modal 
                    $('#pending_modal').modal('hide');
                    // reload datatable 

                    TABLE.ajax.reload();
                }
            },
            error: function(xhr) {
                submitButtonPending.disabled = false;
                submitButtonPending.innerHTML = 'Simpan Proses';
                let msg =
                    xhr.responseJSON?.msg ??
                    'Terjadi kesalahan';

                Swal.fire({
                    icon: 'error',
                    title: 'Gagal',
                    text: msg
                });
            }
        });
    });

    const submitButtonBatal = document.getElementById('form_batal_submit');
    submitButtonBatal.addEventListener('click', function(e) {
        e.preventDefault(); // loading button 
        submitButtonBatal.disabled = true;
        submitButtonBatal.innerHTML = 'Menyimpan...';
        let formData = new FormData(document.getElementById('form_batal_update'));
        formData.set('status_id', 5); // set status komplain
        $.ajax({
            url: '/admin/update_permintaan_komplain',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]')
                    .attr('content')
            },

            success: function(response) {
                submitButtonBatal.disabled = false;
                submitButtonBatal.innerHTML =
                    'Simpan Proses';
                if (response.status) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil',
                        text: response.msg,
                        timer: 2000,
                        showConfirmButton: false
                    });
                    setTimeout(function() {
                        location.reload();
                    }, 2000);
                    // tutup modal 
                    $('#batal_modal').modal('hide');
                    // reload datatable 

                    TABLE.ajax.reload();
                }
            },
            error: function(xhr) {
                submitButtonBatal.disabled = false;
                submitButtonBatal.innerHTML = 'Simpan Proses';
                let msg =
                    xhr.responseJSON?.msg ??
                    'Terjadi kesalahan';

                Swal.fire({
                    icon: 'error',
                    title: 'Gagal',
                    text: msg
                });
            }
        });
    });

    $('#status_filter').trigger('change');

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