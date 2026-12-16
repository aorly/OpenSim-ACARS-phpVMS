<?php

namespace Modules\OpenSimAcarsServer\Services;

use App\Events\PirepFiled;
use App\Models\Acars;
use App\Models\Aircraft;
use App\Models\Bid;
use App\Models\Enums\AcarsType;
use App\Models\Enums\AircraftState;
use App\Models\Enums\PirepSource;
use App\Models\Enums\PirepState;
use App\Models\Enums\PirepStatus;
use App\Models\Flight;
use App\Models\Pirep;
use App\Models\SimBrief;
use App\Models\User;
use App\Services\PirepService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\OpenSimAcarsServer\Models\AcarsFlightTelemetry;

class AcarsTelemetryService
{
    public function __construct(
        private readonly AcarsDiscordService $discordService,
        private readonly PirepService $pirepService,
    ) {
    }

    public function startFlight(User $user, array $payload): Pirep
    {
        $rawFlightNum = (string) ($payload['flight_number'] ?? '1');
        $cleanFlightNum = preg_replace('/^[A-Z]{2,3}/i', '', trim($rawFlightNum)) ?: $rawFlightNum;
        $dpt = strtoupper((string) $payload['dpt_airport_id']);
        $aircraftId = $this->resolveAircraftId($user, $payload, $dpt);

        if (!$aircraftId) {
            throw ValidationException::withMessages([
                'aircraft_id' => ['No aircraft is assigned to this flight yet. Select an aircraft on JGO Dispatch and refresh.'],
            ]);
        }

        $attrs = [
            'airline_id' => $payload['airline_id'] ?? $user->airline_id,
            'aircraft_id' => $aircraftId,
            'flight_id' => $payload['flight_id'] ?? null,
            'flight_number' => $cleanFlightNum,
            'dpt_airport_id' => $dpt,
            'arr_airport_id' => strtoupper((string) $payload['arr_airport_id']),
            'alt_airport_id' => !empty($payload['alt_airport_id']) ? strtoupper((string) $payload['alt_airport_id']) : null,
            'route' => $payload['route'] ?? null,
            'level' => (int) ($payload['cruise_fl'] ?? 0),
            'source' => PirepSource::ACARS,
            'source_name' => 'JGO ACARS',
            'status' => PirepStatus::BOARDING,
            'block_off_time' => Carbon::now('UTC'),
        ];

        // Use the core PIREP lifecycle to consume this pilot's matching planning allocation.
        $briefing = app(AcarsBriefingService::class)->forStart($user->id, $attrs);
        if ($briefing) $attrs['simbrief_id'] = $briefing->id;

        $pirep = $this->pirepService->prefile($user, $attrs);

        AcarsFlightTelemetry::updateOrCreate(
            ['pirep_id' => $pirep->id],
            [
                'user_id' => $user->id,
                'rules_version' => $payload['rules_version'] ?? null,
                'score' => 0,
            ]
        );

        $this->appendAcarsLog($pirep, 'Flight tracking started (OpenSim ACARS)', Carbon::now('UTC'));

        $this->discordService->onFlightStarted($pirep);

        return $pirep;
    }

    public function recordPosition(Pirep $pirep, array $payload): Acars
    {
        $prevStatus = $pirep->status;

        $acars = new Acars();
        $acars->pirep_id = $pirep->id;
        $acars->type = AcarsType::FLIGHT_PATH;
        $acars->lat = (float) $payload['lat'];
        $acars->lon = (float) $payload['lon'];
        $acars->altitude = (float) ($payload['altitude_msl_ft'] ?? 0);
        $acars->altitude_agl = (float) ($payload['altitude_agl_ft'] ?? 0);
        $acars->gs = (int) round((float) ($payload['gs_kt'] ?? 0));
        $acars->ias = (int) round((float) ($payload['ias_kt'] ?? 0));
        $acars->vs = (float) ($payload['vs_fpm'] ?? 0);
        $acars->heading = (int) round((float) ($payload['heading_true'] ?? 0));
        $acars->fuel = (float) ($payload['fuel_kg'] ?? 0);
        $acars->distance = (float) ($payload['distance_flown_nm'] ?? 0);
        $acars->sim_time = !empty($payload['timestamp']) ? Carbon::parse($payload['timestamp']) : Carbon::now('UTC');
        $acars->save();

        $pirep->status = $this->mapPhaseToStatus((string) ($payload['phase'] ?? 'enroute'));
        // phpVMS casts distance to a unit object. Leave it untouched when omitted.
        if (isset($payload['distance_flown_nm'])) {
            $pirep->distance = (float) $payload['distance_flown_nm'];
        }
        $pirep->save();

        if ($pirep->status !== $prevStatus) {
            $this->discordService->onFlightUpdated($pirep);
        }

        return $acars;
    }

