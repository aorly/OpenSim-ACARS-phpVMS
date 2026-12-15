<?php

namespace Modules\OpenSimAcarsServer\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class AcarsUpdateService
{
    public const REPOSITORY = 'aorly/OpenSim-ACARS-phpVMS';

    public function __construct(private readonly AcarsManagementStore $store, private readonly AcarsDiagnostics $diagnostics) {}

    public function version(): string
    {
        return json_decode(File::get(base_path(AcarsRelease::MODULE.'module.json')), true)['version'] ?? 'Unversioned';
    }

    public function status(): array
    {
        return [
            'installed' => $this->version(), 'check' => $this->store->read('release-check'),
            'installation' => $this->store->read('installation'), 'history' => $this->store->history(),
            'requirements' => [
                'OpenSSL' => function_exists('openssl_verify'),
                'ZIP' => class_exists(\ZipArchive::class),
                'Writable module directory' => is_writable(base_path(AcarsRelease::MODULE)),
                'Writable CSS directory' => is_writable(public_path('jetsgo/css')),
                'Writable JavaScript directory' => is_writable(public_path('jetsgo/js')),
                'Trusted release key' => is_file(base_path(AcarsRelease::MODULE.'Config/update-public.pub')),
                'Signed installation baseline' => is_file(base_path(AcarsRelease::MODULE.'release.json')),
                'phpVMS 7 / Laravel 10' => $this->compatibleHost(),
            ],
        ];
    }

    private function compatibleHost(): bool
    {
        $path = base_path('version.json');
        $version = is_file($path) ? (json_decode(File::get($path), true)['version'] ?? '') : '';
        return str_starts_with($version, '7.') && str_starts_with(\Illuminate\Foundation\Application::VERSION, '10.');
    }

    public function check(bool $force = false): array
    {
        $cached = $this->store->read('release-check');
        if (!$force && time() - ($cached['checked_epoch'] ?? 0) < 21600) {
            return $cached;
        }
        $result = ['checked_epoch' => time(), 'checked_at' => gmdate(DATE_ATOM)];
        try {
            $response = Http::acceptJson()->withHeaders(['User-Agent' => 'OpenSim-ACARS-phpVMS'])
                ->connectTimeout(5)->timeout(15)->get('https://api.github.com/repos/'.self::REPOSITORY.'/releases/latest');
            if ($response->status() === 404) {
                $result['message'] = 'No stable release has been published yet.';
            } else {
                $release = $response->throw()->json();
                $tag = $release['tag_name'] ?? '';
                if (!preg_match('/^v(\d+\.\d+\.\d+)$/D', $tag, $match) || $release['prerelease'] || $release['draft']) {
                    throw new RuntimeException('Unsupported release.');
                }
                $assets = array_column($release['assets'], 'browser_download_url', 'name');
                $base = 'https://github.com/'.self::REPOSITORY.'/releases/download/'.$tag.'/';
                foreach (['acars-module.zip','acars-release.json'] as $asset) {
                    if (($assets[$asset] ?? '') !== $base.$asset) {
                        throw new RuntimeException('Release assets are incomplete.');
                    }
                }
                $result += [
                    'version' => $match[1], 'tag' => $tag, 'published_at' => $release['published_at'],
                    'notes' => mb_substr((string) ($release['body'] ?? ''), 0, 12000),
                    'message' => version_compare($match[1], $this->version(), '>') ? 'Update available' : 'No newer stable release available',
                ];
            }
        } catch (\Throwable $exception) {
            $result['error'] = 'GitHub could not provide a complete stable release. Retry the check later.';
        }
        $this->store->write('release-check', $result);
        return $result;
    }

    private function download(string $url, int $limit): string
    {
        $response = Http::connectTimeout(5)->timeout(40)->withOptions([
            'on_headers' => function ($response) use ($limit) {
                if ((int) $response->getHeaderLine('Content-Length') > $limit) {
                    throw new RuntimeException('Release download exceeds its limit.');
                }
            },
            'progress' => function ($total, $downloaded) use ($limit) {
                if ($downloaded > $limit) {
                    throw new RuntimeException('Release download exceeds its limit.');
                }
            },
        ])->get($url)->throw();
        $body = $response->body();
        if (strlen($body) > $limit) {
            throw new RuntimeException('Release download exceeds its limit.');
        }
        return $body;
    }

