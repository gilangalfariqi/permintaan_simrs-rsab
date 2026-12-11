<script>
    let TABLE_KOMPLAIN = null;
    let TABLE_KOMPLAIN_DITUGASKAN = null;
    let TABLE_PROCCESS_KOMPLAIN = null;
    let TABLE_HISTORI_KOMPLAIN = null;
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

    function get_total_penugasan() {
        $.ajax({
            url: '/admin/get_total_tugas',
            type: 'get',
            processData: false,
            contentType: false,
            success: function(response) {
                $('#total_tugas').html(response.total)
            },
            error: function(xhr) {

            }
        });
    }

    function proses_new(komplain_id, assign_id) {
        Swal.fire({
        title: 'Apakah Anda yakin memproses ini?',
        text: 'Perhitungan KPI < 15 menit akan berjalan!',
        icon: 'warning',
        showCancelButton: true,
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Ya',
        cancelButtonText: 'Batal'
        }).then((result) => {

            if (result.isConfirmed) {

                $.ajax({
                    url: "{{ url('/admin/update_permintaan_komplain') }}",
                    type: "POST",
                    data: {
                        komplain_id: komplain_id,
                        permintaan_id: komplain_id,
                        assign_id: assign_id,
                        status_id: 2,
                        keterangan_proses: 'ON PROSES',
                        _token: "{{ csrf_token() }}"
                    },
                    beforeSend: function () {
                        Swal.fire({
                            title: 'Memproses...',
                            text: 'Mohon tunggu',
                            allowOutsideClick: false,
                            allowEscapeKey: false,
                            didOpen: () => {
                                Swal.showLoading();
                            }
                        });
                    },
                    success: function (res) {
                        Swal.fire({
                            title: 'Berhasil!',
                            text: res.message ?? 'Data berhasil diselesaikan.',
                            icon: 'success',
                            timer: 1500,
                            showConfirmButton: false
                        }).then(() => {
                            get_total();
                            get_total_penugasan();
                            TABLE_KOMPLAIN.ajax.reload();
                            TABLE_KOMPLAIN_DITUGASKAN.ajax.reload();
                            TABLE_PROCCESS_KOMPLAIN.ajax.reload();
                            TABLE_HISTORI_KOMPLAIN.ajax.reload();
                        });
                    },
                    error: function (xhr) {
                        Swal.fire({
                            title: 'Gagal!',
                            text: xhr.responseJSON?.message ?? 'Terjadi kesalahan saat memproses data.',
                            icon: 'error'
                        });
                    }
                });

            }
        });      
    }

    $(document).ready(function() {
        // blockUI.block();
        // blockUIHistory.block();

        get_total()
        get_total_penugasan();
        setInterval(function() {
            get_total();
            get_total_penugasan();
            TABLE_KOMPLAIN.ajax.reload();
            TABLE_KOMPLAIN_DITUGASKAN.ajax.reload();
            TABLE_PROCCESS_KOMPLAIN.ajax.reload();
            TABLE_HISTORI_KOMPLAIN.ajax.reload();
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

        TABLE_KOMPLAIN = $('#table_komplain_open').DataTable({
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
                    d.status = 1;
                    d.unit_kerja = $('#unit_kerja_filter').val();
                },
                error: function (xhr, error, thrown) {
                    if (xhr.status === 401 || xhr.status === 419) {
                        window.location.reload();
                    }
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

        TABLE_KOMPLAIN_DITUGASKAN = $('#table_komplain_ditugaskan').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: "/admin/get_list_komplain_ditugaskan",
                type: "POST",
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                data: function(d) {
                    d.tanggal_awal = $('#tanggal_awal').val();
                    d.tanggal_akhir = $('#tanggal_akhir').val();
                    d.status = [2, 8];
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
                // {
                //     data: 'unit_kerja',
                //     name: 'unit_kerja'
                // },
                // {
                //     data: 'permintaan',
                //     name: 'permintaan'
                // },
                // {
                //     data: 'kerusakan',
                //     name: 'kerusakan'
                // },
                // {
                //     data: 'extension',
                //     name: 'extension'
                // },
                {
                    data: 'keterangan_komplain',
                    name: 'keterangan_komplain',
                    render: function(data, type, row) {
                        let string = '';
                        string += `<div>Ruangan: ${row.unit_kerja}</div>`;
                        string += `<div>Permintaan: ${row.permintaan}</div>`;
                        string += `<div>Kerusakan: ${row.kerusakan}</div>`;
                        string += `<div>Extension: ${row.extension}</div>`;
                        return string;
                    }
                },
                {
                    data: 'teknisi_lain',
                    name: 'teknisi_lain'
                },
                {
                    data: 'status.status',
                    name: 'status',
                    render: function(data, type, row) {
                        let classColorBullet = '';
                        let classColorText = '';

                        if (row.status_id == 2) {
                            classColorBullet = 'bg-warning';
                            classColorText = 'text-warning';
                        } else if (row.status_id == 3) {
                            classColorBullet = 'bg-warning';
                            classColorText = 'text-warning';
                        } else if (row.status_id == 4 && row.is_end == 1) {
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
                        } else if(row.status_id == 8) {
                            classColorBullet = 'bg-warning';
                            classColorText = 'text-warning';
                        }

                        data = 'Ditugaskan';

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

        TABLE_PROCCESS_KOMPLAIN = $('#table_komplain_proccess').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: "/admin/get_list_komplain_proses",
                type: "POST",
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                data: function(d) {
                    d.tanggal_awal = $('#tanggal_awal').val();
                    d.tanggal_akhir = $('#tanggal_akhir').val();
                    d.status = [2];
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
                        } else if (row.status_id == 4 && row.is_end == 1) {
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
                        } else if(row.is_end == 0) {
                            classColorBullet = 'bg-danger';
                            classColorText = 'text-danger';
                            data = 'Belum ditutup';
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

        TABLE_HISTORI_KOMPLAIN = $('#table_komplain_finished').DataTable({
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
                    d.status = [3, 4, 5, 6, 7];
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

        $('#btn_cari_komplain').click(function() {
            TABLE_KOMPLAIN.ajax.reload();
            TABLE_KOMPLAIN_DITUGASKAN.ajax.reload();
            TABLE_PROCCESS_KOMPLAIN.ajax.reload();
            TABLE_HISTORI_KOMPLAIN.ajax.reload();
        });
    });
    $(document).on('click', '.btn-proses', function() {

        let id = $(this).data('id');
        $('#permintaan_id').val(id);

    });

    const submitButtonProses = document.getElementById('form_update_submit_komplain');
    submitButtonProses.addEventListener('click', function(e) {
        e.preventDefault(); // loading button 
        submitButtonProses.disabled = true;
        submitButtonProses.innerHTML = 'Menyimpan...';
        let formData = new FormData(document.getElementById('form_update_komplain'));
        formData.set('status_id', 8); // set status komplain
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

                    TABLE_KOMPLAIN.ajax.reload();
                    TABLE_KOMPLAIN_DITUGASKAN.ajax.reload();
                    TABLE_PROCCESS_KOMPLAIN.ajax.reload();
                    TABLE_HISTORI_KOMPLAIN.ajax.reload();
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

                    TABLE_KOMPLAIN.ajax.reload();
                    TABLE_KOMPLAIN_DITUGASKAN.ajax.reload();
                    TABLE_PROCCESS_KOMPLAIN.ajax.reload();
                    TABLE_HISTORI_KOMPLAIN.ajax.reload();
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

                    TABLE_KOMPLAIN.ajax.reload();
                    TABLE_KOMPLAIN_DITUGASKAN.ajax.reload();
                    TABLE_PROCCESS_KOMPLAIN.ajax.reload();
                    TABLE_HISTORI_KOMPLAIN.ajax.reload();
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

                    TABLE_KOMPLAIN.ajax.reload();
                    TABLE_KOMPLAIN_DITUGASKAN.ajax.reload();
                    TABLE_PROCCESS_KOMPLAIN.ajax.reload();
                    TABLE_HISTORI_KOMPLAIN.ajax.reload();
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