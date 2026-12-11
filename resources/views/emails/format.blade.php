@component('mail::message')
Kepada Yth.<br>
Bapak/Ibu<br> 
{{ $data->permintaan->pic }}<br>
{{ $data->permintaan->unit_kerja }},<br>

@if($data->status_id != 1)
Sehubungan dengan email ini Bapak/Ibu, kami infokan bahwa permintaan IT dengan tiket **{{ $data->permintaan->ticket_no }}** saat ini berstatus **{{ $data->status->status }}**
@endif
@if($data->status_id == 1)
Sehubungan dengan email ini Bapak/Ibu, kami infokan bahwa tiket permintaan IT adalah **{{ $data->permintaan->ticket_no }}**. Untuk update status akan kami kirimkan atau bisa cek dihalaman **https://permintaan-it.rsabhk.co.id/cek_status**.
@endif

@if($data->status_id == 2)
Estimasi pengerjaan kami usahakan selesai di tanggal **{{ $data->permintaan->tanggal_estimasi }}**.
Saat sudah selesai pengerjaan, kami akan mengirimkan email kembali.
@endif
@if($data->status_id == 3)
@if($data->keterangan)
{{ $data->keterangan }}    
@endif

@if($data->file)
Terlampir file hasil permintaan:
Klik button dibawah ini untuk download file
@php
$list_file = json_decode($data->file);
@endphp
@foreach ($list_file as $index => $file)
@component('mail::button', ['url' => 'https://permintaan-it.rsabhk.co.id/download/'.$file])
Lihat file-{{ $index + 1 }}
@endcomponent
@endforeach
@endif
@endif
@if($data->status_id == 4)
Alasan kami **{{ $data->status->status }}** karena {{ $data->keterangan }}.
@endif
@if($data->status_id == 5)
Alasan kami **{{ $data->status->status }}** karena {{ $data->keterangan }}
@endif
<br><br>
Demikian penjelasan yang dapat kami sampaikan. Atas perhatian dan kerjasamanya kami sampaikan terima kasih.<br><br>
Hormat kami,<br><br>
Instalasi SIRS RSAB Harapan Kita
@endcomponent