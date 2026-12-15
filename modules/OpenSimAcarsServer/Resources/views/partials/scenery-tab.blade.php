@php
    $inventory = $inventory ?? app(\Modules\OpenSimAcarsServer\Services\AcarsSceneryInventory::class)->read((int) auth()->id());
@endphp
<section aria-labelledby="scenery-title">
    <h1 id="scenery-title">My scenery</h1>
    <p>Airports detected by ACARS in your last simulator scan. Only you can see your library.</p>
    @if(!$inventory['available'])
        <p role="status">Scenery synchronization is not available on this installation yet.</p>
    @else
        @foreach($inventory['scans'] as $scan)
            <p><strong>{{ strtoupper($scan->simulator) }}</strong> · {{ number_format($scan->airport_count) }} airports · Last received {{ $scan->updated_at ?: 'Unknown' }} UTC @if($scan->stale) · Scan may be outdated @endif</p>
        @endforeach
        <form method="GET" action="{{ route('jetsgoacars.profile.scenery') }}" class="row mb-3">
            <div class="col-md-4"><label for="scenery-simulator">Simulator</label>
                <select id="scenery-simulator" name="simulator" class="form-control"><option value="">All simulators</option>
                    @foreach($inventory['simulators'] as $sim)<option value="{{ $sim }}" @selected($inventory['simulator'] === $sim)>{{ strtoupper($sim) }}</option>@endforeach
                </select></div>
            <div class="col-md-5"><label for="scenery-query">Airport name or ICAO</label><input id="scenery-query" name="q" value="{{ $inventory['q'] }}" maxlength="100" class="form-control" type="search"></div>
            <div class="col-md-3"><button class="btn btn-primary mt-4" type="submit">Find airports</button> <a href="{{ route('jetsgoacars.profile.scenery') }}">Reset</a></div>
        </form>
        @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
        <p>{{ number_format($inventory['total']) }} matching airport entries</p>
        @if(count($inventory['airports']))
            <div class="table-responsive"><table class="table"><caption>Detected airports, page {{ $inventory['page'] }} of {{ $inventory['last_page'] }}</caption>
                <thead><tr><th scope="col">ICAO</th><th scope="col">Airport</th><th scope="col">Simulator</th><th scope="col">Scenery</th></tr></thead>
                <tbody>@foreach($inventory['airports'] as $airport)<tr><th scope="row">{{ $airport->icao }}</th><td>{{ $airport->airport_name ?: 'Airport name unavailable' }}</td><td>{{ strtoupper($airport->simulator) }}</td><td>{{ $airport->tier === 'addon' ? 'Add-on' : ($airport->tier === 'official' ? 'Official' : 'Unknown') }}</td></tr>@endforeach</tbody>
            </table></div>
            <nav aria-label="Scenery pages">
                @if($inventory['page'] > 1)<a class="btn btn-secondary" href="{{ route('jetsgoacars.profile.scenery', ['simulator' => $inventory['simulator'], 'q' => $inventory['q'], 'page' => $inventory['page'] - 1]) }}">Previous</a>@endif
                @if($inventory['page'] < $inventory['last_page'])<a class="btn btn-secondary" href="{{ route('jetsgoacars.profile.scenery', ['simulator' => $inventory['simulator'], 'q' => $inventory['q'], 'page' => $inventory['page'] + 1]) }}">Next</a>@endif
            </nav>
        @else
            <p>{{ count($inventory['scans']) ? 'No airports match this view. Try another simulator or reset the search.' : 'No scan received yet.' }}</p>
        @endif
        <p class="mt-3">To update your library, open ACARS → Settings → Installed Airport Scanner → Scan &amp; Sync, then reload this page. Refreshing the website does not scan your computer.</p>
    @endif
</section>