    public function finishFlight(Pirep $pirep, array $payload): array
    {
        return DB::transaction(function () use ($pirep, $payload) {
            $locked=Pirep::whereKey($pirep->id)->lockForUpdate()->firstOrFail();
            $existing=AcarsFlightTelemetry::where('pirep_id',$locked->id)->lockForUpdate()->first();
            if ($existing && !empty($existing->trace_path)) {
                return ['pirep_id'=>$locked->id,'state'=>$locked->state,'score'=>$existing->score,
                    'trace_stored'=>Storage::disk(config('jetsgoacars.traces.disk','local'))->exists($existing->trace_path),
                    'debrief_url'=>url('/acars/debrief/'.$locked->id),'replayed'=>true];
            }
            if ((int)$locked->state!==PirepState::IN_PROGRESS) throw ValidationException::withMessages(['phase_traces'=>['This report is already filed. Retain the local recording for review rather than filing it again.']]);
            $payload=(new AcarsRecordingService())->normalize($payload);
            return $this->applyFinish($locked,$payload);
        });
    }

    private function applyFinish(Pirep $pirep, array $payload): array
    {
        $summary = $payload['summary'] ?? [];
        $landing = $payload['landing_metrics'] ?? [];
        $ruleEvents = $payload['rule_events'] ?? [];
        $oooi = $payload['oooi'] ?? [];

        $score = 0;
        $rejected = false;
        foreach ($ruleEvents as $event) {
            $score += (int) ($event['points'] ?? 0);
            if (($event['severity'] ?? null) === 'reject') {
                $rejected = true;
            }
        }

        $tracePath = null;
        if (!empty($payload['phase_traces'])) {
            $disk = config('jetsgoacars.traces.disk', 'local');
            $dir = trim((string) config('jetsgoacars.traces.directory', 'acars-traces'), '/');
            $now = Carbon::now('UTC');
            $tracePath = sprintf('%s/%s/%s/%s.json.gz', $dir, $now->format('Y'), $now->format('m'), $pirep->id);
            $encoded = gzencode(json_encode($payload['phase_traces']), 6);
            if ($encoded===false || !Storage::disk($disk)->put($tracePath, $encoded)) {
                throw ValidationException::withMessages(['phase_traces'=>['The detailed recording could not be saved. Retry with your retained local recording.']]);
            }
        }

        $flightMinutes = max(1, (int) round(((int) ($summary['flight_time_sec'] ?? 0)) / 60));
        $attrs = [
            'flight_time' => $flightMinutes,
            'fuel_used' => (float) ($summary['fuel_used_kg'] ?? 0),
            'landing_rate' => isset($landing['touchdown_vs_fpm']) && $landing['touchdown_vs_fpm'] !== null
                ? (float) $landing['touchdown_vs_fpm']
                : null,
            'score' => $score,
            'notes' => $summary['pilot_comment'] ?? $pirep->notes,
            'block_on_time' => !empty($oooi['in_utc']) ? Carbon::parse($oooi['in_utc']) : Carbon::now('UTC'),
        ];

        if (isset($summary['distance_nm'])) {
            $attrs['distance'] = (float) $summary['distance_nm'];
        }

        $pirep = $this->pirepService->file($pirep, $attrs);

        if ($rejected) {
            $pirep = $this->pirepService->changeState($pirep, PirepState::REJECTED);
        } elseif (method_exists($this->pirepService, 'submit')) {
            $this->pirepService->submit($pirep);
            $pirep->refresh();
        } else {
            event(new PirepFiled($pirep));
        }

        AcarsFlightTelemetry::updateOrCreate(
            ['pirep_id' => $pirep->id],
            [
                'user_id' => $pirep->user_id,
                'score' => $score,
                'oooi' => $oooi,
                'departure_metrics' => $payload['departure_metrics'] ?? null,
                'landing_metrics' => $landing,
                'rule_events' => $ruleEvents,
                'trace_path' => $tracePath,
            ]
        );

        $this->writeFinishAcarsLogs($pirep, $payload, $score);

        DB::afterCommit(fn () => $this->discordService->onFlightFinished($pirep, $score));

        return [
            'pirep_id' => $pirep->id,
            'state' => $pirep->state,
            'score' => $score,
            'trace_stored' => $tracePath !== null,
            'debrief_url' => url('/acars/debrief/'.$pirep->id),
            'pirep_url' => url('/pireps/'.$pirep->id),
        ];
    }

