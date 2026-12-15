<?php

// Emergency recovery when the Laravel application cannot boot. Invoke from a terminal.
if (PHP_SAPI !== 'cli' || empty($argv[1])) {
    fwrite(STDERR, "Usage: php recover-update.php /absolute/path/to/phpvms\n");
    exit(1);
}
$root = realpath($argv[1]);
if (!$root || !is_file($root.'/artisan')) {
    throw new RuntimeException('Choose the phpVMS application root.');
}
require __DIR__.'/../modules/OpenSimAcarsServer/Services/AcarsRelease.php';
$state = $root.'/storage/app/jetsgo-acars/management';
$lock = fopen($state.'/installation.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    throw new RuntimeException('Another module request is running. Retry shortly.');
}
$receipt = json_decode(file_get_contents($state.'/installation.json'), true, 64, JSON_THROW_ON_ERROR);
if (!in_array($receipt['status'] ?? '', ['installing','recovery_required'], true) || !preg_match('/^\d{14}-[a-f0-9]{12}$/D', $receipt['id'] ?? '')) {
    throw new RuntimeException('Use the admin or Artisan rollback for a completed installation.');
}
$restore = [];
foreach ($receipt['files'] as $name => $hashes) {
    if (!Modules\OpenSimAcarsServer\Services\AcarsRelease::allowed($name) && $name !== 'modules/OpenSimAcarsServer/release.json') {
        throw new RuntimeException('Invalid recovery path.');
    }
    $target = $root;
    foreach (explode('/', $name) as $part) {
        $target .= '/'.$part;
        if (is_link($target)) {
            throw new RuntimeException('Symlinked recovery path.');
        }
    }
    $current = is_file($target) ? hash_file('sha256', $target) : null;
    if ($current !== $hashes['before'] && $current !== $hashes['after']) {
        throw new RuntimeException('An installed file was modified. Review it before recovery.');
    }
    $bytes = $hashes['before'] === null ? null : file_get_contents($state.'/backups/'.$receipt['id'].'/'.$name);
    if ($bytes !== null && hash('sha256', $bytes) !== $hashes['before']) {
        throw new RuntimeException('A recovery backup is damaged.');
    }
    $restore[$target] = $bytes;
}
foreach (array_reverse($restore, true) as $path => $bytes) {
    if ($bytes === null) {
        if (is_file($path) && !unlink($path)) {
            throw new RuntimeException('Could not remove a new file.');
        }
    } else {
        $temporary = tempnam(dirname($path), '.acars-recover-');
        if (file_put_contents($temporary, $bytes) !== strlen($bytes) || !chmod($temporary, 0644) || !rename($temporary, $path)) {
            throw new RuntimeException('Could not restore a module file.');
        }
    }
}
echo "Files restored. Restart the PHP workers or clear OPcache through hosting, then run php artisan acars:restore-update --force to verify recovery and clear maintenance.\n";
