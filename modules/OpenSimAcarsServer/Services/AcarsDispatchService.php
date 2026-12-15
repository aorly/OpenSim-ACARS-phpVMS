<?php

namespace Modules\OpenSimAcarsServer\Services;

use App\Models\Bid;
use App\Models\Enums\PirepState;
use App\Models\Pirep;
use App\Models\SimBrief;
use App\Models\User;

class AcarsDispatchService
{
    public function __construct(
        private readonly AcarsAirportGeometryService $geometryService,
    ) {
    }

    public function getActiveDispatch(User $user): ?array
    {
        $bid = Bid::query()
            ->with([
                'flight.airline',
                'flight.dpt_airport',
                'flight.arr_airport',
                'flight.alt_airport',
                'aircraft.subfleet',
            ])
            ->where('user_id', $user->id)
            ->latest('updated_at')
            ->first();

        if (!$bid || !$bid->flight) {
            return null;
        }

        $flight = $bid->flight;
        $aircraft = $bid->aircraft;

        $simbrief = $this->resolveSimBrief($user, $flight->id, (string) $flight->dpt_airport_id, (string) $flight->arr_airport_id);

        $dpt = $flight->dpt_airport;
        $arr = $flight->arr_airport;

        $airlineIcao = $flight->airline->icao ?? 'JGO';
        $flightNumber = trim($airlineIcao.($flight->flight_number ?? ''));

        $sbParsed = $this->parseSimBriefOfp($simbrief, $flight->route ?? null);

        $resolvedAircraft = $aircraft ?: ($simbrief?->aircraft);
        $aircraftPayload = $resolvedAircraft ? [
            'id' => $resolvedAircraft->id,
            'icao' => $resolvedAircraft->icao,
            'registration' => $resolvedAircraft->registration,
            'name' => $resolvedAircraft->name,
        ] : $sbParsed['aircraft'];

        return [
            'bid_id' => $bid->id,
            'flight_id' => $flight->id,
            'source' => $flight->flight_type ? strtolower((string) $flight->flight_type) : 'scheduled',
            'flight_number' => $flightNumber,
            'callsign' => $sbParsed['callsign'] ?: ($flight->callsign ?: $flightNumber),
            'aircraft' => $aircraftPayload,
            'departure' => [
                'icao' => $flight->dpt_airport_id,
                'name' => $dpt->name ?? $flight->dpt_airport_id,
                'lat' => $dpt ? (float) $dpt->lat : null,
                'lon' => $dpt ? (float) $dpt->lon : null,
                'elevation_ft' => $dpt ? (int) ($dpt->elevation ?? 0) : 0,
                'runways' => $this->geometryService->getRunways((string) $flight->dpt_airport_id),
            ],
            'arrival' => [
                'icao' => $flight->arr_airport_id,
                'name' => $arr->name ?? $flight->arr_airport_id,
                'lat' => $arr ? (float) $arr->lat : null,
                'lon' => $arr ? (float) $arr->lon : null,
                'elevation_ft' => $arr ? (int) ($arr->elevation ?? 0) : 0,
                'runways' => $this->geometryService->getRunways((string) $flight->arr_airport_id),
            ],
            'alternate_icao' => $flight->alt_airport_id ?: $sbParsed['alternate_icao'],
            'simbrief' => [
                'ofp_id' => $simbrief ? (string) $simbrief->id : null,
                'route' => $sbParsed['route'] ?: ($flight->route ?? null),
                'cruise_fl' => $sbParsed['cruise_fl'] ?: ($flight->level ? (int) $flight->level : null),
                'planned_flight_time_min' => $flight->flight_time ? (int) $flight->flight_time : null,
                'departure_rwy' => $sbParsed['departure_rwy'],
                'arrival_rwy' => $sbParsed['arrival_rwy'],
                'sid' => $sbParsed['sid'],
                'star' => $sbParsed['star'],
                'v1_kt' => $sbParsed['v1_kt'],
                'vr_kt' => $sbParsed['vr_kt'],
                'v2_kt' => $sbParsed['v2_kt'],
                'waypoints' => $sbParsed['waypoints'],
                'loadsheet' => $sbParsed['loadsheet'],
                'weather' => $sbParsed['weather'],
                'ofp_text' => $sbParsed['ofp_text'],
            ],
            'site_dispatch_url' => url('/flights/bids'),
        ];
    }

