<section class="card">
    <div class="content">
        <h4 class="title">Desktop app branding</h4>
        <p>Applied when a pilot connects. Leave a field empty to use the app default.</p>
        <form method="POST" action="{{ route('jetsgoacars.admin.branding.save') }}" enctype="multipart/form-data">
            @csrf
            @foreach(['app_name' => ['App name', 32], 'airline_name' => ['Airline name', 48], 'emblem_color' => ['Emblem background (#RRGGBB)', 7]] as $key => [$label, $length])
                <div class="form-group">
                    <label for="acars-{{ $key }}">{{ $label }}</label>
                    <input class="form-control" id="acars-{{ $key }}" name="{{ $key }}" maxlength="{{ $length }}" value="{{ old($key, $branding[$key] ?? '') }}">
                </div>
            @endforeach
            <label for="acars-logo">Airline logo</label>
            <input id="acars-logo" type="file" name="logo" accept="image/png,image/jpeg,image/webp" aria-describedby="acars-logo-help">
            <p id="acars-logo-help">PNG, JPEG or WebP, up to 512 × 512 pixels and 64 KB.</p>
            @if(!empty($branding['logo']))
                <img src="{{ $branding['logo'] }}" width="36" height="36" style="object-fit:contain" alt="Current airline logo">
                <label><input type="checkbox" name="remove_logo" value="1"> Remove current logo</label>
            @endif
            <button type="submit" class="btn btn-primary btn-block">Save branding</button>
        </form>
    </div>
</section>
