@extends('template.layout_admin')
@section('custom_css')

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
                <th>Username</th>
                <th>email</th>
                <th>Unit kerja</th>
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
                            <label class="form-label">username <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="url" id="edit_url" required />
                        </div>
                        <div class="col-md-6 mb-2">
                            <label class="form-label">email</label>
                            <input type="file" class="form-control" name="file_juknis" id="edit_file_juknis"/>
                        </div>
                        <div class="col-md-6 mb-2">
                            <label class="form-label">Unit kerja</label>
                            <input type="file" class="form-control" name="gambar" id="edit_gambar"/>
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

@endsection