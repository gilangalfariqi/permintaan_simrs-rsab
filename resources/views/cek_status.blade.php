@extends('template.layout')

@section('content')
<div class="container">
    <div class="card shadow">
        <div class="card-body">
            <div class="card-title d-flex justify-content-between align-items-center">
                <h1>Cek Status Permintaan</h1>
                <a href="/" class="btn btn-danger btn-sm">Kembali</a>
            </div>
            <div class="row mt-10">
                <div class="col-md-6">
                    <div class="d-flex gap-2">
                        <input type="text" name="ticket_no" id="ticket_no" class="form-control form-control-sm" placeholder="Masukkan Kode Tracking" value="" />
                        <button id="cari" type="submit" class="btn btn-primary btn-sm">
                            <span class="indicator-label">
                                Submit
                            </span>
                            <span class="indicator-progress">
                                <span class="spinner-border spinner-border-sm align-middle ms-2"></span>
                            </span>
                        </button>
                    </div>
                </div>
            </div>
            <div class="mt-10 d-none" id="history_div">
                <div class="mb-5 d-flex justify-content-end">
                    <button id="batal_btn" class="btn btn-danger btn-sm d-none" data-bs-toggle="modal" data-bs-target="#batal_modal">Batalkan Permintaan</button>
                </div>
                <div class="row">
                    <div class="col-md-6">
                        <table class="table table-striped">
                            <tbody>
                                <tr>
                                    <td class="w-25">Nomor Tiket</td>
                                    <td>: <span id="ticket_no_detail" class="fw-bold">PIT0000001</span></td>
                                </tr>
                                <tr>
                                    <td class="w-25">Permintaan</td>
                                    <td>: <span id="permintaan_detail" class="fw-bold">System Architect</span></td>
                                </tr>
                                <tr>
                                    <td class="w-25">Nama Pengusul</td>
                                    <td>: <span id="pic_detail" class="fw-bold">System Architect</span></td>
                                </tr>
                                <tr>
                                    <td class="w-25">Unit Kerja</td>
                                    <td>: <span id="unit_kerja_detail" class="fw-bold"> System Architect</span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="col-md-6">
                        <table class="table table-striped">
                            <tbody>
                                <tr>
                                    <td class="w-25">Email</td>
                                    <td>: <span id="email_detail" class="fw-bold"> System Architect</span></td>
                                </tr>
                                <tr>
                                    <td class="w-25">Keterangan</td>
                                    <td class="d-flex gap-1">: <div id="keterangan_detail" class="fw-bold text-break" style="max-width: 100%;"> System Architect</div></td>
                                </tr>
                                <tr>
                                    <td class="w-25">File Pendukung</td>
                                    <td>: <span id="file_detail" class="fw-bold"> System Architect</span></td>
                                </tr>
                                <div id="keterangan_cek_email">
                                    <tr>
                                        <td colspan="2"><span id="keterangan_cek_email_detail" class="fw-bold"> Untuk detail bisa cek email pengusul</span></td>
                                    </tr>
                                </div>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="d-flex justify-content-center">
                    <div class="mt-10 timeline-label" id="timeline_history">
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" tabindex="-1" id="batal_modal" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Batalkan Permintaan</h3>
                <!--begin::Close-->
                <div class="btn btn-icon btn-sm btn-active-light-primary ms-2" data-bs-dismiss="modal" aria-label="Close">
                    <i class="fa-solid fa-xmark fs-1"><span class="path1"></span><span class="path2"></span></i>
                </div>
                <!--end::Close-->
            </div>
            <div class="modal-body">
                <label class="fw-semibold fs-4 mb-2 required">Alasan Batal</label>
                <textarea class="form-control" name="keterangan_batal" id="keterangan_batal" rows="3" maxlength="300"></textarea>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-primary btn-sm" id="simpan_batal">
                    <span class="indicator-label">
                        Simpan
                    </span>
                    <span class="indicator-progress">
                        Please wait... <span class="spinner-border spinner-border-sm align-middle ms-2"></span>
                    </span>
                </button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" tabindex="-1" id="captcha_modal" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Modal title</h3>
                <div class="btn btn-icon btn-sm btn-active-light-primary ms-2" data-bs-dismiss="modal" aria-label="Close">
                    <i class="fa-solid fa-xmark fs-1"><span class="path1"></span><span class="path2"></span></i>
                </div>
            </div>

            <div class="modal-body">
                <img src="/captcha/default" id="captcha-img">
                <button type="button" onclick="reloadCaptcha()">↻</button>
                <input type="text" name="captcha" id="captcha" class="form-control mt-2"
                        placeholder="Masukkan captcha">
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-primary btn-sm" id="cek_captcha">
                    <span class="indicator-label">
                        Submit
                    </span>
                    <span class="indicator-progress">
                        <span class="spinner-border spinner-border-sm align-middle ms-2"></span>
                    </span>
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@section('custom_js')
<script>
    var targetHistory = document.querySelector("#history_div");
    var blockUI = new KTBlockUI(targetHistory);
    const submitButton = document.getElementById('cek_captcha');
    let DETAIL_TRACKING = null;
    const batalSubmitButton = document.getElementById('simpan_batal');

    $(document).ready(function(){
        $('#cari').click(function() {
            $('#captcha_modal').modal('show');
        });

        $('#cek_captcha').click(function() {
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
                    blockUI.block();
                    const val = $('#ticket_no').val();
                    getStatus(val);
                }
            });
        });

        $('#keterangan_batal').maxlength({
            warningClass: "badge badge-success",
            limitReachedClass: "badge badge-danger"
        });

        $('#simpan_batal').click(function() {
            const keterangan = $('#keterangan_batal').val();

            if(keterangan.trim() == ''){
                toastr.error('Alasan batal masih kosong');
                return;
            } else {
                batalkanStatus();
            }
        })
    });

    function getStatus(ticketNo = null) {
        ticketNo = $('#ticket_no').val();
        $('#history_div').addClass('d-none');
        
        if(ticketNo.trim() == ''){
            submitButton.removeAttribute('data-kt-indicator');
            submitButton.disabled = false;
            toastr.error('Nomor Tiket Masih Kosong');
            blockUI.release();
            $('#captcha_modal').modal('hide');
            reloadCaptcha();
            return;
        }
        submitButton.setAttribute('data-kt-indicator', 'on');
        submitButton.disabled = true;

        $.ajax({
            url: '/get_status',
            type: "POST",
            data: {
                ticket_no: ticketNo,
            },
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            success: function (response) {
                if(response.status) {
                    $('#history_div').removeClass('d-none');
                    $('#timeline_history').html('');
                    const data = response.data;
                    const detail = data.detail;
                    DETAIL_TRACKING = detail;
                    const history = data.history;
                    const listFileDukung = JSON.parse(detail.file_dukung);
                    
                    const fileDukung = listFileDukung.map((v, i) => {
                        return `<a href="/file_upload/${v}" target="_blank">Lihat File-${i + 1}</a>`
                    });

                    if(detail.status_id == 1 || detail.status_id == 2){
                        $('#batal_btn').removeClass('d-none');
                    } else {
                        $('#batal_btn').addClass('d-none');
                    }
                    
                    $('#ticket_no_detail').html(detail.ticket_no);
                    $('#pic_detail').html(detail.pic);
                    $('#email_detail').html(detail.email);
                    $('#unit_kerja_detail').html(detail.unit_kerja);
                    $('#permintaan_detail').html(detail.permintaan);
                    $('#keterangan_detail').html(detail.keterangan ?? '-');
                    $('#file_detail').html(fileDukung.length > 0 ? fileDukung.join(', ') : '-');

                    history.forEach(element => {
                        let userInput = element.user?.name ?? detail.pic;
                        let sendEmail = element.is_send_email == 1 ? 'Sudah' : 'Belum';
                        let classStatus = '';
                        $('#keterangan_cek_email').addClass('d-none');
                        if(element.status_id == 2) {
                            classStatus = 'text-primary';
                        } else if(element.status_id == 3) {
                            classStatus = 'text-success';
                            $('#keterangan_cek_email').removeClass('d-none');
                        } else if([4, 5].includes(element.status_id)) {
                            classStatus = 'text-danger';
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
                                                    <td colspan="2"><span class="fw-bold">${element.created_at}</span></td>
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
            },
        }).always(function() {
            submitButton.removeAttribute('data-kt-indicator');
            submitButton.disabled = false;
            blockUI.release();
            $('#captcha_modal').modal('hide');
            reloadCaptcha();
        });
    }

    function truncate(text, limit = 50) {
        if (!text) return '-'
        return text.length > limit
            ? text.slice(0, limit) + '...'
            : text
    }

    function batalkanStatus() {
        batalSubmitButton.setAttribute('data-kt-indicator', 'on');
        $.ajax({
            url: '/update_permintaan',
            type: "POST",
            data: {
                permintaan_id: DETAIL_TRACKING.id,
                keterangan_form: $('#keterangan_batal').val(),
                status_form: 5
            },
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            success: function (res) {
                toastr.success('Permintaan berhasil dibatalkan');
                sendEmail(res.data.history_id);
                getStatus(DETAIL_TRACKING.ticket_no);
                $('#batal_modal').modal('hide');
                $('#keterangan_batal').val('');
            },
            error: function (xhr) {
                toastr.error(xhr.responseJSON?.msg ?? 'oops something wrong!!');
                console.log('Error:', xhr.responseJSON);
            },
        }).always(function() {
            batalSubmitButton.removeAttribute('data-kt-indicator');
        });
    }

    function sendEmail(id) {
        $.ajax({
            url: '/send_email',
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

    function reloadCaptcha() {
        $.get('/reload-captcha', function (res) {
            $('#captcha-img').attr('src', res.captcha);
            $('#captcha').val('');
        });
    }
</script>
@endsection