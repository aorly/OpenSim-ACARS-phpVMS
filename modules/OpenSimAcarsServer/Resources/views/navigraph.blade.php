@extends('app')

@section('title', 'OpenSim ACARS · Navigraph Integration')

@section('content')
<div class="container py-4" style="max-width:640px;">
    <div class="card border-0 shadow-sm" style="border-radius:16px;">
        <div class="card-body p-4">
            <h4 class="mb-2">Navigraph Integration (OpenSim ACARS)</h4>
            <p class="text-muted">
                Optionally link your Navigraph account via JetsGo Portugal so OpenSim ACARS can use your Navigraph AIRAC procedures and charts alongside the built-in open dataset.
            </p>

            @if(session('status'))
                <div class="alert alert-success">{{ session('status') }}</div>
            @endif
            @if($errors->any())
                <div class="alert alert-danger">{{ $errors->first() }}</div>
            @endif

            @if(!$configured)
                <div class="alert alert-warning mb-0">
                    Navigraph OAuth is not configured on this site yet. An admin needs to set <code>NAVIGRAPH_CLIENT_ID</code> and <code>NAVIGRAPH_CLIENT_SECRET</code> in <code>.env</code>.
                </div>
            @elseif($linked)
                <div class="alert alert-success">Your Navigraph account is currently <strong>linked</strong>.</div>
                <form method="POST" action="{{ route('jetsgoacars.navigraph.disconnect') }}">
                    @csrf
                    <button type="submit" class="btn btn-outline-danger">Disconnect Navigraph</button>
                </form>
            @else
                <a href="{{ route('jetsgoacars.navigraph.connect') }}" class="btn btn-primary" style="background:#230c93;border-color:#230c93;">
                    Connect Navigraph Account
                </a>
            @endif
        </div>
    </div>
</div>
@endsection
