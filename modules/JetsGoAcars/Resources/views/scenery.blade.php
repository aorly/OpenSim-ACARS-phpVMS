@extends('app')

@section('title', 'Installed Scenery · JGO ACARS')

@section('content')
<div class="container py-4" style="max-width:980px;">
    @include('jetsgoacars::partials.scenery-tab')
</div>
@endsection
