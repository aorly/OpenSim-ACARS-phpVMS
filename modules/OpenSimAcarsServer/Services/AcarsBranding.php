<?php

namespace Modules\OpenSimAcarsServer\Services;

use Illuminate\Support\Facades\File;

final class AcarsBranding
{
    private function path(): string
    {
        return storage_path('app/jetsgo-acars/branding.json');
    }

    public function read(): array
    {
        $path = $this->path();

        return File::exists($path) ? (json_decode(File::get($path), true) ?: []) : [];
    }

    public function save(array $settings): void
    {
        $path = $this->path();
        File::ensureDirectoryExists(dirname($path));
        File::replace($path, json_encode($settings, JSON_THROW_ON_ERROR));
    }
}
