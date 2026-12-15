<?php
namespace Modules\OpenSimAcarsServer\Services;

use App\Models\{Pirep, SimBrief};
use App\Models\Enums\PirepState;
use Illuminate\Support\Facades\{DB, Log};

class AcarsBriefingService
{
    public function forStart(int $userId, array $flight): ?SimBrief
    {
        if (empty($flight['flight_id']) || empty($flight['aircraft_id'])) return null;
        return SimBrief::where('user_id', $userId)->where('flight_id', $flight['flight_id'])
            ->where('aircraft_id', $flight['aircraft_id'])->whereNull('pirep_id')
            ->whereHas('flight', fn ($q) => $q->where('dpt_airport_id', $flight['dpt_airport_id'])->where('arr_airport_id', $flight['arr_airport_id']))
            ->latest('created_at')->first();
    }

    /** Repair only uniquely matched completed module flights; never release another flight's allocation. */
    public function reconcile($actor): int
    {
        $count = 0;
        SimBrief::whereNull('pirep_id')->whereNotNull('flight_id')->chunkById(100, function ($plans) use (&$count, $actor) {
            foreach ($plans as $plan) $count += DB::transaction(function () use ($plan, $actor) {
                $fresh = SimBrief::lockForUpdate()->find($plan->id);
                if (!$fresh || $fresh->pirep_id || !$fresh->getRawOriginal('created_at')) return 0;
                $reports = Pirep::where('user_id', $fresh->user_id)->where('flight_id', $fresh->flight_id)
                    ->where('aircraft_id', $fresh->aircraft_id)->where('source_name', 'JGO ACARS')
                    ->whereIn('state', [PirepState::PENDING, PirepState::ACCEPTED, PirepState::REJECTED])
                    ->whereNotNull('block_on_time')->whereBetween('created_at', [$fresh->created_at, $fresh->created_at->copy()->addHours(48)])
                    ->whereExists(fn ($q) => $q->selectRaw('1')->from('jgo_acars_flight_telemetry')->whereColumn('pirep_id', 'pireps.id'))
                    ->lockForUpdate()->get();
                if ($reports->count() !== 1) return 0;
                $report = $reports->first();
                // A newer plan belongs to a different intention, even on the same route and tail.
                if (SimBrief::where('user_id', $fresh->user_id)->where('flight_id', $fresh->flight_id)->where('aircraft_id', $fresh->aircraft_id)
                    ->where('created_at', '>', $fresh->created_at)->where('created_at', '<=', $report->created_at)->exists()) return 0;
                if (!$fresh->flight || $fresh->flight->dpt_airport_id !== $report->dpt_airport_id || $fresh->flight->arr_airport_id !== $report->arr_airport_id) return 0;
                $fresh->pirep_id = $report->id;
                $fresh->flight_id = null;
                $fresh->save();
                Log::info('ACARS completed-flight briefing reconciled', ['actor'=>$actor,'briefing'=>$fresh->id,'pirep'=>$report->id]);
                return 1;
            });
        });
        return $count;
    }
}
