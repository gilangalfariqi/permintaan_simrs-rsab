@extends('template.layout')
@section('custom_css')
<style>
    .file-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background-color: #e9ecef;
        border-radius: 20px;
        padding: 6px 10px;
        font-size: 14px;
    }

    .file-chip .remove {
        cursor: pointer;
        font-weight: bold;
        color: #dc3545;
    }

    #captcha-img {
        width: 100%;
    }

    .captcha-wrapper {
        display: flex;
        align-items: center;
        gap: 12px;
        height: 100%;
        padding: 8px;
        background: #f5f7fb;
        border-radius: 10px;
    }

    .captcha-preview {
        height: 58px;
        flex: 1;

        display: flex;
        align-items: center;
        justify-content: center;

        background:
            linear-gradient(135deg,
                rgba(255, 255, 255, .9),
                rgba(232, 236, 245, .9));

        border: 1px solid #dfe3eb;
        border-radius: 8px;

        overflow: hidden;
        user-select: none;
    }

    .captcha-code {
        font-size: 30px;
        font-weight: 600;
        letter-spacing: 8px;
        color: #343a40;
        font-style: italic;
        transform: rotate(-2deg);
    }
</style>
@endsection

@section('content')
<div class="container">
    <div class="card shadow w-100">
        <div class="card-body">
            <div class="card-title">
                <h1>Form Komplain IT</h1>
            </div>
            <!--begin::Form-->
            <form id="form_permintaan" class="form mt-10" action="/store_komplain" autocomplete="off" method="POST"
                enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="pic" id="pic">
                <input type="hidden" name="unit_kerja" id="unit_kerja">
                <div class="fv-row mb-7 row">
                    <div class="col-md-5">
                        <label class="required fw-semibold fs-4 mb-2">Jenis Pelapor</label>
                    </div>
                    <div class="col-md-7">
                        <div class="row g-2">
                            <div class="col-md-3 col-6">
                                <div class="form-check form-check-custom form-check-solid">
                                    <input class="form-check-input"
                                        type="radio"
                                        name="jenis_pelapor"
                                        value="internal"
                                        id="internal">
                                    <label class="form-check-label" for="internal">
                                        Internal
                                    </label>
                                </div>
                            </div>
                            <div class="col-md-3 col-6">
                                <div class="form-check form-check-custom form-check-solid">
                                    <input class="form-check-input"
                                        type="radio"
                                        name="jenis_pelapor"
                                        value="external"
                                        id="external">
                                    <label class="form-check-label" for="external">
                                        External
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Internal -->
                <div class="" id="div_internal" style="display:none;">
                    <div class="fv-row mb-7 row">
                        <div class="col-md-5">
                            <label class="required fw-semibold fs-4 mb-2">Unit Kerja</label>
                        </div>
                        <div class="col-md-7">
                            <select class="form-select" id="unit_kerja_internal" name="unit_kerja_internal" data-control="select2" data-placeholder="Select an option" value="{{ old('unit_kerja') }}">
                                <option></option>
                                @foreach ($list_unit as $item)
                                <option value="{{ $item->name }}">{{ $item->name }}</option>
                                @endforeach
                            </select>
                            <input type="text" name="unit_kerja_lainnya" id="unit_kerja_lainnya" class="form-control d-none mt-3" placeholder="Unit Kerja Lainnya" value="{{ old('unit_kerja_lainnya') }}" />
                        </div>
                    </div>
                    <div class="fv-row mb-7 row">
                        <div class="col-md-5">
                            <label class="required fw-semibold fs-4 mb-2">Ruangan</label>
                        </div>
                        <div class="col-md-7">
                            <select class="form-select" id="unit_kerja_select" data-control="select2">
                                <option value="">Pilih Ruangan</option>
                            </select>
                        </div>
                    </div>
                    <div class="fv-row mb-7 row">
                        <div class="col-md-5">
                            <label class="required fw-semibold fs-4 mb-2">Nama Pelapor</label>
                        </div>
                        <div class="col-md-7">
                            <select class="form-select" id="pegawai_select" name="pic_internal" data-control="select2">
                                <option value="">Pilih Pegawai</option>
                            </select>
                        </div>
                    </div>
                </div>
                <!-- External -->
                <div class="" id="div_external" style="display:none;">
                    <div class="fv-row mb-7 row">
                        <div class="col-md-5">
                            <label class="required fw-semibold fs-4 mb-2">Ruangan</label>
                        </div>
                        <div class="col-md-7">
                            <input type="text"
                                class="form-control"
                                id="lokasi_external"
                                placeholder="Masukkan nama ruangan">
                        </div>
                    </div>
                    <div class="fv-row mb-7 row">
                        <div class="col-md-5">
                            <label class="required fw-semibold fs-4 mb-2">Nama Pelapor</label>
                        </div>
                        <div class="col-md-7">
                            <input type="text"
                                class="form-control"
                                name="pic_eksternal"
                                id="pic_eksternal"
                                placeholder="Masukkan nama pelapor" />
                        </div>
                    </div>
                </div>
                <div class="fv-row mb-7 row">
                    <div class="col-md-5">
                        <label class="required fw-semibold fs-4 mb-2">Kategori Komplain</label>
                    </div>
                    <div class="col-md-7">
                        <div class="row g-3">
                            <div class="col-md-3 col-6">
                                <div class="form-check form-check-custom form-check-solid border rounded p-3 h-100">
                                    <input class="form-check-input me-2" type="radio" name="permintaan"
                                        id="permintaan_1" value="Hardware">
                                    <label class="form-check-label fw-semibold text-dark w-100"
                                        for="permintaan_1">
                                        🖥️ Hardware
                                    </label>
                                </div>
                            </div>
                            <div class="col-md-3 col-6">
                                <div class="form-check form-check-custom form-check-solid border rounded p-3 h-100">
                                    <input class="form-check-input me-2" type="radio" name="permintaan"
                                        id="permintaan_2" value="Jaringan">
                                    <label class="form-check-label fw-semibold text-dark w-100"
                                        for="permintaan_2">
                                        🌐 Jaringan
                                    </label>
                                </div>
                            </div>
                            <div class="col-md-3 col-6">
                                <div class="form-check form-check-custom form-check-solid border rounded p-3 h-100">
                                    <input class="form-check-input me-2" type="radio" name="permintaan"
                                        id="permintaan_3" value="Software">
                                    <label class="form-check-label fw-semibold text-dark w-100"
                                        for="permintaan_3">
                                        💻 Software
                                    </label>
                                </div>
                            </div>
                            <div class="col-md-3 col-6">
                                <div class="form-check form-check-custom form-check-solid border rounded p-3 h-100">
                                    <input class="form-check-input me-2" type="radio" name="permintaan"
                                        id="permintaan_4" value="Sistem Aplikasi">
                                    <label class="form-check-label fw-semibold text-dark w-100"
                                        for="permintaan_4">
                                        🗂️ Sistem Aplikasi
                                    </label>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>
                <div class="fv-row mb-7 row">
                    <div class="col-md-5">
                        <label class="required fw-semibold fs-4 mb-2">No Telepon</label>
                    </div>
                    <div class="col-md-7">
                        <input
                            type="text"
                            name="no_telepon"
                            id="no_telepon"
                            class="form-control mb-3 mb-lg-0"
                            placeholder="Masukkan no HP"
                            value="{{ old('no_telepon') }}"
                            maxlength="14" />
                        <small class="text-danger fst-italic">
                            <i class="fas fa-exclamation-circle"></i>
                            Nomor telepon akan digunakan sebagai verifikasi pembatalan komplain dengan memasukkan <strong>4 digit terakhir</strong>.
                        </small>
                    </div>
                </div>
                <div class="fv-row mb-7 row">
                    <div class="col-md-5">
                        <label class="required fw-semibold fs-4 mb-2">Extension</label>
                    </div>
                    <div class="col-md-7">
                        <input type="text" name="extension" class="form-control mb-3 mb-lg-0" placeholder="masukan extension" value="{{ old('extension') }}" />
                    </div>
                </div>
                <div class="fv-row mb-7 row">
                    <div class="col-md-5">
                        <label class="required fw-semibold fs-4 mb-2">Judul kerusakan</label>
                    </div>
                    <div class="col-md-7">
                        <input type="text" name="kerusakan" class="form-control mb-3 mb-lg-0" placeholder="masukan judul kerusakan"
                            value="{{ old('kerusakan') }}" />
                        <small class="text-muted fst-italic">
                            Contoh: Komputer, Printer, Jaringan internet, Monitor, dan lain-lain.
                        </small>
                    </div>
                </div>
                <div class="fv-row mb-7 row">
                    <div class="col-md-5">
                        <label class="fw-semibold fs-4 mb-2 required">Keterangan</label>
                    </div>
                    <div class="col-md-7">
                        <textarea class="form-control" name="keterangan" id="keterangan" rows="5" maxlength="500" placeholder="Masukkan Keterangan"
                            value="{{ old('keterangan') }}"></textarea>
                        <small class="text-muted fst-italic">
                            Contoh: Komputer tidak dapat menyala, Printer tidak bisa mencetak, Jaringan internet lambat, Monitor berkedip, dan lain-lain.
                        </small>
                    </div>
                </div>
                <div class="fv-row mb-7 row">
                    <div class="col-md-5">
                        <div class="captcha-wrapper">

                            <div class="captcha-preview">
                                <span class="captcha-code">
                                    {{ $captcha }}
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-7">
                        <input type="text" name="captcha" id="captcha" class="form-control mt-2"
                            placeholder="Masukkan captcha">
                    </div>
                </div>
                <button id="form_permintaan_submit" type="submit" class="btn btn-primary">
                    <span class="indicator-label">
                        Submit
                    </span>
                    <span class="indicator-progress">
                        Please wait... <span class="spinner-border spinner-border-sm align-middle ms-2"></span>
                    </span>
                </button>
                <a href="/Dashboard_user" type="button" class="btn btn-danger">Kembali</a>
                <!--end::Actions-->
                <input type="hidden" name="unit_kerja_final" id="unit_kerja_final">
            </form>

        </div>
    </div>
