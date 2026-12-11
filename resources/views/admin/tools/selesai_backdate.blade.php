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
                <th>Status</th>
                <th style="min-width: 10rem;">Tanggal dan Waktu Dibuat</th>
                <th>#</th>
            </tr>
        </thead>
    </table>
</div>
@endsection

@section('custom_js')
<script>
    let TABLE_OPEN = null;
 
    $(document).ready(function(){
        TABLE_OPEN = $('#table_komplain_proccess').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: "/admin/get_list_komplain_proses_history",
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

        $('#btn_cari').click(function(){
            TABLE_OPEN.ajax.reload();
        });
    });


    function finish(komplain_id, assign_id) {
        Swal.fire({
        title: 'Apakah Anda yakin meyelesaikan teknisi ini?',
        text: 'Data yang sudah selsai tidak dapat dikembalikan!',
        icon: 'warning',
        showCancelButton: true,
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Ya',
        cancelButtonText: 'Batal'
        }).then((result) => {

            if (result.isConfirmed) {

                $.ajax({
                    url: "{{ url('/admin/finish_backdate/update') }}",
                    type: "POST",
                    data: {
                        komplain_id: komplain_id,
                        assign_id: assign_id,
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
                            TABLE_OPEN.ajax.reload();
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
</script>
@endsection