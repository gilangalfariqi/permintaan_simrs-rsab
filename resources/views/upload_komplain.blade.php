@extends('template.layout')

@section('custom_css')
@endsection


@section('content')
<div class="card">
    <div class="card-body">
        <form action="{{ route('komplain.import') }}" method="POST" enctype="multipart/form-data">
            @csrf

            <input class="form-control" type="file" name="file" accept=".xlsx,.xls">

            <button class="btn btn-primary" type="submit">
                Import
            </button>
        </form>
    </div>
</div>
@endsection

@section('custom_js')
@endsection
