@extends('template.layout')

@section('content')
<div class="container d-flex align-items-center justify-content-center h-100">
    <div class="card shadow w-100">
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <a href="/form">
                        <div class="border border-gray-500 border-active active rounded p-10 border-3 hover-elevate-up">
                            <center>
                                <img class="h-200px" src="{{ asset('metronic/assets/media/illustrations/sigma-1/2.png') }}" alt="" srcset="">
                                <h4 class="mt-5">Request Permintaan Baru</h4>
                            </center>
                        </div>
                    </a>
                </div>
                <div class="col-md-6">
                    <a href="/cek_status">
                        <div class="border border-gray-500 border-active active rounded p-10 border-3 hover-elevate-up">
                            <center>
                                <img class="h-200px" src="{{ asset('metronic/assets/media/illustrations/sigma-1/13-dark.png') }}" alt="" srcset="">
                                <h4 class="mt-5">Cek Status Permintaan</h4>
                            </center>
                        </div>
                    </a>
                </div>
                <div class="col-md-6 mt-5">
                    <a href="/form_komplain">
                        <div class="border border-gray-500 border-active active rounded p-10 border-3 hover-elevate-up">
                            <center>
                                <img class="h-200px" src="{{ asset('metronic/assets/media/illustrations/sigma-1/4.png') }}" alt="" srcset="">
                                <h4 class="mt-5">Permintaan Komplain Hardware</h4>
                            </center>
                        </div>
                    </a>
                </div>
                <div class="col-md-6 mt-5">
                    <a href="/Dashboard_user">
                        <div class="border border-gray-500 border-active active rounded p-10 border-3 hover-elevate-up">
                            <center>
                                <img class="h-200px" src="{{ asset('metronic/assets/media/illustrations/sigma-1/19.png') }}" alt="" srcset="">
                                <h4 class="mt-5">Dashboard Permintaan</h4>
                            </center>
                        </div>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('custom_js')
<script>

</script>
@endsection