    private function resolveSimBrief(User $user, string $flightId, string $dptIcao, string $arrIcao): ?SimBrief
    {
        // 1. Direct match by flight_id (pre-flight before PIREP consumes flight_id)
        $direct = SimBrief::query()
            ->with('aircraft')
            ->where('user_id', $user->id)
            ->where('flight_id', $flightId)
            ->latest('created_at')
            ->first();
        if ($direct) {
            return $direct;
        }

        // 2. Match via active IN_PROGRESS PIREP (phpVMS moves SimBrief from flight_id -> pirep_id on prefile)
        $activePirep = Pirep::query()
            ->where('user_id', $user->id)
            ->where('state', PirepState::IN_PROGRESS)
            ->latest('created_at')
            ->first();
        if ($activePirep) {
            $byPirep = SimBrief::query()
                ->with('aircraft')
                ->where('user_id', $user->id)
                ->where('pirep_id', $activePirep->id)
                ->latest('created_at')
                ->first();
            if ($byPirep) {
                return $byPirep;
            }
        }

        // 3. Fallback: latest recent SimBrief OFP for this user matching DEP -> ARR
        $recent = SimBrief::query()
            ->with('aircraft')
            ->where('user_id', $user->id)
            ->latest('created_at')
            ->limit(6)
            ->get();

        foreach ($recent as $sb) {
            $xml = $sb->xml ?? null;
            if (!$xml) {
                continue;
            }
            $orig = strtoupper(trim((string) ($xml->origin->icao_code ?? '')));
            $dest = strtoupper(trim((string) ($xml->destination->icao_code ?? '')));
            if ($orig === strtoupper($dptIcao) && $dest === strtoupper($arrIcao)) {
                return $sb;
            }
        }

        return null;
    }

