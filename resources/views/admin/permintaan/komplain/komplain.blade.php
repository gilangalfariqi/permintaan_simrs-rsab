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
    <button class="btn btn-primary btn-sm" id="btn_cari_komplain">Cari</button>
</div>
<nav>
  <div class="nav nav-tabs" id="nav-tab" role="tablist">
    <button class="nav-link active" id="nav-open-komplain-tab" data-bs-toggle="tab" data-bs-target="#nav-open-komplain" type="button" role="tab" aria-controls="nav-open-komplain" aria-selected="true">Open <span class="badge bg-danger py-2 px-3 text-white" id="total_permintaan_baru"></span></button>
    <button class="nav-link" id="nav-ditugaskan-komplain-tab" data-bs-toggle="tab" data-bs-target="#nav-ditugaskan-komplain" type="button" role="tab" aria-controls="nav-open-komplain" aria-selected="false">Ditugaskan <span class="badge bg-danger py-2 px-3 text-white" id="total_tugas"></span></button>
    <button class="nav-link" id="nav-proccess-tab" data-bs-toggle="tab" data-bs-target="#nav-proccess-komplain" type="button" role="tab" aria-controls="nav-proccess-komplain" aria-selected="false">Proses</button>
    <button class="nav-link" id="nav-finished-tab" data-bs-toggle="tab" data-bs-target="#nav-finished-komplain" type="button" role="tab" aria-controls="nav-finished-komplain" aria-selected="false">Histori</button>
  </div>
</nav>
<div class="tab-content" id="nav-tabContent">
    <div class="tab-pane fade show active" id="nav-open-komplain" role="tabpanel" aria-labelledby="nav-open-tab">
        <div class="table-responsive">
            <table id="table_komplain_open" class="table table-row-bordered gy-5">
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
    </div>
    <div class="tab-pane fade" id="nav-ditugaskan-komplain" role="tabpanel" aria-labelledby="nav-ditugaskan-tab">
        <div class="table-responsive">
            <table id="table_komplain_ditugaskan" class="table table-row-bordered gy-5">
                <thead>
                    <tr>
                        <th>Nomor Tiket</th>
                        <th>Nama Pengusul</th>
                        <th style="min-width: 20rem;">Deskripsi</th>
                        {{-- <th>Permintaan</th>
                        <th>Kerusakan</th>
                        <th>Extension</th>
                        <th>Keterangan</th> --}}
                        <th>Teknisi</th>
                        <th>Status</th>
                        <th style="min-width: 10rem;">Tanggal dan Waktu Dibuat</th>
                        <th>#</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>
    <div class="tab-pane fade" id="nav-proccess-komplain" role="tabpanel" aria-labelledby="nav-proccess-tab">
        <div class="table-responsive">
            <table id="table_komplain_proccess" class="table table-row-bordered gy-5">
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
    </div>
    <div class="tab-pane fade" id="nav-finished-komplain" role="tabpanel" aria-labelledby="nav-finished-tab">
        <table id="table_komplain_finished" class="table table-row-bordered gy-5">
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
</div>
<form id="form_update_komplain">
    @csrf
    <!-- <input type="hidden" name="permintaan_id" id="permintaan_id"> -->
    <div class="modal fade" tabindex="-1" id="proses_modal">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow"> <!-- Header -->
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"> Penugasan Komplain </h5> <button type="button"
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
                        </div>
                    </div>
                </div> <!-- Footer -->
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"> Close
                    </button>
                    <button id="form_update_submit_komplain" type="submit" class="btn btn-primary"> Simpan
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