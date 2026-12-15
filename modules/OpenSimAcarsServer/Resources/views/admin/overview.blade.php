<div class="card"><div class="content">
    <h2>System overview</h2>
    <dl class="acars-scenery-stats">
        <div><dt>Module version</dt><dd>{{ $updates['installed'] }}</dd></div>
        <div><dt>Active or paused flights</dt><dd>{{ $health['active'] }}</dd></div>
        <div><dt>Management storage</dt><dd>{{ $health['storage_writable'] ? 'Writable' : 'Needs attention' }}</dd></div>
    </dl>
    <h3>Integrations</h3>
    <ul>
        <li>Discord token — {{ $discord['has_bot_token'] ? 'Configured' : 'Missing' }}. Delivery {{ $discord['enabled'] ? 'enabled' : 'disabled' }}.</li>
        <li>Navigraph credentials — {{ app(\Modules\OpenSimAcarsServer\Services\AcarsNavigraphService::class)->isConfigured() ? 'Configured' : 'Missing' }}.</li>
        <li>Scenery — {{ $sceneryStats['pilots'] }} pilots and {{ $sceneryStats['airports'] }} airports synced.</li>
    </ul>
    <p>Credential presence shows configuration. Delivery and remote-service availability still require a successful request.</p>
    <details><summary>Database tables</summary>
        <ul>@foreach($health['tables'] as $name => $present)<li><code>{{ $name }}</code> — {{ $present ? 'Present' : 'Missing' }}</li>@endforeach</ul>
    </details>
    <h3>Recent client contact</h3>
    <p>Latest 30 pilots observed by this module. Versions are reported by clients. Times are UTC.</p>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Pilot ID</th><th>Reported version</th><th>Last contact</th><th>Recency</th></tr></thead>
        <tbody>
        @forelse($health['clients'] as $client)
            <tr><td>{{ $client['user_id'] }}</td><td>{{ $client['version'] }}</td><td>{{ $client['last_seen'] }}</td><td>{{ time() - $client['seen_epoch'] <= 300 ? 'Within 5 minutes' : 'Earlier contact' }}</td></tr>
        @empty
            <tr><td colspan="4">No client contact recorded yet. This list fills as pilots reconnect or send flight updates.</td></tr>
        @endforelse
        </tbody>
    </table></div>
</div></div>
