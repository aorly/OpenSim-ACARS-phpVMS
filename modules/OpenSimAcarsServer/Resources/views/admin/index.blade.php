@extends('admin.app')

@section('title', 'OpenSim ACARS')

@section('content')
<div class="card border-blue-bottom">
    <div class="content">
        <div class="header">
            <h4 class="title">ACARS management</h4>
            <p class="category">
                Manage the desktop app, flight policy and airline integrations.
            </p>
        </div>

        @if(session('status'))
            <div class="alert alert-success">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif
        @if(!$hasRulesTable)
            <div class="alert alert-warning" style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
                <span>The <code>jgo_acars_*</code> database tables are not installed yet.</span>
                <form method="POST" action="{{ route('jetsgoacars.admin.install') }}" style="margin:0;">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-primary">Install Tables &amp; Seed Defaults</button>
                </form>
            </div>
        @endif
    </div>
</div>

<div id="acars-management">
    <nav class="acars-section-nav" aria-label="ACARS settings">
        <a href="#overview" data-acars-section="overview">Overview</a>
        <a href="#recordings" data-acars-section="recordings">Recordings</a>
        <a href="#flight-rules" data-acars-section="flight-rules">Flight rules <small>{{ $rules->where('enabled', true)->count() }} active</small></a>
        <a href="#branding" data-acars-section="branding">Branding</a>
        <a href="#discord" data-acars-section="discord">Discord</a>
        <a href="#scenery" data-acars-section="scenery">Scenery</a>
        <a href="#updates" data-acars-section="updates">Updates</a>
    </nav>
    <section id="overview" data-acars-panel aria-label="System overview">
        @include('jetsgoacars::admin.overview')
    </section>
    <section id="recordings" data-acars-panel aria-label="Recording diagnostics">
        @include('jetsgoacars::admin.recordings')
    </section>
    <section id="updates" data-acars-panel aria-label="Module updates">
        @include('jetsgoacars::admin.updates')
    </section>
    <section id="flight-rules" data-acars-panel aria-label="Flight rules">
        @include('jetsgoacars::admin.rules')
    </section>
    <section id="branding" data-acars-panel class="acars-settings-width" aria-label="Branding">
        @include('jetsgoacars::admin.branding')
    </section>
    <section id="discord" data-acars-panel class="acars-settings-width" aria-label="Discord">
        <div class="card">
            <div class="content">
                <div class="header">
                    <h4 class="title">Discord Bot Integration</h4>
                    <p class="category">
                        Bot Token in <code>.env</code> (<code>JGO_ACARS_DISCORD_BOT_TOKEN</code>):
                        <strong>{{ $discord['has_bot_token'] ? 'Configured' : 'Missing' }}</strong>
                    </p>
                </div>
                <form method="POST" action="{{ route('jetsgoacars.admin.discord.save') }}" style="margin-top:12px;">
                    @csrf
                    <div class="form-group">
                        <label>
                            <input type="checkbox" name="enabled" value="1" {{ $discord['enabled'] ? 'checked' : '' }}>
                            Enable Discord Notifications
                        </label>
                    </div>
                    <div class="form-group">
                        <label for="discord-mode">Delivery mode</label>
                        <select id="discord-mode" name="mode" class="form-control">
                            <option value="live_board" {{ $discord['mode'] === 'live_board' ? 'selected' : '' }}>Live Status Board (edit message in place)</option>
                            <option value="event_feed" {{ $discord['mode'] === 'event_feed' ? 'selected' : '' }}>Event Feed (post new messages)</option>
                            <option value="both" {{ $discord['mode'] === 'both' ? 'selected' : '' }}>Both (Live Board + Event Feed)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="discord-live-channel">Live Board Channel ID</label>
                        <input id="discord-live-channel" name="live_board_channel_id" class="form-control" value="{{ $discord['live_board_channel_id'] }}" placeholder="Discord channel ID">
                    </div>
                    <div class="form-group">
                        <label for="discord-feed-channel">Event Feed Channel ID</label>
                        <input id="discord-feed-channel" name="event_feed_channel_id" class="form-control" value="{{ $discord['event_feed_channel_id'] }}" placeholder="Discord channel ID">
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Save Discord Settings</button>
                </form>
            </div>
        </div>
    </section>
    <section id="scenery" data-acars-panel aria-labelledby="acars-scenery-heading">
        <div class="card"><div class="content">
            <h2 id="acars-scenery-heading">Scenery telemetry</h2>
            <p>Airport scenery received from connected pilots.</p>
            <dl class="acars-scenery-stats">
                <div><dt>Pilots synced</dt><dd>{{ $sceneryStats['pilots'] }}</dd></div>
                <div><dt>Unique airports</dt><dd>{{ $sceneryStats['airports'] }}</dd></div>
            </dl>
        </div></div>
    </section>
