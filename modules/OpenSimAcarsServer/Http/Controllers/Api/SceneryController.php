<?php

namespace Modules\OpenSimAcarsServer\Http\Controllers\Api;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\OpenSimAcarsServer\Services\AcarsAirportGeometryService;

class SceneryController extends Controller
{
    public function __construct(
        private readonly AcarsAirportGeometryService $geometryService,
    ) {
    }

    public function list(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!Schema::hasTable('jgo_acars_pilot_scenery')) {
            return response()->json(['airports' => []]);
        }

        $rows = DB::table('jgo_acars_pilot_scenery')
            ->where('user_id', $user->id)
            ->orderBy('icao')
            ->get(['simulator', 'icao', 'tier']);

        return response()->json([
            'airports' => $rows,
            'icaos' => $rows->pluck('icao')->unique()->values(),
        ]);
    }

    public function nearestStand(Request $request): JsonResponse
    {
        // Optional full layout keeps existing clients and cached API routes compatible.
        if ($request->boolean('layout')) {
            $validated = $request->validate(['icao' => 'required|string|regex:/^[A-Za-z0-9]{3,4}$/']);
            $icao = strtoupper($validated['icao']);
            $service = \Modules\AiracManager\Services\AiracGroundLayoutService::class;
            $layout = class_exists($service) ? app($service)->read($icao) : [
                'icao' => $icao, 'source' => null,
                'layers' => array_fill_keys(['runways', 'taxiways', 'stands', 'helipads', 'aprons'], []),
                'truncated' => [], 'excluded' => 0,
            ];

            return response()->json($layout)->header('Cache-Control', 'private, no-store');
        }

        $validated = $request->validate([
            'icao' => 'required|string|min:3|max:4',
            'lat' => 'required|numeric|between:-90,90',
            'lon' => 'required|numeric|between:-180,180',
        ]);

        $stand = $this->geometryService->findNearestStand(
            $validated['icao'],
            (float) $validated['lat'],
            (float) $validated['lon'],
        );

        return response()->json(['stand' => $stand]);
    }

    public function sync(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'simulator' => 'required|string|max:32',
            'scan_hash' => 'required|string|max:128',
            'scanned_at' => 'nullable|date',
            'airports' => 'required|array|max:20000',
            'airports.*.icao' => 'required|string|min:3|max:8',
            'airports.*.tier' => 'nullable|string|in:addon,official',
        ]);

        /** @var User $user */
        $user = $request->user();
        $sim = strtolower(trim($validated['simulator']));
        $now = Carbon::now('UTC');

        $existingScan = DB::table('jgo_acars_pilot_scenery_scans')
            ->where('user_id', $user->id)
            ->where('simulator', $sim)
            ->first();

        if ($existingScan && $existingScan->scan_hash === $validated['scan_hash']) {
            return response()->json([
                'synced' => false,
                'unchanged' => true,
                'airport_count' => (int) $existingScan->airport_count,
            ]);
        }

        $deduped = [];
        foreach ($validated['airports'] as $item) {
            $icao = strtoupper(trim($item['icao']));
            if ($icao === '') {
                continue;
            }
            $deduped[$icao] = [
                'user_id' => $user->id,
                'simulator' => $sim,
                'icao' => $icao,
                'tier' => $item['tier'] ?? 'addon',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($user, $sim, $validated, $deduped, $now) {
            DB::table('jgo_acars_pilot_scenery')
                ->where('user_id', $user->id)
                ->where('simulator', $sim)
                ->delete();

            foreach (array_chunk(array_values($deduped), 500) as $chunk) {
                DB::table('jgo_acars_pilot_scenery')->insert($chunk);
            }

            DB::table('jgo_acars_pilot_scenery_scans')->updateOrInsert(
                ['user_id' => $user->id, 'simulator' => $sim],
                [
                    'scan_hash' => $validated['scan_hash'],
                    'airport_count' => count($deduped),
                    'scanned_at' => !empty($validated['scanned_at']) ? Carbon::parse($validated['scanned_at']) : $now,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        });

        return response()->json([
            'synced' => true,
            'unchanged' => false,
            'airport_count' => count($deduped),
        ]);
    }
}
