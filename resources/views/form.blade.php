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
</style>
@endsection

@section('content')
<div class="container">
    <div class="card shadow">
        <div class="card-body">
            <div class="card-title"><h1>Form Permintaan IT</h1></div>
            <!--begin::Form-->
            <form id="form_permintaan" class="form mt-10" action="/store_request" autocomplete="off" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="fv-row mb-7 row">
                    <div class="col-md-5">
                        <label class="required fw-semibold fs-4 mb-2">Unit Kerja</label>
                    </div>
                    <div class="col-md-7">
                        <select class="form-select" id="unit_kerja" name="unit_kerja" data-control="select2" data-placeholder="Select an option" value="{{ old('unit_kerja') }}">
                            <option></option>
                            @foreach ($list_unit as $item)
                                <option value="{{ $item->name }}">{{ $item->name }}</option>
                            @endforeach
                            <option value="Lainnya">Lainnya</option>
                        </select>
                        <input type="text" name="unit_kerja_lainnya" id="unit_kerja_lainnya" class="form-control d-none mt-3" placeholder="Unit Kerja Lainnya" value="{{ old('unit_kerja_lainnya') }}" />
                    </div>
                </div>
                <div class="fv-row mb-7 row">
                    <div class="col-md-5">
                        <label class="required fw-semibold fs-4 mb-2">Permintaan</label>
                    </div>
                    <div class="col-md-7">
                        <div class="row">
                            <div class="col-md-4 mb-3 mb-sm-0">
                                <div class="form-check form-check-custom form-check-solid form-check-sm">
                                    <input class="" type="radio" name="permintaan" id="permintaan_1" value="Pembuatan Aplikasi Baru">
                                    <label class="form-check-label text-black" for="permintaan_1">
                                        Pembuatan Aplikasi Baru
                                    </label>
                                </div>
                            </div>
                            <div class="col-md-4 mb-3 mb-sm-0">
                                <div class="form-check form-check-custom form-check-solid form-check-sm">
                                    <input class="" type="radio" name="permintaan" id="permintaan_2" value="Pengembangan Aplikasi">
                                    <label class="form-check-label text-black" for="permintaan_2">
                                        Pengembangan Aplikasi
                                    </label>
                                </div>
                            </div>
                            <div class="col-md-4 mb-3 mb-sm-0">
                                <div class="form-check form-check-custom form-check-solid form-check-sm">
                                    <input class="" type="radio" name="permintaan" id="permintaan_3" value="Permintaan Data">
                                    <label class="form-check-label text-black" for="permintaan_3">
                                        Permintaan Data
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="fv-row mb-7 row">
                    <div class="col-md-5">
                        <label class="required fw-semibold fs-4 mb-2">Nama Pengusul</label>
                    </div>
                    <div class="col-md-7">
                        <input type="text" name="pic" class="form-control mb-3 mb-lg-0" placeholder="" value="{{ old('pic') }}" />
                    </div>
                </div>
                <div class="fv-row mb-7 row">
                    <div class="col-md-5">
                        <label class="required fw-semibold fs-4 mb-2">Email</label>
                    </div>
                    <div class="col-md-7">
                        <input type="email" name="email" class="form-control mb-3 mb-lg-0" placeholder="" value="{{ old('email') }}" />
                    </div>
                </div>
                <div class="fv-row mb-7 row">
                    <div class="col-md-5">
                        <label class="required fw-semibold fs-4 mb-2">No Telpon</label>
                    </div>
                    <div class="col-md-7">
                        <input type="text" name="no_telpon" class="form-control mb-3 mb-lg-0 number_only" placeholder="" value="{{ old('no_telpon') }}" />
                    </div>
                </div>
                <div class="fv-row mb-7 row">
                    <div class="col-md-5">
                        <label class="fw-semibold fs-4 mb-2 required">Keterangan</label>
                    </div>
                    <div class="col-md-7">
                        <textarea class="form-control" name="keterangan" id="keterangan" rows="5" maxlength="500" value="{{ old('keterangan') }}"></textarea>
                    </div>
                </div>
                <div class="fv-row mb-7 row">
                    <div class="col-md-5">
                        <label class="fw-semibold fs-4 mb-2 required">Upload File Pendukung(surat atau alur proses)</label>
                    </div>
                    <div class="col-md-7">
                        <div class="d-flex align-items-center gap-3">
                            <button type="button" class="btn btn-primary btn-sm" id="btn_upload">
                                Upload File
                            </button>
                            <input type="file" id="file_upload" name="file_upload[]" class="d-none" name="" multiple>
                            <div id="file_chips" class="d-flex flex-wrap gap-2 border border-secondary rounded px-1 py-2"></div>
                        </div>
                        <span>File berformat PNG, JPG, JPEG dan PDF dengan maksimal 5mb per file</span>
                    </div>
                </div>
                <div class="fv-row mb-7 row">
                    <div class="col-md-5">
                        <img src="/captcha/default" id="captcha-img">
                        <button type="button" onclick="reloadCaptcha()">↻</button>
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
                <a href="/" type="button" class="btn btn-danger">Kembali</a>
                <!--end::Actions-->
            </form>
    
        </div>
    </div>
</div>
@endsection

