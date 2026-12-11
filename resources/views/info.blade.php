@extends('template.layout')

@section('content')
<center>
    <div class="card shadow w-50 mt-10" style="height: 500px">
        <div class="card-body text-center">
            <img src="{{ asset('metronic/assets/media/illustrations/dozzy-1/12.png') }}" class="h-25" alt="" srcset="">
            <h1>Permintaan berhasil dibuat dengan kode <span data-bs-toggle="tooltip" data-bs-placement="top" title="Klik untuk copy" class="text-decoration-underline" id="copyText" style="cursor:pointer;">{{ session('info') ?? '' }}</span></h1>
            <div class="fs-6">Untuk update permintaan akan kami update melalui <span class="fw-bold">email</span></div>
            <a class="mt-5 btn btn-primary" href="/">Kembali</a>
        </div>
    </div>
</center>
@endsection

@section('custom_js')
<script>
    $(document).ready(function() {
        $('#copyText').on('click', function () {
            const text = $(this).text();

            // Buat textarea sementara
            const temp = $('<textarea>');
            $('body').append(temp);
            temp.val(text).select();

            // Copy dengan execCommand
            document.execCommand('copy');

            temp.remove();
            toastr.info('Tiket berhasil dicopy');
        });
    })
</script>
@endsection