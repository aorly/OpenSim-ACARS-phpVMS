<?php

namespace Modules\OpenSimAcarsServer\Http\Controllers\Web;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Modules\OpenSimAcarsServer\Services\AcarsNavigraphService;

class AcarsNavigraphController extends Controller
{
    public function __construct(
        private readonly AcarsNavigraphService $navigraphService,
    ) {
    }

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('jetsgoacars::navigraph', [
            'configured' => $this->navigraphService->isConfigured(),
            'linked' => $this->navigraphService->isLinked($user),
        ]);
    }

    public function connect(Request $request): RedirectResponse
    {
        if (!$this->navigraphService->isConfigured()) {
            return redirect()->route('jetsgoacars.navigraph.index')
                ->withErrors(['navigraph' => 'Navigraph client credentials are not configured on the site yet.']);
        }

        $state = Str::random(32);
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $request->session()->put('jgo_acars_ng_state', $state);
        $request->session()->put('jgo_acars_ng_verifier', $verifier);

        return redirect()->away($this->navigraphService->buildAuthorizeUrl($state, $challenge));
    }

    public function callback(Request $request): RedirectResponse
    {
        $expectedState = (string) $request->session()->pull('jgo_acars_ng_state', '');
        $verifier = (string) $request->session()->pull('jgo_acars_ng_verifier', '');
        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');

        if ($expectedState === '' || $state !== $expectedState || $code === '') {
            return redirect()->route('jetsgoacars.navigraph.index')
                ->withErrors(['navigraph' => 'Navigraph authorization state mismatch or cancelled.']);
        }

        /** @var User $user */
        $user = $request->user();
        $ok = $this->navigraphService->exchangeCode($user, $code, $verifier);

        if (!$ok) {
            return redirect()->route('jetsgoacars.navigraph.index')
                ->withErrors(['navigraph' => 'Could not complete Navigraph token exchange.']);
        }

        return redirect()->route('jetsgoacars.navigraph.index')
            ->with('status', 'Navigraph account linked! OpenSim ACARS will pick it up automatically.');
    }

    public function disconnect(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->navigraphService->disconnect($user);

        return redirect()->route('jetsgoacars.navigraph.index')
            ->with('status', 'Navigraph account unlinked.');
    }
}
