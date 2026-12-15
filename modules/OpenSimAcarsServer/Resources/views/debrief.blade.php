@extends('app')

@section('title', 'Flight Debrief · '.$pirep->flight_number)

@section('content')
<div class="container py-4" style="max-width:1080px;">
    <div style="background:#230c93;color:#fff;border-radius:16px;padding:24px;margin-bottom:20px;box-shadow:0 10px 28px rgba(22,18,41,0.16);">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
            <div>
                <div style="font-size:13px;opacity:0.8;">OpenSim ACARS Flight Debrief · {{ $pirep->aircraft->icao ?? 'Aircraft' }} {{ $pirep->aircraft->registration ?? '' }}</div>
                <h2 style="margin:4px 0 0;font-weight:700;">{{ $pirep->flight_number }} · {{ $pirep->dpt_airport_id }} → {{ $pirep->arr_airport_id }}</h2>
            </div>
            <div style="background:#ffbf46;color:#230c93;padding:8px 16px;border-radius:999px;font-weight:700;font-variant-numeric:tabular-nums;">
                Score {{ $telemetry->score ?? $pirep->score ?? 0 }} pts
            </div>
        </div>
        @if($telemetry && !empty($telemetry->oooi))
            <div style="display:flex;gap:24px;margin-top:16px;font-size:13px;font-variant-numeric:tabular-nums;opacity:0.9;">
                <span><strong>OUT:</strong> {{ $telemetry->oooi['out_utc'] ?? '--' }}</span>
                <span><strong>OFF:</strong> {{ $telemetry->oooi['off_utc'] ?? '--' }}</span>
                <span><strong>ON:</strong> {{ $telemetry->oooi['on_utc'] ?? '--' }}</span>
                <span><strong>IN:</strong> {{ $telemetry->oooi['in_utc'] ?? '--' }}</span>
            </div>
        @endif
    </div>

    <div class="row" style="margin-bottom:20px;">
        <div class="col-md-6 mb-3">
            <div class="card border-0 shadow-sm" style="border-radius:14px;">
                <div class="card-body">
                    <h5 class="card-title">Departure Metrics</h5>
                    @php $dep = $telemetry->departure_metrics ?? []; @endphp
                    <div class="row" style="font-variant-numeric:tabular-nums;">
                        <div class="col-6"><strong>Liftoff IAS:</strong> {{ $dep['liftoff_ias_kt'] ?? '—' }} kt</div>
                        <div class="col-6"><strong>Liftoff Pitch:</strong> {{ $dep['liftoff_pitch_deg'] ?? '—' }}°</div>
                        <div class="col-6 mt-2"><strong>Rotation IAS:</strong> {{ $dep['rotation_ias_kt'] ?? '—' }} kt{{ isset($dep['planned_vr_kt']) ? ' (VR '.$dep['planned_vr_kt'].')' : '' }}</div>
                        <div class="col-6 mt-2"><strong>Takeoff Wind:</strong> {{ isset($dep['takeoff_wind_kt']) ? sprintf('%03d° / %s kt', $dep['takeoff_wind_dir_deg'] ?? 0, $dep['takeoff_wind_kt']) : '—' }}</div>
                        <div class="col-6 mt-2"><strong>Pushback QNH:</strong> {{ isset($dep['pushback_qnh_hpa']) ? $dep['pushback_qnh_hpa'].' hPa' : '—' }}{{ isset($dep['metar_qnh_hpa']) ? ' (METAR Q'.$dep['metar_qnh_hpa'].')' : '' }}</div>
                        <div class="col-6 mt-2"><strong>Pushback Fuel:</strong> {{ isset($dep['pushback_fuel_kg']) ? $dep['pushback_fuel_kg'].' kg' : '—' }}</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-6 mb-3">
            <div class="card border-0 shadow-sm" style="border-radius:14px;">
                <div class="card-body">
                    <h5 class="card-title">Approach &amp; Landing Metrics</h5>
                    @php $land = $telemetry->landing_metrics ?? []; @endphp
                    <div class="row" style="font-variant-numeric:tabular-nums;">
                        <div class="col-6"><strong>Touchdown VS:</strong> {{ $land['touchdown_vs_fpm'] ?? $pirep->landing_rate ?? '—' }} fpm</div>
                        <div class="col-6"><strong>G-Force:</strong> {{ $land['touchdown_g_force'] ?? '—' }} G</div>
                        <div class="col-6 mt-2"><strong>Runway:</strong> {{ $land['runway'] ?? '—' }}</div>
                        <div class="col-6 mt-2"><strong>Threshold Dist:</strong> {{ isset($land['distance_from_threshold_m']) ? $land['distance_from_threshold_m'].' m' : '—' }}</div>
                        <div class="col-6 mt-2"><strong>Centerline Offset:</strong> {{ isset($land['centerline_offset_m']) ? $land['centerline_offset_m'].' m' : '—' }}</div>
                        <div class="col-6 mt-2"><strong>Touchdown IAS:</strong> {{ $land['touchdown_ias_kt'] ?? '—' }} kt</div>
                        <div class="col-6 mt-2"><strong>Landings / Touches:</strong> {{ $land['landing_count'] ?? 1 }} / {{ $land['touch_count'] ?? 1 }}</div>
                        <div class="col-6 mt-2"><strong>Bounces / Go-Arounds:</strong> {{ $land['bounce_count'] ?? 0 }} / {{ $land['go_around_count'] ?? 0 }}</div>
                        <div class="col-6 mt-2"><strong>1000 / 500 ft:</strong>
                            {{ isset($land['stabilized_1000ft']) ? ($land['stabilized_1000ft'] ? 'OK' : 'Unstable') : '—' }} /
                            {{ isset($land['stabilized_500ft']) ? ($land['stabilized_500ft'] ? 'OK' : 'Unstable') : '—' }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if($traces)
        <div class="row" style="margin-bottom:20px;">
            <div class="col-md-6 mb-3">
                <div class="card border-0 shadow-sm" style="border-radius:14px;">
                    <div class="card-body">
                        <h5 class="card-title">Departure Profile (AGL ft / IAS kt)</h5>
                        <canvas id="jgo-dep-chart" height="180" style="width:100%;"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-6 mb-3">
                <div class="card border-0 shadow-sm" style="border-radius:14px;">
                    <div class="card-body">
                        <h5 class="card-title">Approach &amp; Landing Profile (AGL ft / IAS kt)</h5>
                        <canvas id="jgo-app-chart" height="180" style="width:100%;"></canvas>
                    </div>
                </div>
            </div>
        </div>
    @else
        <div class="alert alert-info">No high-detail phase trace file recorded for this flight.</div>
    @endif

    <div class="card border-0 shadow-sm" style="border-radius:14px;">
        <div class="card-body">
            <h5 class="card-title">Rule Events</h5>
            @php $events = $telemetry->rule_events ?? []; @endphp
            @if(count($events) === 0)
                <p class="text-muted mb-0">No rule flags triggered during this flight.</p>
            @else
                <table class="table table-sm mb-0">
                    <thead>
                        <tr><th>Rule</th><th>Phase</th><th>Severity</th><th>Points</th><th>UTC</th></tr>
                    </thead>
                    <tbody>
                        @foreach($events as $ev)
                            <tr>
                                <td>{{ $ev['rule_name'] ?? $ev['rule_id'] ?? '' }}</td>
                                <td>{{ $ev['phase'] ?? '' }}</td>
                                <td>{{ strtoupper($ev['severity'] ?? 'info') }}</td>
                                <td>{{ $ev['points'] ?? 0 }}</td>
                                <td>{{ $ev['triggered_at'] ?? '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>

    @php
        $acarsLogs = \App\Models\Acars::query()
            ->where('pirep_id', $pirep->id)
            ->where('type', \App\Models\Enums\AcarsType::LOG)
            ->orderBy('created_at')
            ->get();
    @endphp
    <div class="card border-0 shadow-sm mt-3" style="border-radius:14px;">
        <div class="card-body">
            <h5 class="card-title">ACARS Flight Log ({{ $acarsLogs->count() }})</h5>
            @if($acarsLogs->isEmpty())
                <p class="text-muted mb-0">No ACARS log entries recorded for this flight.</p>
            @else
                <table class="table table-sm mb-0" style="font-variant-numeric:tabular-nums;">
                    <thead>
                        <tr><th style="width:160px;">UTC</th><th>Event</th></tr>
                    </thead>
                    <tbody>
                        @foreach($acarsLogs as $entry)
                            <tr>
                                <td class="text-muted">{{ optional($entry->created_at)->format('H:i:s') }}Z</td>
                                <td>{{ $entry->log }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
</div>

@if($traces)
<script>
(function() {
    const traces = @json($traces);
    function drawProfile(canvasId, segment) {
        const canvas = document.getElementById(canvasId);
        if (!canvas || !segment || !segment.samples || segment.samples.length < 2) return;
        const ctx = canvas.getContext('2d');
        const w = canvas.width = canvas.clientWidth || 460;
        const h = canvas.height = 180;
        const samples = segment.samples;
        const maxAlt = Math.max(500, ...samples.map(s => s[3] || 0));
        const maxIas = Math.max(180, ...samples.map(s => s[4] || 0));

        ctx.clearRect(0, 0, w, h);
        ctx.strokeStyle = 'rgba(128,128,128,0.18)';
        for (let i = 1; i <= 3; i++) {
            const y = (h / 4) * i;
            ctx.beginPath(); ctx.moveTo(0, y); ctx.lineTo(w, y); ctx.stroke();
        }

        function plot(idx, maxVal, color) {
            ctx.strokeStyle = color;
            ctx.lineWidth = 2;
            ctx.beginPath();
            samples.forEach((s, i) => {
                const x = (i / (samples.length - 1)) * (w - 16) + 8;
                const y = h - 12 - (Math.max(0, s[idx] || 0) / maxVal) * (h - 24);
                if (i === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y);
            });
            ctx.stroke();
        }
        plot(3, maxAlt, '#230c93');
        plot(4, maxIas, '#ffbf46');
    }
    drawProfile('jgo-dep-chart', traces.departure);
    drawProfile('jgo-app-chart', traces.approach_landing);
})();
</script>
@endif
@endsection
