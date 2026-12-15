<?php

namespace Modules\OpenSimAcarsServer\Services;

use Modules\AiracManager\Services\AiracGroundLayoutService;

class AcarsAirportGeometryService
{
    public function findNearestStand(string $icao, float $lat, float $lon, float $maxMeters = 120.0): ?array
    {
        if (!class_exists(AiracGroundLayoutService::class)) {
            return null;
        }

        $layout = app(AiracGroundLayoutService::class)->read($icao);
        $stands = $layout['layers']['stands'] ?? [];
        if (empty($stands)) {
            return null;
        }

        $best = null;
        $bestDist = $maxMeters;

        foreach ($stands as $feat) {
            $coords = $feat['geometry']['coordinates'] ?? null;
            if (!is_array($coords) || count($coords) < 2) {
                continue;
            }
            $sLon = (float) $coords[0];
            $sLat = (float) $coords[1];
            $dist = self::haversineMeters($lat, $lon, $sLat, $sLon);
            if ($dist <= $bestDist) {
                $bestDist = $dist;
                $rawName = trim((string) ($feat['properties']['name'] ?? 'Stand'));
                $cleanName = preg_replace('/^G\s+(\d+)/i', 'Stand $1', $rawName) ?: $rawName;
                $best = [
                    'icao' => strtoupper($icao),
                    'name' => $cleanName,
                    'distance_m' => round($dist, 1),
                    'lat' => $sLat,
                    'lon' => $sLon,
                    'source' => $layout['source']['provider'] ?? 'AiracManager',
                ];
            }
        }

        return $best;
    }

    public function getRunways(string $icao): array
    {
        if (!class_exists(AiracGroundLayoutService::class)) {
            return [];
        }

        $layout = app(AiracGroundLayoutService::class)->read($icao);
        $features = $layout['layers']['runways'] ?? [];
        $ends = [];

        foreach ($features as $feat) {
            $coords = $feat['geometry']['coordinates'] ?? null;
            if (!is_array($coords) || count($coords) < 2) {
                continue;
            }
            $name = (string) ($feat['properties']['name'] ?? '');
            $parts = array_map('trim', explode('/', $name));
            $p1 = $coords[0];
            $p2 = $coords[1];

            if (!empty($parts[0])) {
                $ends[] = [
                    'ident' => $parts[0],
                    'lat' => (float) $p1[1],
                    'lon' => (float) $p1[0],
                    'end_lat' => (float) $p2[1],
                    'end_lon' => (float) $p2[0],
                ];
            }
            if (!empty($parts[1])) {
                $ends[] = [
                    'ident' => $parts[1],
                    'lat' => (float) $p2[1],
                    'lon' => (float) $p2[0],
                    'end_lat' => (float) $p1[1],
                    'end_lon' => (float) $p1[0],
                ];
            }
        }

        return $ends;
    }

    public static function haversineMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $r = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return 2 * $r * asin(sqrt($a));
    }
}