</div>
<style>
.acars-section-nav {display:flex;flex-wrap:wrap;gap:6px;margin:0 0 24px;padding:6px;background:var(--jga-surface,#fff);border-radius:10px}
.acars-section-nav a {display:flex;align-items:center;gap:10px;min-height:44px;padding:10px 18px;border-radius:6px;color:var(--jga-ink,#172a42);font-weight:600;text-decoration:none}
.acars-section-nav a:hover {background:var(--jga-soft,#f1f3f8)}
.acars-release-notes {white-space:pre-wrap;overflow-wrap:anywhere;max-height:300px;overflow:auto;background:var(--jga-soft,#f1f3f8);color:inherit;padding:16px}
.acars-update-form {margin-top:24px}
.acars-update-form .btn {margin-top:12px}
.acars-recording-detail {padding:16px;margin-bottom:24px;background:var(--jga-soft,#f1f3f8);border-radius:8px}
.acars-section-nav a[aria-current="page"] {background:var(--jga-ink,#172a42);color:var(--jga-surface,#fff)}
.acars-section-nav a:focus-visible {outline:3px solid var(--jga-focus,#230c93);outline-offset:3px}
#acars-management [hidden] {display:none!important}
.acars-settings-width {max-width:760px}
.acars-settings-width .btn-block {width:auto;min-width:160px;margin-top:24px}
.acars-scenery-stats {display:flex;flex-wrap:wrap;gap:40px;margin-top:24px}
.acars-scenery-stats dd {font-size:26px;font-variant-numeric:tabular-nums;margin:6px 0}
#acars-management .form-group {margin-bottom:20px}
@media(max-width:600px) {.acars-section-nav a {flex:1 1 40%;padding:10px 12px}.acars-settings-width .btn-block {width:100%}}
</style>
<script>
(() => {
    const root = document.getElementById('acars-management');
    const links = Array.from(root.querySelectorAll('[data-acars-section]'));
    const panels = Array.from(root.querySelectorAll('[data-acars-panel]'));
    const key = 'acars-admin-section';
    const valid = id => panels.some(panel => panel.id === id);
    let saved = '';
    try { saved = sessionStorage.getItem(key); } catch (_) {}
    function show(id) {
        if (!valid(id)) id = 'overview';
        panels.forEach(panel => { panel.hidden = panel.id !== id; });
        links.forEach(link => {
            if (link.dataset.acarsSection === id) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
        try { sessionStorage.setItem(key, id); } catch (_) {}
    }
    @php
        $acarsErrorSection = $errors->hasAny(['app_name','airline_name','emblem_color','logo','remove_logo']) ? 'branding' : (old('rule_key') ? 'flight-rules' : '');
        if ($errors->hasAny(['updates','version','confirm'])) $acarsErrorSection = 'updates';
        if (request()->filled('recording') || request()->filled('recordings_page')) $acarsErrorSection = 'recordings';
    @endphp
    const errorSection = @json($acarsErrorSection);
    show(errorSection || (valid(location.hash.slice(1)) ? location.hash.slice(1) : saved));
    links.forEach(link => link.addEventListener('click', event => {
        event.preventDefault();
        const id = link.dataset.acarsSection;
        history.pushState(null, '', '#' + id);
        show(id);
    }));
    window.addEventListener('hashchange', () => show(location.hash.slice(1)));
    root.addEventListener('submit', event => {
        const panel = event.target.closest('[data-acars-panel]');
        if (panel) { try { sessionStorage.setItem(key, panel.id); } catch (_) {} }
    });
})();
</script>
@endsection