</div>
@endsection

@section('custom_js')
<script>
    $(document).ready(function() {
        $('.number_only').on('keypress', function(e) {
            if (!/[0-9]/.test(e.key)) {
                e.preventDefault();
            }
        });

        $('input[name="jenis_pelapor"]').on('change', function() {

            const jenisPelapor = $('input[name="jenis_pelapor"]:checked').val();

            if (jenisPelapor === 'internal') {
                $('#div_internal').show();
                $('#div_external').hide();
            } else {
                $('#div_internal').hide();
                $('#div_external').show();
            }

        });

        $('#unit_kerja_internal').on('change', function() {
            const unitKerja = $(this).val();
            // if (unitKerja == 'Lainnya') {
            //     $('#unit_kerja_lainnya').removeClass('d-none');
            // } else {
            //     $('#unit_kerja_lainnya').addClass('d-none');
            //     $('#unit_kerja_lainnya').val('');
            // }
            get_pegawai();
            get_ruangan();
        });


        $('input[name="no_telepon"]').on('input', function() {

            let value = this.value
                .replace(/\D/g, '') // hanya angka
                .substring(0, 16); // maksimal 16 digit + -

            value = value.match(/.{1,4}/g)?.join('-') ?? '';

            this.value = value;
        });

        $('input[name="extension"]').on('input', function() {
            this.value = this.value.replace(/\D/g, '').substring(0, 4);
        });

        $('#keterangan').maxlength({
            warningClass: "badge badge-success",
            limitReachedClass: "badge badge-danger"
        });
    });
    // Define form element
    const form = document.getElementById('form_permintaan');

    // console.log('SEBELUM VALIDATOR');
    var validator = FormValidation.formValidation(
        form, {
            fields: {
                'permintaan': {
                    validators: {
                        notEmpty: {
                            message: 'Permintaan masih kosong'
                        }
                    }
                },
                'no_telepon': {
                    validators: {
                        notEmpty: {
                            message: 'No Telepon masih kosong'
                        },
                        callback: {
                            message: 'No Telepon harus 10 - 13 digit',
                            callback: function(input) {
                                const phone = input.value.replace(/-/g, '');

                                return phone.length >= 10 &&
                                    phone.length <= 16;
                            }
                        }
                    }
                },
                'extension': {
                    validators: {
                        notEmpty: {
                            message: 'Extension masih kosong'
                        },
                        regexp: {
                            regexp: /^[0-9]+$/,
                            message: 'Extension hanya boleh angka'
                        },
                        stringLength: {
                            min: 3,
                            max: 6,
                            message: 'Extension harus 3 - 6 digit'
                        }
                    }
                },
                'kerusakan': {
                    validators: {
                        notEmpty: {
                            message: 'Judul kerusakan masih kosong'
                        }
                    }
                },
                'keterangan': {
                    validators: {
                        notEmpty: {
                            message: 'Keterangan masih kosong'
                        }
                    }
                },
                'captcha': {
                    validators: {
                        notEmpty: {
                            message: 'Captcha masih kosong'
                        },
                        callback: {
                            message: 'Captcha belum dicek',
                            callback: function(input) {
                                // client-side hanya cek kosong
                                return input.value.trim() !== '';
                            }
                        }
                    }
                },
            },

            plugins: {
                trigger: new FormValidation.plugins.Trigger(),
                bootstrap5: new FormValidation.plugins.Bootstrap5({
                    rowSelector: '.fv-row',
                    eleInvalidClass: '',
                    eleValidClass: ''
                })
            }
        }
    );

    validator.on('core.element.invalid', function(e) {
        console.log('INVALID FIELD:', e.field);
    });


    // Submit button handler
    form.addEventListener('submit', function(e) {
        e.preventDefault();

        validator.validate().then(function(status) {

            console.log(status);
            // console.log({
            //     unit: $('#unit_kerja').val(),
            //     pic: $('select[name="pic"]').val(),
            //     phone: $('input[name="no_telepon"]').val(),
            //     ext: $('input[name="extension"]').val(),
            //     captcha: $('#captcha').val()
            // });

            if (status == 'Valid') {

                const jenisPelapor = $('input[name="jenis_pelapor"]:checked').val();

                // ==========================================
                // VALIDASI UNIT KERJA & RUANGAN
                // ==========================================
                if (jenisPelapor === 'internal') {

                    const unitKerja = $('#unit_kerja_internal').val();
                    const ruangan = $('#unit_kerja_select').val();

                    // Cek Unit Kerja
                    if (!unitKerja) {
                        toastr.error('Unit Kerja belum diisi');

                        $('#unit_kerja_internal').select2('open');

                        return;
                    }

                    // Cek Ruangan
                    if (!ruangan) {
                        toastr.error('Ruangan belum diisi');

                        $('#unit_kerja_select').select2('open');

                        return;
                    }
                }

                // ==========================================
                // CEK CAPTCHA
                // ==========================================
                $.post('/check-captcha-v2', {
                    captcha: $('#captcha').val(),
                    _token: '{{ csrf_token() }}'
                }, function(res) {

                    console.log(res);

                    if (!res.status) {

                        toastr.error(res.msg);

                    } else {

                        const jenisPelapor = $('input[name="jenis_pelapor"]:checked').val();

                        if (jenisPelapor == 'internal') {

                            $('#unit_kerja_final')
                                .val($('#unit_kerja').val());

                            $('input[name="pic"]')
                                .val($('#pegawai_select').val());

                            $('input[name="unit_kerja"]')
                                .val($('#unit_kerja_select').val());

                        } else {

                            $('#unit_kerja_final')
                                .val($('#lokasi_external').val());

                            $('input[name="pic"]')
                                .val($('#pic_eksternal').val());

                            $('input[name="unit_kerja"]')
                                .val($('#lokasi_external').val());
                        }

                        form.submit();
                    }
                });
            }

        });
    });

    function reloadCaptcha() {
        $.get('/reload-captcha', function(res) {
            $('#captcha-img').attr('src', res.captcha);
            $('#captcha').val('');
        });
    }

    function get_ruangan() {
        const unit = $('#unit_kerja_internal').val();
        const data = {
            unit: unit
        };

        $.ajax({
            url: '/get_ruangan_by_unit',
            type: 'POST',
            data: data,
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            success: function(res) {
                const data = res.data;
                console.log(res);
                $('#unit_kerja_select').empty();
                $('#unit_kerja_select').append('<option value="">Pilih Ruangan</option>');
                data.forEach(function(item) {
                    $('#unit_kerja_select').append('<option value="' + item.name + '">' + item.name + '</option>');
                });

            },
            error: function(err) {
                toastr.error(err.responseJSON?.msg ?? 'oops something wrong!!');
            }
        });
    }

    function get_pegawai() {
        const unit = $('#unit_kerja_internal').val();
        const data = {
            unit: unit
        };

        $.ajax({
            url: '/get_pegawai_by_unit',
            type: 'POST',
            data: data,
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            success: function(res) {
                const data = res.data;
                console.log(data);
                $('#pegawai_select').empty();
                $('#pegawai_select').append('<option value="">Pilih Pegawai</option>');
                data.forEach(function(item) {
                    $('#pegawai_select').append('<option value="' + item.namalengkap + '">' + item.namalengkap + '</option>');
                });
            },
            error: function(err) {
                toastr.error(err.responseJSON?.msg ?? 'oops something wrong!!');
            }
        });
    }
</script>
@endsection