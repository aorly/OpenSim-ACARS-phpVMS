@php
    $templates = $catalog->templates();
    $ruleData = $rules->map(fn($r) => array_merge($r->toArray(), ['revision'=>$ruleService->revision($r)]))->keyBy('id');
    $editor = old('rule_key') ? old() : null;
    $jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
@endphp
<link rel="stylesheet" href="{{ asset('jetsgo/css/acars-rule-manager.css') }}?v={{ filemtime(public_path('jetsgo/css/acars-rule-manager.css')) }}">
<section class="card acars-rules" aria-labelledby="acars-rules-title" id="acars-rules">
<div class="content">
    <div class="acars-toolbar">
        <div><h2 id="acars-rules-title">Flight rules</h2><p>{{ $rules->where('enabled',true)->count() }} active / {{ $rules->count() }} stored · Base score {{ $manifest['base_score'] }}</p></div>
        <a class="btn btn-default" href="{{ route('jetsgoacars.admin.rules.export') }}">Export rules</a>
        <button type="button" class="btn btn-primary" data-new-rule>New rule</button>
    </div>
    <p>Changes apply when a client next loads its policy. Existing flights retain the policy they started with.</p>
    <div class="acars-toolbar">
        <label for="acars-rule-search">Find a rule<input id="acars-rule-search" class="form-control" type="search" placeholder="Name, metric or phase"></label>
        <label for="acars-rule-status">Status<select id="acars-rule-status" class="form-control"><option value="">All rules</option><option value="enabled" selected>Enabled</option><option value="disabled">Disabled</option></select></label>
    </div>
    <div class="acars-rule-list">
    @forelse($rules as $rule)
        @php $template=$templates[$rule->rule_key]??null; $clauses=$rule->condition['all']??$rule->condition['any']??[]; @endphp
        <article class="acars-rule-row" data-rule-row data-status="{{ $rule->enabled?'enabled':'disabled' }}">
            <div class="acars-toolbar"><h3>{{ $rule->name }}</h3><span>{{ $rule->enabled?'Enabled':'Disabled' }} · {{ ucfirst($rule->severity) }} · {{ $rule->points }} points</span></div>
            <p><code>{{ $rule->rule_key }}</code> · {{ implode(', ',$rule->phases??[]) }}</p>
            <details><summary>Conditions &amp; timing</summary>
                <p>Match {{ isset($rule->condition['all'])?'all':'any' }} conditions:</p>
                <ul>@foreach($clauses as $clause)<li><code>{{ $clause['metric']??'Unknown' }} {{ $clause['op']??'?' }} {{ json_encode($clause['value']??null) }}</code></li>@endforeach</ul>
                <p>Hold for {{ $rule->min_duration_sec }} seconds · Repeat no sooner than {{ $rule->cooldown_sec }} seconds.</p>
                @if($rule->cooldown_sec < 30)<p class="acars-caution">Very short cooldown: a persistent event can repeat penalties. Edit before re-enabling.</p>@endif
                @if($template)<p>{{ $template['note'] }}</p>@endif
            </details>
            <div class="acars-toolbar acars-actions">
                <button type="button" class="btn btn-default" data-edit-rule="{{ $rule->id }}" aria-label="Edit {{ $rule->name }}">Edit</button>
                <form method="POST" action="{{ route('jetsgoacars.admin.rules.toggle',$rule) }}">@csrf<input type="hidden" name="revision" value="{{ $ruleService->revision($rule) }}"><button class="btn btn-default" type="submit">{{ $rule->enabled?'Disable':'Enable' }}</button></form>
                <form method="POST" action="{{ route('jetsgoacars.admin.rules.delete',$rule) }}" data-confirm="Delete this rule permanently? Export a backup first.">@csrf @method('DELETE')<input type="hidden" name="revision" value="{{ $ruleService->revision($rule) }}"><button class="btn btn-default" type="submit">Delete</button></form>
            </div>
        </article>
    @empty
        <p>No stored rules. With the rules table installed, an empty library means no active rules.</p>
    @endforelse
    </div>
    <p id="acars-search-empty" role="status" hidden>No matching rules.</p>
    <details class="acars-library"><summary>Rule library · {{ count($templates) }} templates</summary>
        <p>Templates start disabled. Check aircraft compatibility and overlapping deductions before enabling. These are airline screening policies, not certified aircraft limitations.</p>
        <label for="acars-template">Choose a template</label>
        <select id="acars-template" class="form-control"><option value="">Select a rule…</option>@foreach($templates as $key=>$template)<option value="{{ $key }}">{{ $template['category'] }} · {{ $template['name'] }}</option>@endforeach</select>
        <p id="acars-template-note" role="status"></p>
        <button type="button" class="btn btn-default" data-load-template>Load into editor</button>
        <form method="POST" action="{{ route('jetsgoacars.admin.rules.seed') }}" class="acars-actions">@csrf<button class="btn btn-default" type="submit">Add missing templates, disabled</button></form>
    </details>
    <section id="acars-rule-editor" aria-labelledby="acars-editor-title">
        <h2 id="acars-editor-title" tabindex="-1">New rule</h2>
        <p id="acars-editor-note" role="status"></p>
        <form method="POST" action="{{ route('jetsgoacars.admin.rules.store') }}" id="acars-rule-form">
            @csrf<input type="hidden" name="rule_id"><input type="hidden" name="revision">
            <div class="acars-fields">
                <label for="acars-rule-key">Rule key<input id="acars-rule-key" name="rule_key" class="form-control" required pattern="[a-z0-9_]+" maxlength="64"></label>
                <label for="acars-rule-name">Display name<input id="acars-rule-name" name="name" class="form-control" required maxlength="120"></label>
            </div>
            <fieldset><legend>Flight phases</legend><div class="acars-phases">@foreach($catalog::PHASES as $phase)<label><input type="checkbox" name="phases[]" value="{{ $phase }}"> {{ ucfirst(str_replace('_',' ',$phase)) }}</label>@endforeach</div></fieldset>
            <fieldset><legend>Conditions</legend>
                <label for="acars-match">Match<select id="acars-match" class="form-control"><option value="all">All conditions (AND)</option><option value="any">Any condition (OR)</option></select></label>
                <div id="acars-clauses"></div><button type="button" class="btn btn-default" data-add-clause>Add condition</button>
                <details><summary>Advanced JSON</summary><label for="acars-condition-json">Flat all / any condition object</label><textarea id="acars-condition-json" name="condition_json" class="form-control" rows="5" required></textarea><button type="button" class="btn btn-default" data-apply-json>Use JSON in builder</button><p id="acars-json-error" role="alert"></p></details>
            </fieldset>
            <div class="acars-fields">
                <label for="acars-severity">Severity<select id="acars-severity" class="form-control" name="severity">@foreach(['info','warning','penalty','reject'] as $severity)<option value="{{ $severity }}">{{ ucfirst($severity) }}</option>@endforeach</select></label>
                <label for="acars-points">Score adjustment<input id="acars-points" class="form-control" type="number" name="points" min="-100" max="0" value="0" required></label>
                <label for="acars-duration">Minimum duration · seconds<input id="acars-duration" class="form-control" type="number" name="min_duration_sec" min="0" max="3600" value="5" required></label>
                <label for="acars-cooldown">Repeat cooldown · seconds<input id="acars-cooldown" class="form-control" type="number" name="cooldown_sec" min="30" max="86400" value="86400" required></label>
                <label for="acars-sort">Sort order<input id="acars-sort" class="form-control" type="number" name="sort_order" min="0" max="65535" value="100" required></label>
            </div>
            <p>86,400 seconds suppresses repeats for 24 hours; the client has no true per-flight occurrence cap. Positive point awards are not supported here. Reject marks a report rejected: use only for verified policies, never for a safe go-around or diversion.</p>
            <input type="hidden" name="enabled" value="0"><label><input type="checkbox" name="enabled" value="1" id="acars-enabled"> Enable for new flights</label>
            <div class="acars-actions"><button type="submit" class="btn btn-primary">Save rule</button> <button type="button" class="btn btn-default" data-new-rule>Clear editor</button></div>
        </form>
    </section>
    <details><summary>Policy version &amp; recovery</summary><p><code>{{ $manifest['version'] }}</code></p><p><code class="acars-hash">{{ $manifest['hash'] }}</code></p>
        <p>Repair old OpenSim ACARS flights that left a briefing allocated. Matches pilot, flight, tail, route and a unique completed report within 48 hours; ambiguous records stay untouched.</p>
        <form method="POST" action="{{ route('jetsgoacars.admin.briefings.reconcile') }}" data-confirm="Link uniquely matched completed-flight briefings to their reports and release their aircraft allocations?">@csrf<button type="submit" class="btn btn-default">Reconcile completed flight briefings</button></form>
    </details>
</div>
</section>
<script type="application/json" id="acars-rule-data">{!! json_encode(['rules'=>$ruleData,'templates'=>$templates,'metrics'=>$catalog->metrics(),'old'=>$editor],$jsonFlags) !!}</script>
<script defer src="{{ asset('jetsgo/js/acars-rule-manager.js') }}?v={{ filemtime(public_path('jetsgo/js/acars-rule-manager.js')) }}"></script>