    public function cancelFlight(Pirep $pirep): void
    {
        if (method_exists($this->pirepService, 'cancel')) {
            $this->pirepService->cancel($pirep);
        } else {
            $pirep->state = PirepState::CANCELLED;
            $pirep->save();
        }

        $this->discordService->onFlightCancelled($pirep);
    }

    private function resolveAircraftId(User $user, array $payload, string $dptAirport): ?int
    {
        if (!empty($payload['aircraft_id'])) {
            return (int) $payload['aircraft_id'];
        }

        $bid = Bid::query()
            ->where('user_id', $user->id)
            ->when(!empty($payload['flight_id']), fn ($q) => $q->where('flight_id', $payload['flight_id']))
            ->latest('updated_at')
            ->first();
        if ($bid && !empty($bid->aircraft_id)) {
            return (int) $bid->aircraft_id;
        }

        if (!empty($payload['flight_id'])) {
            $sb = SimBrief::query()
                ->where('user_id', $user->id)
                ->where('flight_id', $payload['flight_id'])
                ->latest('created_at')
                ->first();
            if ($sb && !empty($sb->aircraft_id)) {
                return (int) $sb->aircraft_id;
            }

            $flight = Flight::with('subfleets')->find($payload['flight_id']);
            if ($flight && $flight->subfleets->isNotEmpty()) {
                $subfleetIds = $flight->subfleets->pluck('id')->all();
                $ac = Aircraft::query()
                    ->whereIn('subfleet_id', $subfleetIds)
                    ->where('state', AircraftState::PARKED)
                    ->orderByRaw('CASE WHEN airport_id = ? THEN 0 ELSE 1 END', [$dptAirport])
                    ->first();
                if ($ac) {
                    return (int) $ac->id;
                }
            }
        }

        $fallback = Aircraft::query()
            ->where('state', AircraftState::PARKED)
            ->orderByRaw('CASE WHEN airport_id = ? THEN 0 ELSE 1 END', [$dptAirport])
            ->first();

        return $fallback ? (int) $fallback->id : null;
    }

    private function appendAcarsLog(Pirep $pirep, string $message, ?Carbon $at = null): void
    {
        $ts = $at ?? Carbon::now('UTC');
        $log = new Acars();
        $log->pirep_id = $pirep->id;
        $log->type = AcarsType::LOG;
        $log->log = mb_substr($message, 0, 250);
        $log->sim_time = $ts;
        $log->created_at = $ts;
        $log->updated_at = $ts;
        $log->source = 'JGO ACARS';
        $log->save();
    }

