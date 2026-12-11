<div class="card"><div class="content">
    <h2>Module updates</h2>
    <p>Installed version <strong>{{ $updates['installed'] }}</strong>. Stable releases are checked every six hours when the phpVMS scheduler is running.</p>
    <p>Last check — {{ $updates['check']['checked_at'] ?? 'No check recorded' }}</p>
    <p role="status">{{ $updates['check']['error'] ?? $updates['check']['message'] ?? 'Check GitHub for an available release.' }}</p>
    <form method="POST" action="{{ route('jetsgoacars.admin.updates.check') }}">@csrf<button class="btn btn-default" type="submit">Check for updates</button></form>
    @if(!empty($updates['check']['version']))
        <h3>Stable release {{ $updates['check']['version'] }}</h3>
        <pre class="acars-release-notes">{{ $updates['check']['notes'] }}</pre>
        <a href="https://github.com/aorly/OpenSim-ACARS-phpVMS/releases" target="_blank" rel="noopener noreferrer">View GitHub releases</a>
        @if(version_compare($updates['check']['version'], $updates['installed'], '>'))
            <form method="POST" action="{{ route('jetsgoacars.admin.updates.install') }}" class="acars-update-form">
                @csrf
                <input type="hidden" name="version" value="{{ $updates['check']['version'] }}">
                <p>The installer verifies the release signature and checks compatibility, local changes and active flights before backing up and replacing module files. Database changes require a manual upgrade.</p>
                <label><input type="checkbox" name="confirm" value="1" required> I have reviewed this release and want to install it.</label>
                <div><button class="btn btn-primary" type="submit" @if($health['active'] > 0 || in_array(false, $updates['requirements'], true)) disabled @endif>Install {{ $updates['check']['version'] }}</button></div>
            </form>
        @endif
    @endif
    @if($health['active'] > 0)<p class="text-warning">Installation is waiting for {{ $health['active'] }} active or paused flights to finish or be cancelled.</p>@endif
    <h3>Hosting requirements</h3>
    <ul>@foreach($updates['requirements'] as $name => $ready)<li>{{ $name }} — {{ $ready ? 'Available' : 'Needs attention' }}</li>@endforeach</ul>
    @if(in_array($updates['installation']['status'] ?? '', ['installing','recovery_required'], true))
        <div class="alert alert-danger">An interrupted installation needs recovery. ACARS requests are temporarily paused. Restore the previous files below or run <code>php artisan acars:restore-update</code> on the server.</div>
    @endif
    @if(in_array($updates['installation']['status'] ?? '', ['installed','installing','recovery_required'], true))
        <details><summary>Restore previous version</summary>
            <p>Restore the verified backup from {{ $updates['installation']['started_at'] }}. Active flights and local file changes must be resolved first.</p>
            <form method="POST" action="{{ route('jetsgoacars.admin.updates.rollback') }}">@csrf
                <label><input type="checkbox" name="confirm" value="1" required> Restore version {{ $updates['installation']['from'] }}.</label>
                <div><button class="btn btn-default" type="submit">Restore previous files</button></div>
            </form>
        </details>
    @endif
    <h3>Update history</h3>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Started (UTC)</th><th>Version</th><th>Administrator ID</th><th>Outcome</th></tr></thead>
        <tbody>
        @forelse($updates['history'] as $entry)
            <tr><td>{{ $entry['started_at'] }}</td><td>{{ $entry['from'] }} → {{ $entry['to'] }}</td><td>{{ $entry['actor'] }}</td><td>{{ $entry['status'] }}</td></tr>
        @empty
            <tr><td colspan="4">No installations performed by this updater yet.</td></tr>
        @endforelse
        </tbody>
    </table></div>
</div></div>
