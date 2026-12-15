<?php

namespace Modules\OpenSimAcarsServer\Services;

use App\Models\Airport;
use Illuminate\Support\Facades\Storage;

class AcarsAiracPackService
{
    public function getManifest(): array
    {
        $cycle = $this->resolveActiveCycle();
        $disk = Storage::disk('local');
        $relPath = $this->packRelativePath($cycle);

        if (!$disk->exists($relPath)) {
            $this->buildPack($cycle);
        }

        $exists = $disk->exists($relPath);
        $sha = $exists ? 'sha256:'.hash('sha256', $disk->get($relPath)) : config('jetsgoacars.airac.pack_sha256');
        $size = $exists ? $disk->size($relPath) : (int) config('jetsgoacars.airac.pack_size_bytes', 0);

        return [
            'cycle' => $cycle,
            'source' => $this->isAiracManagerAvailable() ? 'airac_manager' : 'phpvms_airports',
            'pack_url' => config('jetsgoacars.airac.pack_url') ?: url('/api/v1/acars/airac/pack'),
            'pack_sha256' => $sha,
            'pack_size_bytes' => $size,
        ];
    }

    public function getPackContents(): array
    {
        $cycle = $this->resolveActiveCycle();
        $disk = Storage::disk('local');
        $relPath = $this->packRelativePath($cycle);

        if (!$disk->exists($relPath)) {
            $this->buildPack($cycle);
        }

        $bytes = $disk->get($relPath);

        return [
            'cycle' => $cycle,
            'bytes' => $bytes,
            'sha256' => 'sha256:'.hash('sha256', $bytes),
            'filename' => "airac-{$cycle}.pack.gz",
        ];
    }

    public function buildPack(string $cycle): void
    {
        $airports = $this->loadAirportsFromAiracOrFallback();

        $payload = [
            'cycle' => $cycle,
            'generated_at' => gmdate('c'),
            'source' => $this->isAiracManagerAvailable() ? 'airac_manager' : 'phpvms_airports',
            'airports' => $airports,
        ];

        $gz = gzencode(json_encode($payload, JSON_UNESCAPED_SLASHES), 6);
        Storage::disk('local')->put($this->packRelativePath($cycle), $gz);
    }

    private function resolveActiveCycle(): string
    {
        if ($this->isAiracManagerAvailable()) {
            try {
                $pdo = \Modules\AiracManager\Services\AiracDataService::getConnection();
                if ($pdo) {
                    $row = $pdo->query("SELECT value FROM metadata WHERE key IN ('airac_cycle','cycle') LIMIT 1")->fetch();
                    if (!empty($row['value'])) {
                        return (string) $row['value'];
                    }
                }
            } catch (\Throwable $e) {
                // fall back to configured default cycle
            }
        }

        return (string) config('jetsgoacars.airac.default_cycle', '2612');
    }

    private function loadAirportsFromAiracOrFallback(): array
    {
        $rows = Airport::query()
            ->select(['icao', 'name', 'lat', 'lon', 'elevation'])
            ->whereNotNull('lat')
            ->whereNotNull('lon')
            ->orderBy('icao')
            ->get();

        $result = [];
        foreach ($rows as $ap) {
            $result[] = [
                'icao' => strtoupper((string) $ap->icao),
                'name' => (string) $ap->name,
                'lat' => round((float) $ap->lat, 5),
                'lon' => round((float) $ap->lon, 5),
                'elev_ft' => (int) ($ap->elevation ?? 0),
            ];
        }

        return $result;
    }

    private function isAiracManagerAvailable(): bool
    {
        return class_exists(\Modules\AiracManager\Services\AiracDataService::class)
            && \Modules\AiracManager\Services\AiracDataService::isConnected();
    }

    private function packRelativePath(string $cycle): string
    {
        $safe = preg_replace('/[^A-Za-z0-9_-]/', '', $cycle) ?: 'default';

        return "acars-airac/airac-{$safe}.pack.gz";
    }
}
