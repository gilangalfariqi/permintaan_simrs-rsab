@extends('template.layout_admin')
@section('custom_css')
@include('admin.permintaan.komplain.komplain_css')
<style>
    .text-expand {
        display: -webkit-box;
        -webkit-line-clamp: 3;     /* jumlah baris */
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    .text-expand.expanded {
        -webkit-line-clamp: unset;
    }
</style>
@endsection

@section('content')
<nav>
  <div class="nav nav-tabs" id="nav-tab" role="tablist">
    <button class="nav-link active" id="nav-open-tab" data-bs-toggle="tab" data-bs-target="#nav-komplain" type="button" role="tab" aria-controls="nav-komplain" aria-selected="true">Komplain</button>
    <button class="nav-link" id="nav-proccess-tab" data-bs-toggle="tab" data-bs-target="#nav-permintaan" type="button" role="tab" aria-controls="nav-permintaan" aria-selected="false">Permintaan</button>
  </div>
</nav>
<div class="tab-content p-5" id="nav-tabContent">
    <div class="tab-pane fade show active" id="nav-komplain" role="tabpanel" aria-labelledby="nav-open-tab">
        @include('admin.permintaan.komplain.komplain')
    </div>
    <div class="tab-pane fade" id="nav-permintaan" role="tabpanel" aria-labelledby="nav-finished-tab">
        <div class="mb-10 w-50 d-flex align-items-end gap-3">
            <div class="w-50">
                <label class="fw-semibold fs-6 mb-2">Tanggal</label>
                <input class="form-control form-control-sm" name="date_filter" id="date_filter"/>
            </div>
            <button class="btn btn-primary btn-sm" id="btn_cari">Cari</button>
        </div>
        <nav>
          <div class="nav nav-tabs" id="nav-tab" role="tablist">
            <button class="nav-link active" id="nav-open-tab" data-bs-toggle="tab" data-bs-target="#nav-open" type="button" role="tab" aria-controls="nav-open" aria-selected="true">Open</button>
            <button class="nav-link" id="nav-proccess-tab" data-bs-toggle="tab" data-bs-target="#nav-proccess" type="button" role="tab" aria-controls="nav-proccess" aria-selected="false">Proses</button>
            <button class="nav-link" id="nav-finished-tab" data-bs-toggle="tab" data-bs-target="#nav-finished" type="button" role="tab" aria-controls="nav-finished" aria-selected="false">Histori</button>
          </div>
        </nav>
        <div class="tab-content" id="nav-tabContent">
            <div class="tab-pane fade show active" id="nav-open" role="tabpanel" aria-labelledby="nav-open-tab">
                <div class="table-responsive">
                    <table id="table_open" class="table table-row-bordered gy-5">
                        <thead>
                            <tr>
                                <th>Nomor Tiket</th>
                                <th>Nama Pengusul</th>
                                <th>Unit Kerja</th>
                                <th>Permintaan</th>
                                <th>Status</th>
                                <th>Tanggal dan Waktu Dibuat</th>
                                <th>#</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>
            <div class="tab-pane fade" id="nav-proccess" role="tabpanel" aria-labelledby="nav-proccess-tab">
                <div class="table-responsive">
                    <table id="table_proccess" class="table table-row-bordered gy-5">
                        <thead>
                            <tr>
                                <th>Nomor Tiket</th>
                                <th>Nama Pengusul</th>
                                <th>Unit Kerja</th>
                                <th>Permintaan</th>
                                <th>Status</th>
                                <th>Tanggal dan Waktu Dibuat</th>
                                <th>#</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>
            <div class="tab-pane fade" id="nav-finished" role="tabpanel" aria-labelledby="nav-finished-tab">
                <div class="table-responsive">
                    <table id="table_finished" class="table table-row-bordered gy-5">
                        <thead>
                            <tr>
                                <th>Nomor Tiket</th>
                                <th>Nama Pengusul</th>
                                <th>Unit Kerja</th>
                                <th>Permintaan</th>
                                <th>Status</th>
                                <th>Tanggal dan Waktu Dibuat</th>
                                <th>#</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" tabindex="-1" id="rubah_status_modal" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Ubah Status Permintaan</h3>

                <!--begin::Close-->
                <div class="btn btn-icon btn-sm btn-active-light-primary ms-2" data-bs-dismiss="modal" aria-label="Close">
                    <i class="fa-solid fa-xmark fs-1"><span class="path1"></span><span class="path2"></span></i>
                </div>
                <!--end::Close-->
            </div>

            <div class="modal-body">
                <div class="accordion" id="detail_permintaan">
                    <div class="accordion-item">
                        <h2 class="accordion-header" id="detail_permintaan_header">
                            <button class="accordion-button fs-4 fw-semibold collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#detail_permintaan_body" aria-expanded="true" aria-controls="detail_permintaan">
                                Detail Permintaan
                            </button>
                        </h2>
                        <div id="detail_permintaan_body" class="accordion-collapse collapse" aria-labelledby="detail_permintaan_header" data-bs-parent="#detail_permintaan">
                            <div class="accordion-body">
                                <div class="d-flex justify-content-center p-0">
                                    <table class="">
                                        <tr>
                                            <td class="w-25 fs-5">Nama Pengusul</td>
                                            <td>: <span class="fw-bold" id="detail_nama_pic"></span></td>
                                        </tr>
                                        <tr>
                                            <td class="w-25 fs-5">Email</td>
                                            <td>: <span class="fw-bold" id="detail_email"></span></td>
                                        </tr>
                                        <tr>
                                            <td class="w-25 fs-5">Unit Kerja</td>
                                            <td>: <span class="fw-bold" id="detail_unit_kerja"></span></td>
                                        </tr>
                                        <tr>
                                            <td class="w-25 fs-5">No Telpon</td>
                                            <td>: <span class="fw-bold" id="detail_no_telpon"></span></td>
                                        </tr>
                                        <tr>
                                            <td class="w-25 fs-5">Permintaan</td>
                                            <td>: <span class="fw-bold" id="detail_permintaan_req"></span></td>
                                        </tr>
                                        <tr>
                                            <td class="w-25 fs-5">Keterangan</td>
                                            <td>: <span class="fw-bold" id="detail_keterangan"></span></td>
                                        </tr>
                                        <tr>
                                            <td class="w-25 fs-5">File Upload</td>
                                            <td>: <span class="fw-bold" id="detail_file"></span></td>
                                        </tr>
                                        <tr>
                                            <td class="w-25 fs-5">Estimasi</td>
                                            <td>: <span class="fw-bold" id="detail_eta_date"></span></td>
                                        </tr>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item">
                        <h2 class="accordion-header" id="form_perubahan_header">
                            <button class="accordion-button fs-4 fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#form_perubahan_body" aria-expanded="false" aria-controls="form_perubahan_body">
                            Form Perubahan Status
                            </button>
                        </h2>
                        <div id="form_perubahan_body" class="accordion-collapse collapse show" aria-labelledby="form_perubahan_header" data-bs-parent="#detail_permintaan">
                            <div class="accordion-body">
                                <form id="form_update" class="form" enctype="multipart/form-data">
                                    <div class="fv-row mb-7">
                                        <label class="required fw-semibold fs-6 mb-2">Status</label>
                                        <input type="hidden" id="permintaan_id" name="permintaan_id">
                                        <select class="form-select form-select-sm" data-control="select2" data-placeholder="Select an option" name="status_form" id="status_form" data-allow-clear="true">
                                            <option value=""></option>
                                            @foreach ($status as $item)
                                                @if ($item->status != 'Open')
                                                    <option value="{{ $item->id }}">{{ $item->status }}</option>
                                                @endif
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="fv-row mb-7 d-none" id="eta_div">
                                        <label class="required fw-semibold fs-6 mb-2">Estimasi Tanggal Selesai</label>
                                        <input class="form-control form-control-sm" name="eta_form" id="eta_form"/>
                                    </div>
                                    <div class="fv-row mb-7">
                                        <label class="fw-semibold fs-6 mb-2">Keterangan</label>
                                        <textarea class="form-control form-control-sm" name="keterangan_form" id="keterangan_form" rows="5"></textarea>
                                    </div>
                                    <div class="fv-row mb-7">
                                        <label class="fw-semibold fs-6 mb-2">File Pendukung</label>
                                        <div class="input-group">
                                            <div class="d-flex align-items-center gap-3">
                                                <button type="button" class="btn btn-primary btn-sm" id="btn_upload">
                                                    Upload File
                                                </button>
                                                <input type="file" id="file_upload_form" name="file_upload_form[]" class="d-none" multiple>
                                                <div id="file_chips" class="d-flex flex-wrap gap-2 border border-secondary rounded px-1 py-2"></div>
                                            </div>
                                        </div>
                                        <span class="fw-bold">File berformat Excel, PPT, PNG, JPG, JPEG dan PDF dengan maksimal 15mb per file</span>
                                    </div>
                                    <button id="form_update_submit" type="submit" class="btn btn-primary">
                                        <span class="indicator-label">
                                            Submit
                                        </span>
                                        <span class="indicator-progress">
                                            Please wait... <span class="spinner-border spinner-border-sm align-middle ms-2"></span>
                                        </span>
                                    </button>
                                    <!--end::Actions-->
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" tabindex="-1" id="history_modal" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">History</h3>

                <!--begin::Close-->
                <div class="btn btn-icon btn-sm btn-active-light-primary ms-2" data-bs-dismiss="modal" aria-label="Close">
                    <i class="fa-solid fa-xmark fs-1"><span class="path1"></span><span class="path2"></span></i>
                </div>
                <!--end::Close-->
            </div>

            <div class="modal-body">
                <div class="accordion" id="history_permintaan">
                    <div class="accordion-item">
                        <h2 class="accordion-header" id="history_permintaan_header">
                            <button class="accordion-button fs-4 fw-semibold collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#history_permintaan_body" aria-expanded="true" aria-controls="history_permintaan">
                                Detail Permintaan
                            </button>
                        </h2>
                        <div id="history_permintaan_body" class="accordion-collapse collapse" aria-labelledby="history_permintaan_header" data-bs-parent="#history_permintaan">
                            <div class="accordion-body">
                                <div class="d-flex justify-content-center p-0">
                                    <table class="">
                                        <tr>
                                            <td class="w-25 fs-5">Nama PIC</td>
                                            <td>: <span class="fw-bold" id="history_nama_pic"></span></td>
                                        </tr>
                                        <tr>
                                            <td class="w-25 fs-5">Email</td>
                                            <td>: <span class="fw-bold" id="history_email"></span></td>
                                        </tr>
                                        <tr>
                                            <td class="w-25 fs-5">Unit Kerja</td>
                                            <td>: <span class="fw-bold" id="history_unit_kerja"></span></td>
                                        </tr>
                                        <tr>
                                            <td class="w-25 fs-5">No Telpon</td>
                                            <td>: <span class="fw-bold" id="history_no_telpon"></span></td>
                                        </tr>
                                        <tr>
                                            <td class="w-25 fs-5">Permintaan</td>
                                            <td>: <span class="fw-bold" id="history_permintaan_req"></span></td>
                                        </tr>
                                        <tr>
                                            <td class="w-25 fs-5">Keterangan</td>
                                            <td class="d-flex gap-1">: <div class="fw-bold text-break" style="max-width: 100%;" id="history_keterangan"></div></td>
                                        </tr>
                                        <tr>
                                            <td class="w-25 fs-5">File Upload</td>
                                            <td>: <span class="fw-bold" id="history_file"></span></td>
                                        </tr>
                                        <tr>
                                            <td class="w-25 fs-5">Estimasi</td>
                                            <td>: <span class="fw-bold" id="history_eta_date"></span></td>
                                        </tr>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item">
                        <h2 class="accordion-header" id="history_header">
                            <button class="accordion-button fs-4 fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#history_body" aria-expanded="false" aria-controls="history_body">
                            History
                            </button>
                        </h2>
                        <div id="history_body" class="accordion-collapse collapse show" aria-labelledby="form_perubahan_header" data-bs-parent="#history_permintaan">
                            <div class="accordion-body d-flex justify-content-center">
                                <div class="timeline-label" id="timeline_history">

								</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
@endsection

@section('custom_js')
@include('admin.permintaan.komplain.komplain_js')
<script>
    let TABLE_OPEN = null;
    let TABLE_PROCCESS = null;
    let TABLE_FINISHED = null;
    var target = document.querySelector("#detail_permintaan");
    var targetHistory = document.querySelector("#history_permintaan");
    var blockUI = new KTBlockUI(target);
    var blockUIHistory = new KTBlockUI(targetHistory);
    let fileList = [];

    // Define form element
    const form = document.getElementById('form_update');

    var validator = FormValidation.formValidation(
        form,
        {
            fields: {
                'status_form': {
                    validators: {
                        notEmpty: {
                            message: 'Status masih kosong'
                        }
                    }
                },
                'eta_form': {
                    validators: {
                        callback: {
                            message: 'Tanggal estimasi masih kosong',
                            callback: function(input) {
                                let status = $('#status_form').val();

                                if (status != 2) {
                                    return true;
                                }

                                return input.value !== "";
                            }
                        }
                    }
                },
                'file_upload_form[]': {
                    validators: {
                        callback: {
                            message: 'Ada file yang tidak berformat PNG, JPG, JPEG dan PDF atau lebih 5mb',
                            callback: function () {
                                // kosong
                                // console.log(fileList);
                                
                                // if (!fileList || fileList.length === 0) {
                                //     this.message = 'File masih kosong';
                                //     return false;
                                // }

                                const allowedExt = ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp', 'pdf', 'xls', 'xlsx', 'ppt', 'pptx'];
                                const maxSize = 15 * 1024 * 1024;

                                for (let file of fileList) {
                                    const ext = file.name.split('.').pop().toLowerCase();

                                    if (!allowedExt.includes(ext)) {
                                        this.message = `Format file ${file.name} tidak didukung`;
                                        return false;
                                    }

                                    if (file.size > maxSize) {
                                        this.message = `Ukuran file ${file.name} melebihi 15 MB`;
                                        return false;
                                    }
                                }

                                // SEMUA VALID
                                return true;
                            }
                        }
                    }
                },
            },

            plugins: {
                trigger: new FormValidation.plugins.Trigger(),
                bootstrap: new FormValidation.plugins.Bootstrap5({
                    rowSelector: '.fv-row',
                    eleInvalidClass: '',
                    eleValidClass: ''
                })
            }
        }
    );

    // Submit button handler
    const submitButton = document.getElementById('form_update_submit');
    submitButton.addEventListener('click', function (e) {
        // Prevent default button action
        e.preventDefault();

        // Validate form before submit
        if (validator) {
            validator.validate().then(function (status) {
                if (status == 'Valid') {
                    submitButton.setAttribute('data-kt-indicator', 'on');
                    submitButton.disabled = true;
                    setTimeout(function () {
                        // form.submit();
                    }, 2000);
                    updatePermintaan();
                }
            });
        }
    });
    
    $(document).ready(function(){
        blockUI.block();
        blockUIHistory.block();

        let eta_form = $("#eta_form").flatpickr({
            dateFormat: "d-m-Y",
            minDate: "today"
        });

        $('#date_filter').flatpickr({
            mode: "range",
            dateFormat: "d-m-Y",
        });


        $('#rubah_status_modal').on('shown.bs.modal', function (event) {
            const button = $(event.relatedTarget);
            const id = button.data('id');
            getPermintaanDetail(id);
            
            
        });
        $('#rubah_status_modal').on('hidden.bs.modal', function () {
            blockUI.block();
            resetFormUpdate();
        });

         $('#history_modal').on('shown.bs.modal', function (event) {
            const button = $(event.relatedTarget);
            const id = button.data('id');
            getHistory(id);
        });
        $('#history_modal').on('hidden.bs.modal', function () {
            blockUIHistory.block();
        });

        TABLE_OPEN = $('#table_open').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: "/admin/get_list_permintaan",
                type: "POST",
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                data: function (d) {
                    d.status = 1;
                    d.tanggal = $('#date_filter').val();
                },
                error: function (xhr, error, thrown) {
                    if (xhr.status === 401 || xhr.status === 419) {
                        window.location.reload();
                    }
                }
            },
            columns: [
                { data: 'ticket_no', name: 'ticket_no' },
                { data: 'pic', name: 'pic', orderable: false, searchable: false },
                { data: 'unit_kerja', name: 'unit_kerja' },
                { data: 'permintaan', name: 'permintaan' },
                { 
                    data: 'status.status', 
                    name: 'status', 
                    render: function(data, type, row){
                        let classColorBullet = '';
                        let classColorText = '';

                        if(row.status_id == 2){
                            classColorBullet = 'bg-primary';
                            classColorText = 'text-primary';
                        } else if(row.status_id == 3) {
                            classColorBullet = 'bg-success';
                            classColorText = 'text-success';
                        } else if(row.status_id == 4 || row.status_id == 5) {
                            classColorBullet = 'bg-danger';
                            classColorText = 'text-danger';
                        }

                        return `<li class="d-flex align-items-center ${classColorText}">
                            <span class="bullet bullet-dot ${classColorBullet} me-2 h-10px w-10px"></span>${data}
                        </li>`;
                    }
                },
                { data: 'created_at', name: 'created_at' },
                { data: 'action', name: 'action', orderable: false, searchable: false },
            ]
        });

        TABLE_PROCCESS = $('#table_proccess').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: "/admin/get_list_permintaan",
                type: "POST",
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                data: function (d) {
                    d.status = 2;
                    d.tanggal = $('#date_filter').val();
                },
                error: function (xhr, error, thrown) {
                    if (xhr.status === 401 || xhr.status === 419) {
                        window.location.reload();
                    }
                }
            },
            columns: [
                { data: 'ticket_no', name: 'ticket_no' },
                { data: 'pic', name: 'pic', orderable: false, searchable: false },
                { data: 'unit_kerja', name: 'unit_kerja' },
                { data: 'permintaan', name: 'permintaan' },
                { 
                    data: 'status.status', 
                    name: 'status', 
                    render: function(data, type, row){
                        let classColorBullet = '';
                        let classColorText = '';

                        if(row.status_id == 2){
                            classColorBullet = 'bg-primary';
                            classColorText = 'text-primary';
                        } else if(row.status_id == 3) {
                            classColorBullet = 'bg-success';
                            classColorText = 'text-success';
                        } else if(row.status_id == 4 || row.status_id == 5) {
                            classColorBullet = 'bg-danger';
                            classColorText = 'text-danger';
                        }

                        return `<li class="d-flex align-items-center ${classColorText}">
                            <span class="bullet bullet-dot ${classColorBullet} me-2 h-10px w-10px"></span>${data}
                        </li>`;
                    }
                },
                { data: 'created_at', name: 'created_at' },
                { data: 'action', name: 'action', orderable: false, searchable: false },
            ]
        });

        TABLE_FINISHED = $('#table_finished').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: "/admin/get_list_permintaan",
                type: "POST",
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                data: function (d) {
                    d.status = [3, 4, 5];
                    d.tanggal = $('#date_filter').val();
                }
            },
            columns: [
                { data: 'ticket_no', name: 'ticket_no' },
                { data: 'pic', name: 'pic', orderable: false, searchable: false },
                { data: 'unit_kerja', name: 'unit_kerja' },
                { data: 'permintaan', name: 'permintaan' },
                { 
                    data: 'status.status', 
                    name: 'status', 
                    render: function(data, type, row){
                        let classColorBullet = '';
                        let classColorText = '';

                        if(row.status_id == 2){
                            classColorBullet = 'bg-primary';
                            classColorText = 'text-primary';
                        } else if(row.status_id == 3) {
                            classColorBullet = 'bg-success';
                            classColorText = 'text-success';
                        } else if(row.status_id == 4 || row.status_id == 5) {
                            classColorBullet = 'bg-danger';
                            classColorText = 'text-danger';
                        }

                        return `<li class="d-flex align-items-center ${classColorText}">
                            <span class="bullet bullet-dot ${classColorBullet} me-2 h-10px w-10px"></span>${data}
                        </li>`;
                    }
                },
                { data: 'created_at', name: 'created_at' },
                { data: 'action', name: 'action', orderable: false, searchable: false },
            ]
        });

        $('#btn_cari').click(function(){
            TABLE_OPEN.ajax.reload();
            TABLE_PROCCESS.ajax.reload();
            TABLE_FINISHED.ajax.reload();
        });

        $('#clearFile').click(function () {
            $('#file_upload_form').val('');
        });

        $('#status_form').on('change', function(){
            let value = $(this).val();
            if(value == 2) {
                $('#eta_div').removeClass('d-none');
            } else {
                $('#eta_div').addClass('d-none');
                $("#eta_form").flatpickr({
                    dateFormat: "d-m-Y",
                    minDate: "today"
                }).clear();
            }
        })
    });

    function getPermintaanDetail(id) {
        $.ajax({
            url: '/admin/get_permintaan',
            type: "POST",
            data: {
                id: id,
            },
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            success: function (response) {
                if(response.status) {
                    blockUI.release();
                    const data = response.data;
                    const listFileDukung = JSON.parse(data.file_dukung);
                    
                    const fileDukung = listFileDukung.map((v, i) => {
                        return `<a href="/admin/list_permintaan/file_upload/${v}" target="_blank">Lihat File-${i + 1}</a>`
                    });

                    $('#permintaan_id').val(data.id);
                    $('#detail_nama_pic').html(data.pic);
                    $('#detail_email').html(data.email);
                    $('#detail_unit_kerja').html(data.unit_kerja);
                    $('#detail_no_telpon').html(data.no_telpon);
                    $('#detail_permintaan_req').html(data.permintaan);
                    $('#detail_keterangan').html(data.keterangan ?? '-');
                    $('#detail_file').html(fileDukung.length > 0 ? fileDukung.join(', ') : '-');
                    $('#detail_eta_date').html(data.tanggal_estimasi ?? '-');
                }
            },
            error: function (xhr) {
                toastr.error(xhr.responseJSON?.msg ?? 'oops something wrong!!');
                console.log('Error:', xhr.responseJSON);
            }
        });
    }

    function resetFormUpdate() {
        $('#status_form').val(null).trigger('change');
        $('#keterangan_form').val('');
        $('#file_upload_form').val('');
        $("#eta_form").flatpickr({
            dateFormat: "d-m-Y",
            minDate: "today"
        }).clear();
    }

    function updatePermintaan() {
        let formData = new FormData($('#form_update')[0]);
        fileList.forEach(file => {
            formData.append('file_upload_form[]', file);
        });
        

        $.ajax({
            url: '/admin/update_permintaan',
            type: 'POST',
            data: formData,
            contentType: false,
            processData: false,
            headers: {
                'X-CSRF-TOKEN': "{{ csrf_token() }}"
            },
            success: function (res) {
                if(res.status) {
                    toastr.success(res.msg);
                    submitButton.removeAttribute('data-kt-indicator');
                    submitButton.disabled = false;
                    TABLE_OPEN.ajax.reload();
                    TABLE_PROCCESS.ajax.reload();
                    TABLE_FINISHED.ajax.reload();
                    sendEmail(res.data.history_id);
                    fileList = [];
                    renderChips();
                    $('#rubah_status_modal').modal('hide');
                }
            },
            error: function (xhr) {
                toastr.error(xhr.responseJSON?.msg ?? 'oops something wrong!!');
                console.log(xhr);
                TABLE_OPEN.ajax.reload();
                TABLE_PROCCESS.ajax.reload();
                TABLE_FINISHED.ajax.reload();
                $('#rubah_status_modal').modal('hide');
            }
        });
    }

    function getHistory(id) {
        $.ajax({
            url: '/admin/get_history',
            type: "POST",
            data: {
                id: id,
            },
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            success: function (response) {
                if(response.status) {
                    blockUIHistory.release();
                    $('#timeline_history').html('');
                    const data = response.data;
                    const detail = data.detail;
                    const history = data.history;
                    const listFileDukung = JSON.parse(detail.file_dukung);
                    
                    const fileDukung = listFileDukung.map((v, i) => {
                        return `<a href="/admin/list_permintaan/file_upload/${v}" target="_blank">Lihat File-${i + 1}</a>`
                    });
                    
                    $('#history_nama_pic').html(detail.pic);
                    $('#history_email').html(detail.email);
                    $('#history_unit_kerja').html(detail.unit_kerja);
                    $('#history_no_telpon').html(detail.no_telpon);
                    $('#history_permintaan_req').html(detail.permintaan);
                    $('#history_keterangan').html(detail.keterangan ?? '-');
                    $('#history_file').html(fileDukung.length > 0 ? fileDukung.join(', ') : '-');
                    $('#history_eta_date').html(detail.tanggal_estimasi ?? '-');

                    history.forEach((element, index) => {
                        let userInput = element.user?.name ?? detail.pic;
                        let sendEmail = element.is_send_email == 1 ? 'Sudah' : 'Belum';
                        let classStatus = '';
                        if(element.status_id == 2) {
                            classStatus = 'text-primary';
                        } else if(element.status_id == 3) {
                            classStatus = 'text-success';
                        } else if([4, 5].includes(element.status_id)) {
                            classStatus = 'text-danger';
                        }
                        let listFile = null;
                        if(element.file) {
                            cekFile = safeJsonParse(element.file);
                            if(Array.isArray(cekFile)){
                                listFile = cekFile.map((v, i) => {
                                    return `<a href="/admin/list_permintaan/file_upload/${v}" target="_blank">File-${i + 1}</a>`
                                }).join(', ');
                            } else {
                                listFile = `<a href="/file_upload/${cekFile}" target="_blank">File-1</a>`;
                            }
                        }
                        console.log(listFile);
                        
                        
                        let rowSendEmail = `<tr>
                                                    <td>Email sudah dikirim</td>
                                                    <td><div class="d-flex align-items-center gap-2">: <span class="fw-bold" id="status_email_${element.id}">${sendEmail}</span><div type="button" class="btn btn-sm btn-primary" onclick="sendEmail(${element.id})">Kirim Ulang</div></td>
                                                </tr>`;
                        // if(element.status_id == 1){
                        //     rowSendEmail = '';
                        // }

                        let fileString = `<tr>
                                                    <td>file</td>
                                                    <td>: <span class="fw-bold">${listFile ? listFile : '-'}</span></td>
                                                </tr>`;
                        if(element.status_id == 1){
                            fileString = '';
                        }

                        let stringTimeline = `<div class="timeline-item">
										<div class="timeline-label fw-bold text-gray-800 fs-6"></div>
										<div class="timeline-badge">
											<i class="fa-regular fa-circle fs-5 ${classStatus}">
												<span class="path1"></span>
												<span class="path2"></span>
											</i>
										</div>
										<div class="timeline-content text-gray-700 ps-3 fs-6">
                                            <div class="fs-4 mb-1 ${classStatus}">
                                                <span class="fw-bold">${element.status?.status ?? '-'}</span>
                                            </div>
                                            <table>
                                                <tr>
                                                    <td>User Input</td>
                                                    <td>: <span class="fw-bold">${userInput}</span></td>
                                                </tr>
                                                <tr>
                                                    <td>Tanggal Input</td>
                                                    <td>: <span class="fw-bold">${element.created_at}</span></td>
                                                </tr>
                                                ${rowSendEmail}
                                                ${fileString}
                                                <tr>
                                                    <td>Keterangan</td>
                                                    <td class="d-flex gap-1">: <div class="fw-bold text-expand" data-bs-toggle="tooltip" data-bs-placement="top" title="${element.keterangan ?? '-'}" id="history_${index}">${truncate(element.keterangan, `history_${index}`)}</div></td>
                                                </tr>
                                            </table>
                                        </div>
									</div>`;
                        
                        $('#timeline_history').append(stringTimeline);
                    });
                }
            },
            error: function (xhr) {
                toastr.error(xhr.responseJSON?.msg ?? 'oops something wrong!!');
                console.log('Error:', xhr.responseJSON);
            }
        });
    }

    function sendEmail(id) {
        $.ajax({
            url: '/admin/send_email',
            type: "POST",
            data: {
                id: id,
            },
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            success: function (response) {
                if(response.status) {
                    toastr.success(response.msg);
                    $(`#status_email_${id}`).html('Sudah');
                }
            },
            error: function (xhr) {
                toastr.error(xhr.responseJSON?.msg ?? 'oops something wrong!!');
                console.log('Error:', xhr.responseJSON);
            }
        });
    }

    function truncate(text, id, limit = 50) {
        
        if (!text) return '-'
        return text.length > limit
            ? text.slice(0, limit) + `... <span data-text="${text}" class="text-primary small toggle-text" onclick="readMore(this, '${id}')" type="button">Lihat selengkapnya</span>`
            : text
    }

    function readMore(el, id) {
        const $btn  = $(el);
        const $text = $btn.closest('.text-expand');

        $text.toggleClass('expanded');
        const textPanjang = $(`#${id}`).attr('title');
        let text = textPanjang + ' ' + `<span data-text="${textPanjang}" class="text-primary small toggle-text" onclick="readMore(this, '${id}')" type="button">Tutup</span>`;

        if(!$text.hasClass('expanded')) {
            text = truncate(textPanjang, id);
            console.log(text);
            
        }
        $(`#${id}`).html(text);
    }

    $(function () {

        $('#btn_upload').on('click', function () {
            $('#file_upload_form').trigger('click');
        });

        $('#file_upload_form').on('change', function () {
            fileList = fileList.concat(Array.from(this.files));
            updateInput();
            renderChips();

            validateFiles();
            $(this).val('');
        });

        $('#file_chips').on('click', '.remove', function () {
            const index = $(this).data('index');
            fileList.splice(index, 1);

            updateInput();
            renderChips();
            validateFiles();
        });
    });

    function updateInput() {
        const dt = new DataTransfer();
        fileList.forEach(file => dt.items.add(file));
        document.getElementById('file_upload_form').files = dt.files;
    }

    function validateFiles() {
        // RESET status dulu biar nggak stuck
        validator.resetField('file_upload_form[]', true);

        // VALIDASI ulang
        validator.validateField('file_upload_form[]');
    }

    function renderChips() {
        $('#file_chips').empty();
        fileList.forEach((file, index) => {
            $('#file_chips').append(`
                <div class="file-chip">
                    <span>${file.name}</span>
                    <span class="text-danger remove fw-bold" data-index="${index}" type="button">&times;</span>
                </div>
            `);
        });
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