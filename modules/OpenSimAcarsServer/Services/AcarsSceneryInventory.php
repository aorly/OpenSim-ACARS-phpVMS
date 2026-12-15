<?php

namespace Modules\OpenSimAcarsServer\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AcarsSceneryInventory
{
    public function read(int $ownerId, array $filters = []): array
    {
        $simulator = trim((string) ($filters['simulator'] ?? ''));
        $search = trim((string) ($filters['q'] ?? ''));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $result = ['schema' => 1, 'available' => false, 'simulator' => $simulator,
            'q' => $search, 'simulators' => [], 'scans' => [], 'airports' => [],
            'total' => 0, 'page' => $page, 'per_page' => 50, 'last_page' => 1];
        if (!Schema::hasTable('jgo_acars_pilot_scenery')) {
            return $result;
        }
        $result['available'] = true;
        $result['scans'] = Schema::hasTable('jgo_acars_pilot_scenery_scans')
            ? DB::table('jgo_acars_pilot_scenery_scans')->where('user_id', $ownerId)
                ->orderBy('simulator')->get(['simulator', 'airport_count', 'scanned_at', 'updated_at'])
                ->map(static function ($scan) {
                    $scan->stale = !$scan->updated_at || Carbon::parse($scan->updated_at, 'UTC')->lt(Carbon::now('UTC')->subDays(30));
                    return $scan;
                })->all() : [];
        $result['simulators'] = DB::table('jgo_acars_pilot_scenery')->where('user_id', $ownerId)
            ->distinct()->pluck('simulator')->merge(array_column($result['scans'], 'simulator'))
            ->unique()->sort()->values()->all();
        $query = DB::table('jgo_acars_pilot_scenery as ps')
            ->leftJoin('airports as a', 'a.icao', '=', 'ps.icao')->where('ps.user_id', $ownerId);
        if ($simulator !== '') {
            $query->where('ps.simulator', $simulator);
        }
        if ($search !== '') {
            // Literal search: %, _ and ! are not user-provided SQL wildcards.
            $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $query->where(static function ($q) use ($term) {
                $q->whereRaw("ps.icao LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("a.name LIKE ? ESCAPE '!'", [$term]);
            });
        }
        $result['total'] = $query->count();
        $result['last_page'] = max(1, (int) ceil($result['total'] / 50));
        $result['page'] = min($page, $result['last_page']);
        $result['airports'] = $query->orderBy('ps.icao')->orderBy('ps.simulator')
            ->offset(($result['page'] - 1) * 50)->limit(50)
            ->get(['ps.icao', 'ps.simulator', 'ps.tier', 'a.name as airport_name', 'a.country'])->all();
        return $result;
    }
}
