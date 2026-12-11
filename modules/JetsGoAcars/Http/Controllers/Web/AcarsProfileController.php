<?php

namespace Modules\JetsGoAcars\Http\Controllers\Web;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class AcarsProfileController extends Controller
{
    public function scenery(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('jetsgoacars::scenery', self::loadSceneryData($user));
    }

    public function download(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $repo = trim((string) env('JGO_ACARS_GITHUB_REPO', ''));
        $releaseUrl = $repo !== '' ? "https://github.com/{$repo}/releases/latest" : null;

        return view('jetsgoacars::download', [
            'user' => $user,
            'releaseUrl' => $releaseUrl,
            'apiBaseUrl' => url('/api/v1/acars'),
        ]);
    }

    public static function loadSceneryData(User $user): array
    {
        if (!Schema::hasTable('jgo_acars_pilot_scenery')) {
            return [
                'airports' => collect(),
                'scans' => collect(),
                'simulators' => collect(),
            ];
        }

        $airports = DB::table('jgo_acars_pilot_scenery as ps')
            ->leftJoin('airports as a', 'a.icao', '=', 'ps.icao')
            ->where('ps.user_id', $user->id)
            ->orderBy('ps.icao')
            ->get([
                'ps.simulator',
                'ps.icao',
                'ps.tier',
                'ps.updated_at',
                'a.name as airport_name',
                'a.country',
            ]);

        $scans = Schema::hasTable('jgo_acars_pilot_scenery_scans')
            ? DB::table('jgo_acars_pilot_scenery_scans')
                ->where('user_id', $user->id)
                ->orderByDesc('scanned_at')
                ->get()
            : collect();

        return [
            'airports' => $airports,
            'scans' => $scans,
            'simulators' => $airports->pluck('simulator')->unique()->values(),
        ];
    }
}
