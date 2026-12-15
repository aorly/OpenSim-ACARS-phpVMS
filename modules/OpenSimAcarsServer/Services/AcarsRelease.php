<?php

namespace Modules\OpenSimAcarsServer\Services;

use RuntimeException;
use ZipArchive;

final class AcarsRelease
{
    public const MODULE = 'modules/OpenSimAcarsServer/';
    public const PUBLIC_FILES = ['public/jetsgo/css/acars-rule-manager.css', 'public/jetsgo/js/acars-rule-manager.js'];

    public static function allowed(string $path): bool
    {
        return in_array($path, self::PUBLIC_FILES, true)
            || (preg_match('~^modules/OpenSimAcarsServer/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+(?:\.blade)?\.(?:php|json|pub)$~D', $path)
                && $path !== self::MODULE.'release.json');
    }

    public static function manifest(string $envelope, string $publicKey): array
    {
        $outer = json_decode($envelope, true, 64, JSON_THROW_ON_ERROR);
        $message = base64_decode($outer['manifest'] ?? '', true);
        $signature = base64_decode($outer['signature'] ?? '', true);
        if (!$message || !$signature || openssl_verify($message, $signature, $publicKey, OPENSSL_ALGO_SHA256) !== 1) {
            throw new RuntimeException('Release signature is invalid.');
        }
        $data = json_decode($message, true, 64, JSON_THROW_ON_ERROR);
        if (($data['schema'] ?? null) !== 1 || !preg_match('/^\d+\.\d+\.\d+$/D', $data['version'] ?? '')
            || !preg_match('/^\d+\.\d+\.\d+$/D', $data['min_php'] ?? '')
            || ($data['phpvms_major'] ?? null) !== 7
            || ($data['laravel_major'] ?? null) !== 10
            || ($data['database_changes'] ?? null) !== false
            || !preg_match('/^[a-f0-9]{64}$/D', $data['zip_sha256'] ?? '')
            || !is_array($data['files'] ?? null) || count($data['files']) < 3 || count($data['files']) > 300) {
            throw new RuntimeException('Release requires a manual installation or has an invalid manifest.');
        }
        foreach ($data['files'] as $name => $hash) {
            if (!self::allowed($name) || !is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)) {
                throw new RuntimeException('Release contains an unsupported file.');
            }
        }
        foreach (['module.json','Providers/OpenSimAcarsServerServiceProvider.php','Config/update-public.pub'] as $name) {
            if (!isset($data['files'][self::MODULE.$name])) {
                throw new RuntimeException('Release is missing required module files.');
            }
        }
        return $data;
    }

    public static function files(string $archive, array $manifest): array
    {
        if (!hash_equals($manifest['zip_sha256'], hash_file('sha256', $archive))) {
            throw new RuntimeException('Downloaded package checksum does not match the signed release.');
        }
        $zip = new ZipArchive;
        if ($zip->open($archive) !== true) {
            throw new RuntimeException('Release archive cannot be opened.');
        }
        try {
            if ($zip->numFiles !== count($manifest['files'])) {
                throw new RuntimeException('Archive and manifest contain different files.');
            }
            $files = [];
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                $name = $entry['name'];
                $total += $entry['size'];
                $zip->getExternalAttributesIndex($i, $os, $attributes);
                if (!isset($manifest['files'][$name]) || isset($files[$name]) || !self::allowed($name)
                    || $entry['size'] > 2 * 1024 * 1024 || $total > 20 * 1024 * 1024
                    || (($attributes >> 16) & 0170000) === 0120000) {
                    throw new RuntimeException('Archive contains invalid entries.');
                }
                $contents = $zip->getFromIndex($i);
                if ($contents === false || !hash_equals($manifest['files'][$name], hash('sha256', $contents))) {
                    throw new RuntimeException('Archive file failed verification.');
                }
                $files[$name] = $contents;
            }
            $module = json_decode($files[self::MODULE.'module.json'], true, 64, JSON_THROW_ON_ERROR);
            if (($module['name'] ?? '') !== 'OpenSimAcarsServer' || ($module['version'] ?? '') !== $manifest['version']) {
                throw new RuntimeException('Module version does not match the signed release.');
            }
            return $files;
        } finally {
            $zip->close();
        }
    }
}
