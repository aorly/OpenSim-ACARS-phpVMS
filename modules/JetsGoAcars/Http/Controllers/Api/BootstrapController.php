<?php

namespace Modules\JetsGoAcars\Http\Controllers\Api;

use Modules\AiracManager\Services\AiracDataService;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Modules\JetsGoAcars\Services\AcarsAiracPackService;
use Modules\JetsGoAcars\Services\AcarsNavigraphService;
use Modules\JetsGoAcars\Services\AcarsRuleService;

class BootstrapController extends Controller
{
    public function __construct(
        private readonly AcarsRuleService $ruleService,
        private readonly AcarsAiracPackService $airacPackService,
        private readonly AcarsNavigraphService $navigraphService,
    ) {
    }

    public function clearance(Request $request): JsonResponse
    {
        $input = $request->validate([
            'icao' => ['required', 'string', 'regex:/^[A-Z0-9]{3,4}$/D'],
            'fix' => ['sometimes', 'string', 'regex:/^[A-Z0-9]{2,7}$/D'],
        ]);
        if (!class_exists(AiracDataService::class) || !($db = AiracDataService::getConnection())) {
            return response()->json(['message' => 'AIRAC unavailable'], 503);
        }
        $data = ['icao' => $input['icao'], 'cycle' => AiracDataService::getMetadata()['cycle'] ?? null];
        if (!isset($input['fix'])) {
            $station = AiracDataService::getStationProcedures($input['icao']);
            foreach (['runways', 'sids', 'stars', 'approaches'] as $group) {
                $data[$group] = array_map(static fn ($row) => array_intersect_key($row,
                    array_flip(['name', 'runway_name', 'type', 'arinc_name'])), $station[$group] ?? []);
            }
        } else {
            $data['fixes'] = [];
            foreach (['waypoint', 'vor', 'ndb'] as $table) {
                $exists = $db->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=?");
                $exists->execute([$table]);
                if (!$exists->fetchColumn()) {
                    continue;
                }
                $query = $db->prepare("SELECT ident, region, laty AS lat, lonx AS lon FROM $table
                    WHERE ident GLOB ? ORDER BY ident, region LIMIT 20");
                $query->execute([$input['fix'].'*']);
                foreach ($query->fetchAll(\PDO::FETCH_ASSOC) as $fix) {
                    $data['fixes'][] = ['kind' => $table] + $fix;
                }
            }
        }
        return response()->json($data);
    }

    public function bootstrap(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $rules = $this->ruleService->getRuleManifest();
        $airac = $this->airacPackService->getManifest();

        $cartoKey = '';
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('disposable_settings')) {
                $val = \Illuminate\Support\Facades\DB::table('disposable_settings')
                    ->where('key', 'dbasic.carto_api_key')
                    ->value('value');
                if (is_string($val) && trim($val) !== '') {
                    $cartoKey = trim($val);
                }
            }
        } catch (\Throwable $e) {
            // fallback below
        }
        if ($cartoKey === '') {
            try {
                if (class_exists(\Igaster\LaravelTheme\Facades\Theme::class)) {
                    $cartoKey = trim((string) \Igaster\LaravelTheme\Facades\Theme::getSetting('api_carto'));
                }
            } catch (\Throwable $e) {
                $cartoKey = '';
            }
        }
        if ($cartoKey === '') {
            $cartoKey = trim((string) env('CARTO_API_KEY', ''));
        }

        return response()->json([
            'branding' => (object) app(\Modules\JetsGoAcars\Services\AcarsBranding::class)->read(),
            'pilot' => [
                'id' => $user->id,
                'pilot_id' => $user->ident ?? (string) $user->pilot_id,
                'name' => $user->name,
                'rank' => $user->rank->name ?? null,
                'avatar_url' => $user->avatar ?? null,
            ],
            'rules' => [
                'version' => $rules['version'],
                'hash' => $rules['hash'],
            ],
            'airac' => $airac,
            'basemap' => [
                'version' => config('jetsgoacars.basemap.version'),
                'pmtiles_url' => config('jetsgoacars.basemap.pmtiles_url'),
                'pmtiles_sha256' => config('jetsgoacars.basemap.pmtiles_sha256'),
                'carto_key' => $cartoKey !== '' ? $cartoKey : null,
            ],
            'features' => config('jetsgoacars.features', [
                'discord_rpc_enabled' => true,
                'scenery_scanner_enabled' => true,
                'position_interval_sec' => 15,
            ]),
            'navigraph' => [
                'enabled' => $this->navigraphService->isConfigured(),
                'linked' => $this->navigraphService->isLinked($user),
                'connect_url' => url('/acars/navigraph'),
            ],
        ]);
    }

    public function rules(Request $request): JsonResponse
    {
        $manifest = $this->ruleService->getRuleManifest();
        $etag = '"'.$manifest['hash'].'"';

        if ($request->headers->get('If-None-Match') === $etag) {
            return response()->json(null, 304)->header('ETag', $etag);
        }

        return response()->json($manifest)->header('ETag', $etag);
    }

    public function airacManifest(): JsonResponse
    {
        return response()->json([
            'airac' => $this->airacPackService->getManifest(),
            'basemap' => [
                'version' => config('jetsgoacars.basemap.version'),
                'pmtiles_url' => config('jetsgoacars.basemap.pmtiles_url'),
                'pmtiles_sha256' => config('jetsgoacars.basemap.pmtiles_sha256'),
            ],
        ]);
    }

    public function airacPack(Request $request): Response
    {
        $pack = $this->airacPackService->getPackContents();
        $etag = '"'.$pack['sha256'].'"';

        if ($request->headers->get('If-None-Match') === $etag) {
            return response('', 304)->header('ETag', $etag);
        }

        return response($pack['bytes'], 200, [
            'Content-Type' => 'application/gzip',
            'Content-Disposition' => 'attachment; filename="'.$pack['filename'].'"',
            'ETag' => $etag,
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