    private function writeFinishAcarsLogs(Pirep $pirep, array $payload, int $score): void
    {
        $entries = [];
        $oooi = $payload['oooi'] ?? [];
        $dep = $payload['departure_metrics'] ?? [];
        $land = $payload['landing_metrics'] ?? [];
        $ruleEvents = is_array($payload['rule_events'] ?? null) ? $payload['rule_events'] : [];
        $actionEvents = is_array($payload['action_events'] ?? null) ? $payload['action_events'] : [];

        // 1. Switch / phase / flap / gear / GSX action events
        foreach ($actionEvents as $ev) {
            if (!is_array($ev)) {
                continue;
            }
            $label = trim((string) ($ev['label'] ?? $ev['feature'] ?? 'Event'));
            $value = trim((string) ($ev['value'] ?? ''));
            $ts = !empty($ev['timestamp_utc']) ? Carbon::parse($ev['timestamp_utc']) : Carbon::now('UTC');
            $entries[] = [
                'ts' => $ts,
                'msg' => $value !== '' ? "{$label}: {$value}" : $label,
            ];
        }

        // 2. Rule events (flags / penalties / warnings)
        foreach ($ruleEvents as $ev) {
            if (!is_array($ev)) {
                continue;
            }
            $name = trim((string) ($ev['rule_name'] ?? $ev['rule_id'] ?? 'Rule event'));
            $pts = (int) ($ev['points'] ?? 0);
            $sev = strtoupper((string) ($ev['severity'] ?? 'INFO'));
            $phase = !empty($ev['phase']) ? ' ['.$ev['phase'].']' : '';
            $ptsText = $pts !== 0 ? " ({$pts} pts)" : '';
            $ts = !empty($ev['triggered_at']) ? Carbon::parse($ev['triggered_at']) : Carbon::now('UTC');
            $entries[] = [
                'ts' => $ts,
                'msg' => "[{$sev}]{$phase} {$name}{$ptsText}",
            ];
        }

        // 3. Departure milestones
        if (isset($dep['pushback_qnh_hpa'])) {
            $qnhMsg = 'Pushback QNH: '.$dep['pushback_qnh_hpa'].' hPa';
            if (isset($dep['metar_qnh_hpa'])) {
                $match = isset($dep['qnh_match']) ? ($dep['qnh_match'] ? 'MATCH' : 'MISMATCH') : '';
                $qnhMsg .= ' (METAR Q'.$dep['metar_qnh_hpa'].($match !== '' ? " · {$match}" : '').')';
            }
            $entries[] = [
                'ts' => !empty($oooi['out_utc']) ? Carbon::parse($oooi['out_utc']) : Carbon::now('UTC'),
                'msg' => $qnhMsg,
            ];
        }
        if (isset($dep['rotation_ias_kt'])) {
            $rotMsg = 'Rotation: '.$dep['rotation_ias_kt'].' kt IAS';
            if (isset($dep['planned_vr_kt'])) {
                $delta = $dep['rotation_delta_kt'] ?? 0;
                $rotMsg .= ' (VR '.$dep['planned_vr_kt'].' kt, '.($delta >= 0 ? '+' : '').$delta.' kt)';
            }
            $entries[] = [
                'ts' => !empty($oooi['off_utc']) ? Carbon::parse($oooi['off_utc'])->subSeconds(3) : Carbon::now('UTC'),
                'msg' => $rotMsg,
            ];
        }
        if (isset($dep['liftoff_ias_kt'])) {
            $loMsg = 'Liftoff: '.$dep['liftoff_ias_kt'].' kt IAS';
            if (isset($dep['liftoff_pitch_deg'])) {
                $loMsg .= ' · pitch '.$dep['liftoff_pitch_deg'].'°';
            }
            if (isset($dep['takeoff_wind_kt'])) {
                $loMsg .= sprintf(' · wind %03d°/%s kt', (int) ($dep['takeoff_wind_dir_deg'] ?? 0), $dep['takeoff_wind_kt']);
            }
            $entries[] = [
                'ts' => !empty($oooi['off_utc']) ? Carbon::parse($oooi['off_utc']) : Carbon::now('UTC'),
                'msg' => $loMsg,
            ];
        }

        // 4. Touchdown & bounce milestones
        $touches = is_array($land['touches'] ?? null) ? $land['touches'] : [];
        if (count($touches) > 0) {
            foreach ($touches as $t) {
                if (!is_array($t)) {
                    continue;
                }
                $num = (int) ($t['touch_number'] ?? 1);
                $rwy = !empty($t['runway']) ? ' (RWY '.$t['runway'].')' : '';
                $vs = isset($t['vs_fpm']) ? round((float) $t['vs_fpm']).' fpm' : '—';
                $g = isset($t['g_force']) ? number_format((float) $t['g_force'], 2).' G' : '—';
                $ias = isset($t['ias_kt']) ? round((float) $t['ias_kt']).' kt' : '—';
                $ts = !empty($t['timestamp_utc']) ? Carbon::parse($t['timestamp_utc']) : Carbon::now('UTC');
                $entries[] = [
                    'ts' => $ts,
                    'msg' => "Touchdown #{$num}{$rwy}: {$vs} · {$g} · {$ias}",
                ];
            }
        } elseif (isset($land['touchdown_vs_fpm']) && $land['touchdown_vs_fpm'] !== null) {
            $rwy = !empty($land['runway']) ? ' (RWY '.$land['runway'].')' : '';
            $entries[] = [
                'ts' => !empty($oooi['on_utc']) ? Carbon::parse($oooi['on_utc']) : Carbon::now('UTC'),
                'msg' => 'Touchdown'.$rwy.': '.round((float) $land['touchdown_vs_fpm']).' fpm'
                    .(isset($land['touchdown_g_force']) ? ' · '.number_format((float) $land['touchdown_g_force'], 2).' G' : ''),
            ];
        }
        if (isset($land['distance_from_threshold_m'])) {
            $geomMsg = 'Landing geometry: '.$land['distance_from_threshold_m'].' m from threshold';
            if (isset($land['centerline_offset_m'])) {
                $geomMsg .= ' · '.$land['centerline_offset_m'].' m from centerline';
            }
            $entries[] = [
                'ts' => !empty($oooi['on_utc']) ? Carbon::parse($oooi['on_utc'])->addSecond() : Carbon::now('UTC'),
                'msg' => $geomMsg,
            ];
        }

        usort($entries, fn (array $a, array $b) => $a['ts']->getTimestamp() <=> $b['ts']->getTimestamp());

        foreach ($entries as $entry) {
            $this->appendAcarsLog($pirep, $entry['msg'], $entry['ts']);
        }

        $summary = $payload['summary'] ?? [];
        $standText = !empty($land['stand']) ? ' ('.$land['stand'].')' : '';
        $distText = isset($summary['distance_nm']) ? ' · '.round((float) $summary['distance_nm']).' NM' : '';
        $fuelText = isset($summary['fuel_used_kg']) ? ' · Fuel used '.round((float) $summary['fuel_used_kg']).' kg' : '';
        $fltSec = (int) ($summary['flight_time_sec'] ?? 0);
        $timeText = $fltSec > 0 ? sprintf(' · Flight %dh %02dm', intdiv($fltSec, 3600), intdiv($fltSec % 3600, 60)) : '';
        $this->appendAcarsLog(
            $pirep,
            "Flight completed{$standText}{$timeText}{$distText}{$fuelText} · Score {$score} pts",
            !empty($oooi['in_utc']) ? Carbon::parse($oooi['in_utc']) : Carbon::now('UTC')
        );
    }

    private function mapPhaseToStatus(string $phase): string
    {
        return match (strtolower($phase)) {
            'boarding' => PirepStatus::BOARDING,
            'pushback', 'taxi_out' => PirepStatus::PUSHBACK_TOW,
            'takeoff' => PirepStatus::TAKEOFF,
            'climb', 'cruise', 'descent' => PirepStatus::ENROUTE,
            'approach' => PirepStatus::APPROACH,
            'landing' => PirepStatus::LANDED,
            'taxi_in', 'shutdown' => PirepStatus::ARRIVED,
            default => PirepStatus::ENROUTE,
        };
    }
}