    private function target(string $relative): string
    {
        if (!AcarsRelease::allowed($relative) && $relative !== AcarsRelease::MODULE.'release.json') {
            throw new RuntimeException('Unsupported installation path.');
        }
        $cursor = base_path();
        foreach (explode('/', $relative) as $part) {
            $cursor .= DIRECTORY_SEPARATOR.$part;
            if (is_link($cursor)) {
                throw new RuntimeException('Symlinked module installations require a manual update.');
            }
        }
        return $cursor;
    }

    public function install(string $expectedVersion, int $actor): void
    {
        $lock = $this->store->lock();
        try {
            $prior = $this->store->read('installation');
            if (in_array($prior['status'] ?? '', ['installing','recovery_required'], true)) {
                throw new RuntimeException('Recover the interrupted installation before updating.');
            }
            $this->requireIdle();
            $state = $this->status();
            if (in_array(false, $state['requirements'], true)) {
                throw new RuntimeException('Resolve the hosting requirements shown below first.');
            }
            $release = $this->check(true);
            if (($release['version'] ?? '') !== $expectedVersion || !version_compare($expectedVersion, $this->version(), '>')) {
                throw new RuntimeException('The available release changed. Refresh and review it again.');
            }
            $base = 'https://github.com/'.self::REPOSITORY.'/releases/download/v'.$expectedVersion.'/';
            $envelope = $this->download($base.'acars-release.json', 256 * 1024);
            $publicKey = File::get(base_path(AcarsRelease::MODULE.'Config/update-public.pub'));
            $manifest = AcarsRelease::manifest($envelope, $publicKey);
            $baseline = AcarsRelease::manifest(File::get(base_path(AcarsRelease::MODULE.'release.json')), $publicKey);
            if ($manifest['version'] !== $expectedVersion || version_compare(PHP_VERSION, $manifest['min_php'], '<')) {
                throw new RuntimeException('This release is incompatible with the installed PHP version.');
            }
            if ($baseline['version'] !== $this->version()) {
                throw new RuntimeException('Installed files have an inconsistent version. A manual repair is required.');
            }
            $this->compatibleFiles($baseline, $manifest);
            $stage = $this->store->directory().'/package.zip';
            AcarsManagementStore::replace($stage, $this->download($base.'acars-module.zip', 10 * 1024 * 1024));
            $files = AcarsRelease::files($stage, $manifest);
            foreach ($files as $name => $contents) {
                if (str_ends_with($name, '.php')) {
                    $php = str_ends_with($name, '.blade.php') ? app('blade.compiler')->compileString($contents) : $contents;
                    token_get_all($php, TOKEN_PARSE);
                }
            }
            $files[AcarsRelease::MODULE.'release.json'] = $envelope;
            $this->requireIdle();
            $receipt = [
                'id' => gmdate('YmdHis').'-'.bin2hex(random_bytes(6)),
                'from' => $this->version(), 'to' => $expectedVersion, 'actor' => $actor,
                'started_at' => gmdate(DATE_ATOM), 'status' => 'installing', 'files' => [],
            ];
            foreach ($files as $name => $contents) {
                $target = $this->target($name);
                $before = is_file($target) ? File::get($target) : null;
                if ($before !== null) {
                    AcarsManagementStore::replace($this->store->directory().'/backups/'.$receipt['id'].'/'.$name, $before);
                }
                $receipt['files'][$name] = ['before' => $before === null ? null : hash('sha256', $before), 'after' => hash('sha256', $contents)];
            }
            $this->store->write('installation', $receipt);
            try {
                foreach ($files as $name => $contents) {
                    AcarsManagementStore::replace($this->target($name), $contents);
                }
                $this->clearCaches();
                $receipt['status'] = 'installed';
                $receipt['finished_at'] = gmdate(DATE_ATOM);
                $this->store->write('installation', $receipt);
                $this->store->write('history-'.$receipt['id'], $receipt);
            } catch (\Throwable $exception) {
                $this->restore($receipt, $actor);
                throw new RuntimeException('Installation failed and the previous files were restored.');
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function compatibleFiles(array $baseline, array $manifest): void
    {
        $migrationPrefix = AcarsRelease::MODULE.'Database/Migrations/';
        $migrations = fn ($files) => array_filter($files, fn ($name) => str_starts_with($name, $migrationPrefix), ARRAY_FILTER_USE_KEY);
        if ($migrations($baseline['files']) !== $migrations($manifest['files'])) {
            throw new RuntimeException('Database changes require a manual upgrade with a database backup.');
        }
        foreach ($baseline['files'] as $name => $hash) {
            $target = $this->target($name);
            if (!is_file($target) || !hash_equals($hash, hash_file('sha256', $target))) {
                throw new RuntimeException('Local module changes were detected. Review them before upgrading.');
            }
            if (!isset($manifest['files'][$name])) {
                throw new RuntimeException('This release removes files and requires a manual upgrade.');
            }
        }
        foreach ($manifest['files'] as $name => $hash) {
            $target = $this->target($name);
            if (!isset($baseline['files'][$name]) && file_exists($target)) {
                throw new RuntimeException('A new release file conflicts with a local file.');
            }
            $parent = dirname($target);
            while (!is_dir($parent)) {
                $parent = dirname($parent);
            }
            if (!is_writable($parent)) {
                throw new RuntimeException('An installation directory is not writable.');
            }
        }
        $keyPath = AcarsRelease::MODULE.'Config/update-public.pub';
        if ($baseline['files'][$keyPath] !== $manifest['files'][$keyPath]) {
            throw new RuntimeException('Release-signing key changes require a manual upgrade.');
        }
    }

    private function requireIdle(): void
    {
        if ($this->diagnostics->activeFlights() > 0) {
            throw new RuntimeException('Finish or cancel active and paused ACARS flights before updating.');
        }
    }

    private function clearCaches(): void
    {
        foreach (['view:clear','route:clear','config:clear'] as $command) {
            if (Artisan::call($command) !== 0) {
                throw new RuntimeException('Laravel cache refresh failed.');
            }
        }
    }

    public function rollback(int $actor): void
    {
        $lock = $this->store->lock();
        try {
            $this->requireIdle();
            $receipt = $this->store->read('installation');
            if (!in_array($receipt['status'] ?? '', ['installed','installing','recovery_required'], true)) {
                throw new RuntimeException('There is no installation to restore.');
            }
            $this->restore($receipt, $actor);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function restore(array $receipt, int $actor): void
    {
        if (!preg_match('/^\d{14}-[a-f0-9]{12}$/D', $receipt['id'] ?? '')) {
            throw new RuntimeException('Recovery record is invalid.');
        }
        $receipt['status'] = 'recovery_required';
        $this->store->write('installation', $receipt);
        // Verify every backup before changing any installed file.
        foreach ($receipt['files'] as $name => $hashes) {
            $target = $this->target($name);
            $current = is_file($target) ? hash_file('sha256', $target) : null;
            if ($current !== $hashes['before'] && $current !== $hashes['after']) {
                throw new RuntimeException('Recovery stopped because installed files were modified.');
            }
            if ($hashes['before'] !== null) {
                $backup = $this->store->directory().'/backups/'.$receipt['id'].'/'.$name;
                if (!is_file($backup) || !hash_equals($hashes['before'], hash_file('sha256', $backup))) {
                    throw new RuntimeException('Recovery backup is missing or damaged.');
                }
            }
        }
        foreach (array_reverse($receipt['files'], true) as $name => $hashes) {
            $target = $this->target($name);
            if ($hashes['before'] === null) {
                if (is_file($target) && !unlink($target)) {
                    throw new RuntimeException('Unable to remove a newly installed module file.');
                }
            } else {
                AcarsManagementStore::replace($target, File::get($this->store->directory().'/backups/'.$receipt['id'].'/'.$name));
            }
        }
        $this->clearCaches();
        $receipt['status'] = 'restored';
        $receipt['restored_at'] = gmdate(DATE_ATOM);
        $receipt['restored_by'] = $actor;
        $this->store->write('installation', $receipt);
        $this->store->write('history-'.$receipt['id'], $receipt);
    }
}
