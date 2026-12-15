{{-- Example: include on a signed-in pilot's OWN profile, passing profileUser. --}}
@auth
    @if(isset($profileUser) && (string) $profileUser->id === (string) auth()->id() && \Illuminate\Support\Facades\Route::has('jetsgoacars.profile.scenery'))
        <a href="{{ route('jetsgoacars.profile.scenery') }}" class="btn btn-secondary">My scenery</a>
    @endif
@endauth
