@php
    if (!isset($airports) && auth()->check()) {
        $__data = \Modules\JetsGoAcars\Http\Controllers\Web\AcarsProfileController::loadSceneryData(auth()->user());
        $airports = $__data['airports'];
        $scans = $__data['scans'];
        $simulators = $__data['simulators'];
    }
@endphp

<div class="card border-0 shadow-sm" style="border-radius:16px;">
    <div class="card-body p-4">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:14px;">
            <div>
                <h5 class="mb-1" style="font-weight:700;">Installed Scenery Library (JGO ACARS)</h5>
                <div class="text-muted" style="font-size:13px;">
                    Synced automatically from your simulator scenery folders via JGO ACARS (ICAO codes only).
                </div>
            </div>
            <div style="display:flex;gap:8px;align-items:center;">
                <span class="badge" style="background:#230c93;color:#ffbf46;padding:6px 12px;border-radius:999px;font-variant-numeric:tabular-nums;">
                    {{ $airports->count() }} Airports
                </span>
                <a href="{{ route('jetsgoacars.navigraph.index') }}" class="btn btn-sm btn-outline-secondary">
                    Navigraph Link
                </a>
            </div>
        </div>

        @if($scans->count() > 0)
            <div class="mb-3" style="display:flex;flex-wrap:wrap;gap:10px;font-size:12px;">
                @foreach($scans as $scan)
                    <span class="text-muted">
                        <strong>{{ strtoupper($scan->simulator) }}:</strong>
                        {{ $scan->airport_count }} airports · last scan {{ $scan->scanned_at ?? $scan->updated_at }}
                    </span>
                @endforeach
            </div>
        @endif

        @if($airports->isEmpty())
            <div class="alert alert-light border mb-0">
                No installed airports synced yet. Open <strong>JGO ACARS → Settings → Installed Airport Scanner</strong> and click <strong>Auto-Detect → Scan &amp; Sync</strong>.
            </div>
        @else
            <div class="mb-3">
                <input
                    type="search"
                    id="jgo-scenery-filter"
                    class="form-control form-control-sm"
                    placeholder="Filter by ICAO, airport name, or simulator..."
                    oninput="(function(q){q=q.toLowerCase();document.querySelectorAll('#jgo-scenery-table tbody tr').forEach(function(tr){tr.style.display=tr.textContent.toLowerCase().includes(q)?'':'none';});})(this.value)"
                >
            </div>
            <div class="table-responsive" style="max-height:420px;overflow-y:auto;">
                <table id="jgo-scenery-table" class="table table-sm table-hover mb-0">
                    <thead>
                        <tr>
                            <th>ICAO</th>
                            <th>Airport</th>
                            <th>Country</th>
                            <th>Simulator</th>
                            <th>Tier</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($airports as $ap)
                            <tr>
                                <td style="font-weight:700;font-variant-numeric:tabular-nums;">{{ $ap->icao }}</td>
                                <td>{{ $ap->airport_name ?? '—' }}</td>
                                <td>{{ $ap->country ?? '—' }}</td>
                                <td><span class="badge bg-secondary">{{ strtoupper($ap->simulator) }}</span></td>
                                <td>{{ ucfirst($ap->tier ?? 'addon') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
