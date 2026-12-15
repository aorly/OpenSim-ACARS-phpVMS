<?php

namespace Modules\OpenSimAcarsServer\Services;

use App\Models\Pirep;
use App\Models\Enums\PirepState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\OpenSimAcarsServer\Models\AcarsFlightTelemetry;
use RuntimeException;

class AcarsDiagnostics
{
    public function __construct(private readonly AcarsManagementStore $store) {}

    public function observe(\Illuminate\Http\Request $request, int $status): void
    {
        if (!$request->user()) {
            return;
        }
        try {
            $userId = (int) $request->user()->id;
            $key = 'client-'.$userId;
            $previous = $this->store->read($key);
            if (time() - ($previous['seen_epoch'] ?? 0) >= 60) {
                $version = $request->header('X-ACARS-Version');
                $this->store->write($key, [
                    'user_id' => $userId, 'seen_epoch' => time(), 'last_seen' => gmdate(DATE_ATOM),
                    'version' => is_string($version) && preg_match('/^[0-9A-Za-z.+_-]{1,48}$/D', $version) ? $version : ($previous['version'] ?? 'Not reported'),
                ]);
            }
            if ($request->routeIs('jetsgoacars.api.flights.finish')) {
                $id = (string) $request->route('pirep_id');
                $name = 'submission-'.hash('sha256', $userId.':'.$id);
                $this->store->write($name, [
                    'pirep_id' => mb_substr($id, 0, 36), 'user_id' => $userId,
                    'http_status' => $status, 'last_attempt' => gmdate(DATE_ATOM),
                    'resolved' => $status >= 200 && $status < 300,
                    'cause' => match (true) {
                        $status >= 200 && $status < 300 => 'Submission accepted',
                        $status === 422 => 'Recording or flight-state validation failed',
                        $status === 413 => 'Recording exceeds the upload limit',
                        $status === 404 => 'Report unavailable for this pilot',
                        $status >= 500 => 'Server could not complete the submission',
                        default => 'Submission was not accepted',
                    },
                ]);
            }
        } catch (\Throwable $exception) {
            Log::warning('ACARS diagnostic receipt could not be saved.');
        }
    }

    public function activeFlights(): int
    {
        return Pirep::query()->where('source_name', 'JGO ACARS')
            ->whereIn('state', [PirepState::IN_PROGRESS, PirepState::PAUSED])->count();
    }

    public function overview(): array
    {
        $clients = $this->recent('client-');
        $submissions = $this->recent('submission-');
        return [
            'active' => $this->activeFlights(),
            'clients' => $clients,
            'submissions' => $submissions,
            'tables' => collect(['jgo_acars_rules','jgo_acars_flight_telemetry','jgo_acars_pilot_scenery','jgo_acars_navigraph_tokens'])
                ->mapWithKeys(fn ($name) => [$name => Schema::hasTable($name)])->all(),
            'storage_writable' => is_writable($this->store->directory()),
        ];
    }

    private function recent(string $prefix): array
    {
        $files = glob($this->store->directory().'/'.$prefix.'*.json') ?: [];
        usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));
        return array_map(fn ($path) => $this->store->read(basename($path, '.json')), array_slice($files, 0, 30));
    }

    public function recordings()
    {
        if (!Schema::hasTable('jgo_acars_flight_telemetry')) {
            return null;
        }
        return DB::table('jgo_acars_flight_telemetry as t')->leftJoin('pireps as p', 'p.id', '=', 't.pirep_id')
            ->select('t.pirep_id','t.user_id','t.trace_path','t.updated_at','p.state','p.flight_number','p.dpt_airport_id','p.arr_airport_id')
            ->orderByDesc('t.updated_at')->paginate(20, ['*'], 'recordings_page')
            ->fragment('recordings');
    }

    public function inspect(string $id): array
    {
        $row = AcarsFlightTelemetry::where('pirep_id', $id)->firstOrFail();
        if (!$row->trace_path) {
            return ['status' => 'No detailed recording received', 'segments' => [], 'quality' => []];
        }
        $prefix = trim(config('jetsgoacars.traces.directory', 'acars-traces'), '/').'/';
        $path = $row->trace_path;
        if (!str_starts_with($path, $prefix) || str_contains($path, '..') || str_contains($path, '\\')) {
            throw new RuntimeException('Invalid recording location.');
        }
        $disk = Storage::disk(config('jetsgoacars.traces.disk', 'local'));
        if (!$disk->exists($path)) {
            return ['status' => 'Recording file is missing from storage', 'segments' => [], 'quality' => []];
        }
        if ($disk->size($path) > 16 * 1024 * 1024) {
            throw new RuntimeException('Recording is too large for the diagnostic viewer.');
        }
        $json = @gzdecode($disk->get($path), 32 * 1024 * 1024);
        if ($json === false) {
            throw new RuntimeException('Recording could not be decompressed.');
        }
        $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        $segments = [];
        foreach (['departure','approach_landing','whole_flight'] as $name) {
            $segments[$name] = count($data[$name]['samples'] ?? []);
        }
        return [
            'status' => 'Recording readable', 'segments' => $segments,
            'quality' => is_array($data['quality'] ?? null) ? $data['quality'] : [],
            'columns' => $data['columns'] ?? [],
            'schema' => $data['recording_schema'] ?? 1,
        ];
    }
}