    private function parseSimBriefOfp(?SimBrief $simbrief, ?string $fallbackRoute): array
    {
        $out = [
            'callsign' => null,
            'route' => $fallbackRoute,
            'cruise_fl' => null,
            'departure_rwy' => null,
            'arrival_rwy' => null,
            'alternate_icao' => null,
            'sid' => null,
            'star' => null,
            'v1_kt' => null,
            'vr_kt' => null,
            'v2_kt' => null,
            'waypoints' => [],
            'aircraft' => null,
            'loadsheet' => null,
            'weather' => null,
            'ofp_text' => null,
        ];

        if (!$simbrief) {
            return $out;
        }

        try {
            $xml = $simbrief->xml ?? null;
            if (!$xml && !empty($simbrief->ofp_xml)) {
                $xml = @simplexml_load_string((string) $simbrief->ofp_xml);
            }
            if (!$xml) {
                return $out;
            }

            $atcCs = strtoupper(trim((string) ($xml->atc->callsign ?? '')));
            if ($atcCs !== '') {
                $out['callsign'] = $atcCs;
            }

            $altn = trim((string) ($xml->alternate->icao_code ?? ''));
            if ($altn !== '') {
                $out['alternate_icao'] = $altn;
            }

            $sbIcao = trim((string) ($xml->aircraft->icaocode ?? ''));
            $sbReg = trim((string) ($xml->aircraft->reg ?? ''));
            $sbName = trim((string) ($xml->aircraft->name ?? ''));
            if ($sbIcao !== '') {
                $out['aircraft'] = [
                    'id' => $simbrief->aircraft_id ? (int) $simbrief->aircraft_id : 0,
                    'icao' => $sbIcao,
                    'registration' => $sbReg,
                    'name' => $sbName !== '' ? $sbName : $sbIcao,
                ];
            }

            $routeStr = trim((string) ($xml->general->route ?? ''));
            if ($routeStr !== '') {
                $out['route'] = $routeStr;
            }

            $initAlt = (int) ($xml->general->initial_altitude ?? 0);
            if ($initAlt > 0) {
                $out['cruise_fl'] = (int) round($initAlt / 100);
            }

            $dptRwy = trim((string) ($xml->origin->plan_rwy ?? ''));
            $arrRwy = trim((string) ($xml->destination->plan_rwy ?? ''));
            $out['departure_rwy'] = $dptRwy !== '' ? $dptRwy : null;
            $out['arrival_rwy'] = $arrRwy !== '' ? $arrRwy : null;

            $units = strtolower(trim((string) ($xml->params->units ?? 'kgs')));
            $intOrNull = static fn ($v): ?int => is_numeric((string) $v) && (string) $v !== '' ? (int) round((float) $v) : null;
            $estOutTs = $intOrNull($xml->times->sched_out ?? $xml->times->est_out ?? null);
            $estInTs = $intOrNull($xml->times->sched_in ?? $xml->times->est_in ?? null);
            $eteSec = $intOrNull($xml->times->est_time_enroute ?? null);

            $out['loadsheet'] = [
                'units' => $units === 'lbs' ? 'lbs' : 'kg',
                'pax_count' => $intOrNull($xml->weights->pax_count ?? null),
                'cargo' => $intOrNull($xml->weights->cargo ?? null),
                'payload' => $intOrNull($xml->weights->payload ?? null),
                'est_zfw' => $intOrNull($xml->weights->est_zfw ?? null),
                'est_tow' => $intOrNull($xml->weights->est_tow ?? null),
                'est_ldw' => $intOrNull($xml->weights->est_ldw ?? null),
                'fuel_block' => $intOrNull($xml->fuel->plan_ramp ?? null),
                'fuel_trip' => $intOrNull($xml->fuel->enroute_burn ?? null),
                'fuel_taxi' => $intOrNull($xml->fuel->taxi ?? null),
                'fuel_reserve' => $intOrNull($xml->fuel->reserve ?? null),
                'fuel_alternate' => $intOrNull($xml->fuel->alternate_burn ?? null),
                'fuel_extra' => $intOrNull($xml->fuel->extra ?? null),
                'fuel_takeoff' => $intOrNull($xml->fuel->plan_takeoff ?? null),
                'fuel_landing' => $intOrNull($xml->fuel->plan_landing ?? null),
                'cost_index' => trim((string) ($xml->general->costindex ?? '')) ?: null,
                'air_distance_nm' => $intOrNull($xml->general->air_distance ?? $xml->general->route_distance ?? null),
                'avg_wind_dir' => $intOrNull($xml->general->avg_wind_dir ?? null),
                'avg_wind_spd' => $intOrNull($xml->general->avg_wind_spd ?? null),
                'avg_temp_dev_c' => $intOrNull($xml->general->avg_temp_dev ?? null),
                'std_utc' => $estOutTs ? gmdate('H:i', $estOutTs) : null,
                'sta_utc' => $estInTs ? gmdate('H:i', $estInTs) : null,
                'ete_min' => $eteSec ? (int) round($eteSec / 60) : null,
            ];

            $out['weather'] = [
                'orig_metar' => trim((string) ($xml->weather->orig_metar ?? '')) ?: null,
                'orig_taf' => trim((string) ($xml->weather->orig_taf ?? '')) ?: null,
                'dest_metar' => trim((string) ($xml->weather->dest_metar ?? '')) ?: null,
                'dest_taf' => trim((string) ($xml->weather->dest_taf ?? '')) ?: null,
                'altn_metar' => trim((string) ($xml->weather->altn_metar ?? '')) ?: null,
                'altn_taf' => trim((string) ($xml->weather->altn_taf ?? '')) ?: null,
            ];

            if (class_exists(\App\Services\SavedBriefingPresentation::class)) {
                $out['ofp_text'] = app(\App\Services\SavedBriefingPresentation::class)->document($xml);
            } else {
                $rawHtml = (string) ($xml->text->plan_html ?? '');
                if (trim($rawHtml) !== '') {
                    $clean = preg_replace('~<br\s*/?>|</(?:p|div|tr|pre|h[1-6])\s*>~i', "\n", $rawHtml);
                    $out['ofp_text'] = trim(html_entity_decode(strip_tags((string) $clean), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                }
            }

            // Optional SimBrief TLR takeoff V-speeds (when Runway Analysis is enabled on OFP)
            $tlrRwy = $xml->tlr->takeoff->conditions ?? $xml->tlr->takeoff->runway[0] ?? null;
            if ($tlrRwy) {
                $v1 = (int) ($tlrRwy->speeds_v1 ?? 0);
                $vr = (int) ($tlrRwy->speeds_vr ?? 0);
                $v2 = (int) ($tlrRwy->speeds_v2 ?? 0);
                if ($v1 > 0) $out['v1_kt'] = $v1;
                if ($vr > 0) $out['vr_kt'] = $vr;
                if ($v2 > 0) $out['v2_kt'] = $v2;
            }

            $sid = trim((string) ($xml->general->sid_ident ?? ''));
            $star = trim((string) ($xml->general->star_ident ?? ''));

            $waypoints = [];
            if (isset($xml->navlog->fix)) {
                foreach ($xml->navlog->fix as $fix) {
                    $ident = trim((string) ($fix->ident ?? ''));
                    $lat = (float) ($fix->pos_lat ?? 0);
                    $lon = (float) ($fix->pos_long ?? 0);
                    $via = trim((string) ($fix->via_airway ?? ''));
                    $isSidStar = (string) ($fix->is_sid_star ?? '0');

                    if ($ident === '' || ($lat == 0.0 && $lon == 0.0)) {
                        continue;
                    }

                    if ($isSidStar === '1' && $via !== '' && $via !== 'DCT') {
                        $stage = strtoupper(trim((string) ($fix->stage ?? '')));
                        if ($sid === '' && $stage === 'CLB') {
                            $sid = $via;
                        } elseif ($stage === 'DSC') {
                            $star = $via;
                        }
                    }

                    $waypoints[] = [
                        'ident' => $ident,
                        'lat' => round($lat, 5),
                        'lon' => round($lon, 5),
                        'via' => $via !== '' ? $via : null,
                        'is_sid_star' => $isSidStar === '1',
                        'altitude_ft' => $intOrNull($fix->altitude_feet ?? null),
                        'mora_ft' => $intOrNull($fix->mora ?? null),
                        'dist_nm' => is_numeric((string) ($fix->distance ?? '')) ? round((float) $fix->distance, 1) : null,
                        'wind_dir' => $intOrNull($fix->wind_dir ?? null),
                        'wind_spd' => $intOrNull($fix->wind_spd ?? null),
                        'oat_c' => $intOrNull($fix->oat ?? null),
                    ];
                }
            }

            $out['sid'] = $sid !== '' ? $sid : null;
            $out['star'] = $star !== '' ? $star : null;
            $out['waypoints'] = $waypoints;
        } catch (\Throwable $e) {
            // fail gracefully if OFP XML is unavailable
        }

        return $out;
    }
}
