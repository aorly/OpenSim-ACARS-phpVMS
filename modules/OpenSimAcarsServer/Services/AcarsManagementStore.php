<?php

namespace Modules\OpenSimAcarsServer\Services;

use Illuminate\Support\Facades\File;
use RuntimeException;

final class AcarsManagementStore
{
    public function directory(): string
    {
        $path = storage_path('app/jetsgo-acars/management');
        File::ensureDirectoryExists($path);
        return $path;
    }

    public function read(string $name): array
    {
        $path = $this->directory().'/'.$name.'.json';
        if (!is_file($path)) {
            return [];
        }
        return json_decode(File::get($path), true, 64, JSON_THROW_ON_ERROR);
    }

    public function write(string $name, array $value): void
    {
        self::replace($this->directory().'/'.$name.'.json', json_encode($value, JSON_THROW_ON_ERROR));
    }

    public static function replace(string $path, string $contents): void
    {
        File::ensureDirectoryExists(dirname($path));
        File::replace($path, $contents);
        clearstatcache(true, $path);
        if (!is_file($path) || !hash_equals(hash('sha256', $contents), hash_file('sha256', $path))) {
            throw new RuntimeException('Unable to verify a saved module file.');
        }
        if (function_exists('opcache_invalidate') && str_ends_with($path, '.php')) {
            opcache_invalidate($path, true);
        }
    }

    public function lock(bool $exclusive = true)
    {
        $handle = fopen($this->directory().'/installation.lock', 'c');
        if (!$handle || !flock($handle, ($exclusive ? LOCK_EX : LOCK_SH) | LOCK_NB)) {
            if ($handle) {
                fclose($handle);
            }
            throw new RuntimeException('ACARS is busy. Please retry shortly.');
        }
        return $handle;
    }

    public function history(): array
    {
        $history = [];
        foreach (array_slice(array_reverse(glob($this->directory().'/history-*.json') ?: []), 0, 20) as $path) {
            $history[] = json_decode(File::get($path), true, 64, JSON_THROW_ON_ERROR);
        }
        return $history;
    }
}
