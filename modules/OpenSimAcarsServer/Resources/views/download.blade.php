@extends('app')

@section('title', 'Download OpenSim ACARS')

@section('content')
<div class="container py-4" style="max-width:860px;">
    <div style="background:#230c93;color:#fff;border-radius:16px;padding:28px;margin-bottom:20px;box-shadow:0 10px 28px rgba(22,18,41,0.16);">
        <div style="font-size:13px;opacity:0.8;">JetsGo Portugal · Windows Flight Tracker</div>
        <h2 style="margin:6px 0 8px;font-weight:700;">OpenSim ACARS Desktop Client</h2>
        <p style="margin:0 0 18px;opacity:0.9;max-width:60ch;">
            Minimalistic, site-first ACARS for MSFS 2020/2024 and X-Plane 11/12 with live CARTO moving map, AIRAC stand &amp; runway detection, high-detail departure/landing debriefs, and Hoppie CPDLC/Telex.
        </p>
        <div style="display:flex;flex-wrap:wrap;gap:10px;">
            @if($releaseUrl)
                <a href="{{ $releaseUrl }}" target="_blank" rel="noreferrer" class="btn" style="background:#ffbf46;color:#230c93;font-weight:700;border-radius:10px;padding:10px 18px;">
                    Download Latest Windows Installer (.exe)
                </a>
            @else
                <span class="badge" style="background:rgba(255,191,70,0.2);color:#ffbf46;padding:10px 14px;border-radius:10px;">
                    Set <code>JGO_ACARS_GITHUB_REPO</code> in <code>.env</code> to enable direct GitHub Release downloads
                </span>
            @endif
            <a href="{{ route('jetsgoacars.profile.scenery') }}" class="btn btn-outline-light" style="border-radius:10px;padding:10px 16px;">
                My Installed Scenery
            </a>
            <a href="{{ route('jetsgoacars.navigraph.index') }}" class="btn btn-outline-light" style="border-radius:10px;padding:10px 16px;">
                Link Navigraph
            </a>
        </div>
    </div>

    <div class="card border-0 shadow-sm" style="border-radius:16px;">
        <div class="card-body p-4">
            <h5 style="font-weight:700;">Quick Setup (3 Steps)</h5>
            <ol class="mb-3" style="line-height:1.8;">
                <li>Install and launch <strong>OpenSim ACARS</strong> on Windows.</li>
                <li>Set the API Endpoint to <code>{{ $apiBaseUrl }}</code> and paste your <strong>Pilot API Key</strong> from your JGO profile.</li>
                <li>Book any scheduled route, tour leg, or charter on the JGO site—OpenSim ACARS loads it automatically and tracks your flight end-to-end.</li>
            </ol>
            <div class="text-muted" style="font-size:13px;">
                Optional: Install the free <strong>MobiFlight WASM</strong> module in your MSFS Community folder for live GSX boarding/refueling/pushback &amp; Fenix/FBW switch tracking.
            </div>
        </div>
    </div>
</div>
@endsection
