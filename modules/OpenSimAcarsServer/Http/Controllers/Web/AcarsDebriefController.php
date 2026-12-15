<?php

namespace Modules\OpenSimAcarsServer\Http\Controllers\Web;

use App\Models\Pirep;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Modules\OpenSimAcarsServer\Models\AcarsFlightTelemetry;

class AcarsDebriefController extends Controller
{
    public function show(Request $request, string $pirepId): View
    {
        $pirep = Pirep::query()
            ->with(['user', 'aircraft', 'dpt_airport', 'arr_airport'])
            ->findOrFail($pirepId);

        $user = $request->user();
        if ($user && $pirep->user_id !== $user->id && !$user->hasRole('admin')) {
            abort(403, 'You do not have permission to view this flight debrief.');
        }

        $telemetry = AcarsFlightTelemetry::query()
            ->where('pirep_id', $pirep->id)
            ->first();

        $traces = null;
        if ($telemetry && !empty($telemetry->trace_path)) {
            $disk = config('jetsgoacars.traces.disk', 'local');
            if (Storage::disk($disk)->exists($telemetry->trace_path)) {
                $raw = Storage::disk($disk)->get($telemetry->trace_path);
                $decoded = @gzdecode($raw);
                if ($decoded !== false) {
                    $json = json_decode($decoded, true);
                    if (is_array($json)) {
                        $traces = $json;
                    }
                }
            }
        }

        return view('jetsgoacars::debrief', [
            'pirep' => $pirep,
            'telemetry' => $telemetry,
            'traces' => $traces,
        ]);
    }
}
