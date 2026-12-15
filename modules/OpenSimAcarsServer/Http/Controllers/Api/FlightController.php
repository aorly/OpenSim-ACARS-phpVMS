<?php

namespace Modules\OpenSimAcarsServer\Http\Controllers\Api;

use App\Models\Pirep;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\OpenSimAcarsServer\Services\AcarsTelemetryService;

class FlightController extends Controller
{
    public function __construct(
        private readonly AcarsTelemetryService $telemetryService,
    ) {
    }

    public function start(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'flight_id' => 'nullable|string|max:36',
            'aircraft_id' => 'nullable|integer',
            'flight_number' => 'nullable|string|max:24',
            'dpt_airport_id' => 'required|string|min:3|max:8',
            'arr_airport_id' => 'required|string|min:3|max:8',
            'alt_airport_id' => 'nullable|string|min:3|max:8',
            'route' => 'nullable|string|max:2000',
            'cruise_fl' => 'nullable|integer|min:0|max:600',
            'rules_version' => 'nullable|string|max:64',
        ]);

        /** @var User $user */
        $user = $request->user();
        $pirep = $this->telemetryService->startFlight($user, $validated);

        return response()->json([
            'pirep_id' => $pirep->id,
            'state' => $pirep->state,
            'status' => $pirep->status,
        ], 201);
    }

    public function position(Request $request, string $pirepId): JsonResponse
    {
        $pirep = $this->findOwnedPirep($request, $pirepId);
        if (!$pirep) {
            return $this->notFound();
        }

        $validated = $request->validate([
            'timestamp' => 'nullable|date',
            'phase' => 'required|string|max:32',
            'lat' => 'required|numeric|between:-90,90',
            'lon' => 'required|numeric|between:-180,180',
            'altitude_msl_ft' => 'nullable|numeric',
            'altitude_agl_ft' => 'nullable|numeric',
            'gs_kt' => 'nullable|numeric',
            'ias_kt' => 'nullable|numeric',
            'vs_fpm' => 'nullable|numeric',
            'heading_true' => 'nullable|numeric',
            'fuel_kg' => 'nullable|numeric',
            'distance_flown_nm' => 'nullable|numeric',
            'distance_remaining_nm' => 'nullable|numeric',
            'eta_utc' => 'nullable|date',
            'sim_rate' => 'nullable|numeric',
            'is_paused' => 'nullable|boolean',
        ]);

        $this->telemetryService->recordPosition($pirep, $validated);

        return response()->json([
            'ok' => true,
            'pirep_id' => $pirep->id,
            'status' => $pirep->status,
        ]);
    }

    public function finish(Request $request, string $pirepId): JsonResponse
    {
        $pirep = $this->findOwnedPirep($request, $pirepId);
        if (!$pirep) {
            return $this->notFound();
        }

        $payload = $this->decodePayload($request);
        $result = $this->telemetryService->finishFlight($pirep, $payload);

        return response()->json($result);
    }

    public function cancel(Request $request, string $pirepId): JsonResponse
    {
        $pirep = $this->findOwnedPirep($request, $pirepId);
        if (!$pirep) {
            return $this->notFound();
        }

        $this->telemetryService->cancelFlight($pirep);

        return response()->json([
            'ok' => true,
            'pirep_id' => $pirep->id,
            'state' => $pirep->state,
        ]);
    }

    private function findOwnedPirep(Request $request, string $pirepId): ?Pirep
    {
        /** @var User $user */
        $user = $request->user();

        return Pirep::query()
            ->where('id', $pirepId)
            ->where('user_id', $user->id)
            ->first();
    }

    private function decodePayload(Request $request): array
    {
        if (strlen($request->getContent())>32*1024*1024) abort(413,'Recording exceeds the upload limit.');
        if (strtolower((string) $request->header('Content-Encoding')) === 'gzip') {
            $decoded = @gzdecode($request->getContent(),32*1024*1024);
            if ($decoded === false) abort(422,'Compressed recording is invalid or exceeds the expanded upload limit.');
            $json=json_decode($decoded,true,64);
            if (!is_array($json)) abort(422,'Compressed recording must contain a JSON object.');
            return $json;
        }

        return $request->all();
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'error' => [
                'code' => 'PIREP_NOT_FOUND',
                'message' => 'Active flight session not found for this pilot.',
            ],
        ], 404);
    }
}
