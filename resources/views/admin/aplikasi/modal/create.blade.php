<div class="modal fade" id="modalCreate" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content">

      <!-- Modal Header -->
      <div class="modal-header">
        <h1 class="modal-title fs-5">Tambah Aplikasi</h1>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <!-- Modal Form -->
      <form enctype="multipart/form-data" method="POST" id="formCreate">
        @csrf
        <div class="modal-body">
            <div class="container">
                    <div class="row g-3 align-items-end aplikasi-form-item" data-index="0">
                        <div class="col-md-6 mb-2">
                            <label class="form-label">Nama <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="data[0][name]" required />
                        </div>
                        <div class="col-md-6 mb-2">
                            <label class="form-label">Url <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="data[0][url]" required />
                        </div>
                        <div class="col-md-6 mb-2">
                            <label class="form-label">Juknis</label>
                            <input type="file" class="form-control" name="data[0][file_juknis]"/>
                        </div>
                        <div class="col-md-6 mb-2">
                            <label class="form-label">Gambar</label>
                            <input type="file" class="form-control" name="data[0][gambar]"/>
                        </div>
                        <div class="col-md-12 mb-2">
                            <label class="form-label">Keterangan</label>
                            <textarea class="form-control" name="data[0][keterangan]"></textarea>
                        </div>
                    </div>
                <div id="dynamicFormContainer"></div>
                <button type="button" class="btn btn-outline-primary btn-sm mt-2" id="btnAddForm">
                + Tambah Form
                </button>
            </div>
        </div>

        <!-- Modal Footer -->
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
          <button type="submit" class="btn btn-primary">Simpan</button>
        </div>
      </form>

    </div>
  </div>
</div>
