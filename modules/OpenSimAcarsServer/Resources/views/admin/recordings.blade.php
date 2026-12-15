<div class="card"><div class="content">
    <h2>Recording diagnostics</h2>
    <p>Inspect a report to verify its stored recording and available measurements. Times are UTC.</p>
    @if($recordingError)<div class="alert alert-warning">{{ $recordingError }}</div>@endif
    @if($recording)
        <section class="acars-recording-detail" aria-label="Selected recording">
            <h3>{{ request('recording') }}</h3>
            <p><strong>{{ $recording['status'] }}</strong></p>
            @if($recording['segments'])
                <dl class="acars-scenery-stats">
                @foreach($recording['segments'] as $segment => $count)
                    <div><dt>{{ str_replace('_', ' ', ucfirst($segment)) }}</dt><dd>{{ number_format($count) }} samples</dd></div>
                @endforeach
                </dl>
                <p>Client {{ $recording['quality']['client_version'] ?? 'not reported' }} · Aircraft profile {{ $recording['quality']['profile_id'] ?? 'not reported' }} · L-Var status {{ $recording['quality']['lvar_status'] ?? 'not reported' }}</p>
                <details><summary>Measurements and availability</summary>
                    <p>Recorded columns — {{ implode(', ', $recording['columns']) }}</p>
                    @forelse(($recording['quality']['metric_availability'] ?? []) as $metric => $available)
                        <div>{{ $metric }} — {{ $available ? 'Available' : 'Unavailable' }} · {{ $recording['quality']['metric_sources'][$metric] ?? 'source not recorded' }}</div>
                    @empty
                        <p>This recording has no per-measurement availability metadata.</p>
                    @endforelse
                </details>
                @foreach(['whole_flight_limit_reached','departure_limit_reached','approach_limit_reached','lvar_event_limit_reached'] as $flag)
                    @if(!empty($recording['quality'][$flag]))<p class="text-warning">{{ str_replace('_',' ',ucfirst($flag)) }}.</p>@endif
                @endforeach
            @endif
        </section>
    @endif
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Report</th><th>Route</th><th>Recording receipt</th><th>Last updated</th><th>Action</th></tr></thead>
        <tbody>
        @forelse(($recordings ?? []) as $item)
            <tr>
                <td>{{ $item->pirep_id }}</td><td>{{ $item->dpt_airport_id }} → {{ $item->arr_airport_id }}</td>
                <td>{{ $item->trace_path ? 'File reference received' : (in_array((int) $item->state, [0,7], true) ? 'Awaiting flight submission' : 'Detailed recording not received') }}</td>
                <td>{{ $item->updated_at }}</td>
                <td><a href="{{ route('jetsgoacars.admin.index', ['recording' => $item->pirep_id]) }}#recordings">Inspect</a></td>
            </tr>
        @empty
            <tr><td colspan="5">No ACARS telemetry records found.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    @if($recordings){{ $recordings->links() }}@endif
    <h3>Recent submission attempts</h3>
    <p>Latest attempt for up to 30 reports observed since diagnostics were installed. A later accepted retry resolves the previous failure.</p>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Report</th><th>Pilot ID</th><th>Result</th><th>Last attempt</th><th>Next action</th></tr></thead>
        <tbody>
        @forelse($health['submissions'] as $attempt)
            <tr><td>{{ $attempt['pirep_id'] }}</td><td>{{ $attempt['user_id'] }}</td>
                <td>{{ $attempt['cause'] }} ({{ $attempt['http_status'] }})</td><td>{{ $attempt['last_attempt'] }}</td>
                <td>{{ $attempt['resolved'] ? 'Inspect the stored recording if needed' : 'Ask the pilot to keep the local recording; inspect the report and client log before retrying' }}</td></tr>
        @empty
            <tr><td colspan="5">No submission attempts recorded yet.</td></tr>
        @endforelse
        </tbody>
    </table></div>
</div></div>