@section('custom_js')
<script>
    $(document).ready(function() {
        $('.number_only').on('keypress', function (e) {
            if (!/[0-9]/.test(e.key)) {
                e.preventDefault();
            }
        });

        $('#clearFile').click(function () {
            $('#file_upload').val('');
        });

        $('#unit_kerja').on('change', function(){
            const unitKerja = $(this).val();
            if(unitKerja == 'Lainnya'){
                $('#unit_kerja_lainnya').removeClass('d-none');
            } else {
                $('#unit_kerja_lainnya').addClass('d-none');
                $('#unit_kerja_lainnya').val('');
            }
        });

        $('#keterangan').maxlength({
            warningClass: "badge badge-success",
            limitReachedClass: "badge badge-danger"
        });
    });
    // Define form element
    const form = document.getElementById('form_permintaan');

    // Init form validation rules. For more info check the FormValidation plugin's official documentation:https://formvalidation.io/
    var validator = FormValidation.formValidation(
        form,
        {
            fields: {
                'unit_kerja': {
                    validators: {
                        notEmpty: {
                            message: 'Unit Kerja masih kosong'
                        }
                    }
                },
                'unit_kerja_lainnya': {
                    validators: {
                        callback: {
                            message: 'Unit kerja lainnya masih kosong',
                            callback: function(input) {
                                let status = $('#unit_kerja').val();

                                if (status != 'Lainnya') {
                                    return true;
                                }

                                return input.value !== "";
                            }
                        }
                    }
                },
                'permintaan': {
                    validators: {
                        notEmpty: {
                            message: 'Permintaan masih kosong'
                        }
                    }
                },
                'pic': {
                    validators: {
                        notEmpty: {
                            message: 'Nama Pengusul masih kosong'
                        }
                    }
                },
                'email': {
                    validators: {
                        emailAddress: {
                            message: 'Email belum valid'
                        },
                        notEmpty: {
                            message: 'Email masih kosong'
                        },
                    }
                },
                'no_telpon': {
                    validators: {
                        notEmpty: {
                            message: 'Nomor telpon masih kosong'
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
                'file_upload[]': {
                    validators: {
                        callback: {
                            message: 'Ada file yang tidak berformat PNG, JPG, JPEG dan PDF atau lebih 5mb',
                            callback: function () {
                                // kosong
                                if (!fileList || fileList.length === 0) {
                                    this.message = 'File masih kosong';
                                    return false;
                                }

                                const allowedExt = ['jpg','jpeg','png','gif','svg','webp','pdf'];
                                const maxSize = 5 * 1024 * 1024;

                                for (let file of fileList) {
                                    const ext = file.name.split('.').pop().toLowerCase();

                                    if (!allowedExt.includes(ext)) {
                                        this.message = `Format file ${file.name} tidak didukung`;
                                        return false;
                                    }

                                    if (file.size > maxSize) {
                                        this.message = `Ukuran file ${file.name} melebihi 5 MB`;
                                        return false;
                                    }
                                }

                                // SEMUA VALID
                                return true;
                            }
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
                            callback: function (input) {
                                // client-side hanya cek kosong
                                return input.value.trim() !== '';
                            }
                        }
                    }
                },
            },

            plugins: {
                // trigger: new FormValidation.plugins.Trigger(),
                bootstrap: new FormValidation.plugins.Bootstrap5({
                    rowSelector: '.fv-row',
                    eleInvalidClass: '',
                    eleValidClass: ''
                })
            }
        }
    );

    // Submit button handler
    const submitButton = document.getElementById('form_permintaan_submit');
    submitButton.addEventListener('click', function (e) {
        // Prevent default button action
        e.preventDefault();

        // Validate form before submit
        if (validator) {
            validator.validate().then(function (status) {
                if (status == 'Valid') {
                    submitButton.setAttribute('data-kt-indicator', 'on');
                    submitButton.disabled = true;
                    $.post('/check-captcha', {
                        captcha: $('#captcha').val(),
                        _token: '{{ csrf_token() }}'
                    }, function (res) {
                        if (!res.status) {
                            toastr.error(res.msg);
                            submitButton.removeAttribute('data-kt-indicator');
                            submitButton.disabled = false;
                            reloadCaptcha();
                        } else {
                            setTimeout(function () {
                                submitButton.removeAttribute('data-kt-indicator');
                                submitButton.disabled = false;
                                updateInput();
                            }, 2000);
                            const input = document.getElementById('file_upload');
                            const dataTransfer = new DataTransfer();

                            fileList.forEach(file => {
                                dataTransfer.items.add(file);
                            });

                            input.files = dataTransfer.files;

                            form.submit();
                        }
                    });
                }
            });
        }
    });

    let fileList = [];
    $(function () {

        $('#btn_upload').on('click', function () {
            $('#file_upload').trigger('click');
        });

        $('#file_upload').on('change', function () {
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

    function validateFiles() {
        // RESET status dulu biar nggak stuck
        validator.resetField('file_upload[]', true);

        // VALIDASI ulang
        validator.validateField('file_upload[]');
    }

    function updateInput() {
        const dt = new DataTransfer();
        fileList.forEach(file => dt.items.add(file));
        document.getElementById('file_upload').files = dt.files;
    }

    function renderChips() {
        $('#file_chips').empty();
        fileList.forEach((file, index) => {
            $('#file_chips').append(`
                <div class="file-chip">
                    <span>${file.name}</span>
                    <span class="remove" data-index="${index}">&times;</span>
                </div>
            `);
        });
    }

    function reloadCaptcha() {
        $.get('/reload-captcha', function (res) {
            $('#captcha-img').attr('src', res.captcha);
            $('#captcha').val('');
        });
    }
</script>
@endsection