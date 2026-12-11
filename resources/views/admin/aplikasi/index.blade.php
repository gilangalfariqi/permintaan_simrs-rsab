@extends('template.layout_admin')
@section('custom_css')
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
<div class="mb-5">
    <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#modalCreate">Tambah</button>
</div>
<div class="table-responsive">
    <table id="table" class="table table-row-bordered gy-5">
        <thead>
            <tr>
                <th>Nama</th>
                <th>Url</th>
                <th>Keterangan</th>
                <th>gambar</th>
                <th>Juknis</th>
                <th>#</th>
            </tr>
        </thead>
    </table>
</div>
@include('admin.aplikasi.modal.create')

<div class="modal fade" id="modalEdit" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h1 class="modal-title fs-5">Edit Aplikasi</h1>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form enctype="multipart/form-data" method="POST" id="formEdit">
                @csrf
                <input type="hidden" id="edit_id">
                <div class="modal-body">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-6 mb-2">
                            <label class="form-label">Nama <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="name" id="edit_name" required />
                        </div>
                        <div class="col-md-6 mb-2">
                            <label class="form-label">Url <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="url" id="edit_url" required />
                        </div>
                        <div class="col-md-6 mb-2">
                            <label class="form-label">Upload Juknis</label>
                            <input type="file" class="form-control" name="file_juknis" id="edit_file_juknis"/>
                        </div>
                        <div class="col-md-6 mb-2">
                            <label class="form-label">Gambar</label>
                            <input type="file" class="form-control" name="gambar" id="edit_gambar"/>
                        </div>
                        <div class="col-md-12 mb-2">
                            <label class="form-label">Keterangan</label>
                            <textarea class="form-control" name="keterangan" id="edit_keterangan"></textarea>
                        </div>
                        <div class="col-md-12 mb-2">
                            <small class="text-muted">Kosongkan gambar/juknis jika tidak ingin mengganti file.</small>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="submit" class="btn btn-primary">Update</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@section('custom_js')
<script>
    let TABLE = null;
    let formIndex = 1;


    function buildFormItem(index) {
        return `
            <div class="row g-3 align-items-end aplikasi-form-item mt-2 border-top pt-4" data-index="${index}">
                <div class="col-md-6 mb-2">
                    <label class="form-label">Nama <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="data[${index}][name]" required />
                </div>
                <div class="col-md-6 mb-2">
                    <label class="form-label">Url <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="data[${index}][url]" required />
                </div>
                <div class="col-md-6 mb-2">
                    <label class="form-label">Juknis</label>
                    <input type="file" class="form-control" name="data[${index}][file_juknis]"/>
                </div>
                <div class="col-md-6 mb-2">
                    <label class="form-label">Gambar</label>
                    <input type="file" class="form-control" name="data[${index}][gambar]"/>
                </div>
                <div class="col-md-11 mb-2">
                    <label class="form-label">Keterangan</label>
                    <textarea class="form-control" name="data[${index}][keterangan]"></textarea>
                </div>
                <div class="col-md-1 mb-2">
                    <button type="button" class="btn btn-sm btn-danger w-100 btn-remove-form">Hapus</button>
                </div>
            </div>
        `;
    }

    function addForm() {
        $('#dynamicFormContainer').append(buildFormItem(formIndex));
        formIndex++;
    }

    function resetCreateForm() {
        $('#formCreate')[0].reset();
        $('#dynamicFormContainer').html('');
        formIndex = 1;
    }

    $(document).ready(function(){
        TABLE = $('#table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: "/admin/get_list_aplikasi",
                type: "POST",
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                error: function (xhr, error, thrown) {
                    if (xhr.status === 401 || xhr.status === 419) {
                        window.location.reload();
                    }
                }
            },
            columns: [
                { data: 'nama_aplikasi', name: 'nama_aplikasi' },
                {
                    data: 'url',
                    name: 'url',
                    render: function (data) {
                        if (!data) return '-';
                        return `<a href="${data}" target="_blank">${data}</a>`;
                    }
                },
                { data: 'keterangan', name: 'keterangan', defaultContent: '-' },
                { data: 'gambar', name: 'gambar', orderable: false, searchable: false },
                { data: 'file_juknis', name: 'file_juknis' },
                { data: 'action', name: 'action', orderable: false, searchable: false },
            ]
        });

        $('#btnAddForm').on('click', function () {
            addForm();
        });

        $(document).on('click', '.btn-remove-form', function () {
            $(this).closest('.aplikasi-form-item').remove();
        });

        $('#modalCreate').on('hidden.bs.modal', function () {
            resetCreateForm();
        });

        $('#formCreate').on('submit', function(e){
            e.preventDefault();
            const formData = new FormData(this);

            $.ajax({
                url: '/admin/aplikasi/store',
                type: 'POST',
                data: formData,
                contentType: false,
                processData: false,
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                success: function (res) {
                    if(res.status){
                        toastr.success(res.msg);
                        $('#modalCreate').modal('hide');
                        TABLE.ajax.reload();
                    }
                },
                error: function(xhr){
                    const msg = xhr.responseJSON?.message ?? xhr.responseJSON?.msg ?? 'Gagal menyimpan data';
                    toastr.error(msg);
                }
            });
        });

        $(document).on('click', '.btn-edit', function(){
            const id = $(this).data('id');

            $.ajax({
                url: `/admin/aplikasi/${id}`,
                type: 'GET',
                success: function (res) {
                    if(res.status){
                        const data = res.data;
                        $('#edit_id').val(data.id);
                        $('#edit_name').val(data.nama_aplikasi);
                        $('#edit_url').val(data.url);
                        $('#edit_keterangan').val(data.keterangan);
                        $('#edit_gambar').val('');
                        $('#edit_file_juknis').val('');
                        $('#modalEdit').modal('show');
                    }
                },
                error: function(){
                    toastr.error('Gagal mengambil data');
                }
            });
        });

        $('#formEdit').on('submit', function(e){
            e.preventDefault();
            const id = $('#edit_id').val();
            const formData = new FormData(this);

            $.ajax({
                url: `/admin/aplikasi/update/${id}`,
                type: 'POST',
                data: formData,
                contentType: false,
                processData: false,
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                success: function (res) {
                    if(res.status){
                        toastr.success(res.msg);
                        $('#modalEdit').modal('hide');
                        TABLE.ajax.reload();
                    }
                },
                error: function(xhr){
                    const msg = xhr.responseJSON?.message ?? xhr.responseJSON?.msg;
                    toastr.error(msg);
                }
            });
        });

        $(document).on('click', '.btn-delete', function(){
            const id = $(this).data('id');
            const name = $(this).data('name');

            if(!confirm(`Hapus aplikasi "${name}" ?`)) {
                return;
            }

            $.ajax({
                url: `/admin/aplikasi/delete/${id}`,
                type: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                success: function (res) {
                    if(res.status){
                        toastr.success(res.msg);
                        TABLE.ajax.reload();
                    }
                },
                error: function(xhr){
                    const msg = xhr.responseJSON?.message ?? xhr.responseJSON?.msg ?? 'Gagal hapus data';
                    toastr.error(msg);
                }
            });
        });
    });
</script>
@endsection
