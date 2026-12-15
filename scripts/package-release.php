<?php

// Run from this repository. Supply the private signing key through the environment.
require __DIR__.'/../modules/OpenSimAcarsServer/Services/AcarsRelease.php';

use Modules\OpenSimAcarsServer\Services\AcarsRelease;

$root = dirname(__DIR__);
$output = $argv[1] ?? $root.'/dist';
if (!is_dir($output) && !mkdir($output, 0700, true)) {
    throw new RuntimeException('Unable to create the release output directory.');
}
$key = getenv('ACARS_MODULE_SIGNING_KEY');
if (!$key || !openssl_pkey_get_private($key)) {
    throw new RuntimeException('Set ACARS_MODULE_SIGNING_KEY to the private PEM signing key.');
}
$paths = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/modules/OpenSimAcarsServer', FilesystemIterator::SKIP_DOTS)) as $file) {
    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    if ($file->isLink()) {
        throw new RuntimeException('Release source contains a symlink.');
    }
    if ($file->isFile() && AcarsRelease::allowed($relative)) {
        $paths[] = $relative;
    }
}
$paths = array_merge($paths, AcarsRelease::PUBLIC_FILES);
sort($paths);
$zip = new ZipArchive;
if ($zip->open($output.'/acars-module.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    throw new RuntimeException('Unable to create release archive.');
}
$hashes = [];
foreach ($paths as $name) {
    $contents = file_get_contents($root.'/'.$name);
    $hashes[$name] = hash('sha256', $contents);
    $zip->addFromString($name, $contents);
}
$zip->close();
$module = json_decode(file_get_contents($root.'/modules/OpenSimAcarsServer/module.json'), true, 64, JSON_THROW_ON_ERROR);
$manifest = [
    'schema' => 1, 'version' => $module['version'], 'min_php' => '8.1.0',
    'phpvms_major' => 7, 'laravel_major' => 10, 'database_changes' => false,
    'zip_sha256' => hash_file('sha256', $output.'/acars-module.zip'), 'files' => $hashes,
];
$message = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
if (!openssl_sign($message, $signature, $key, OPENSSL_ALGO_SHA256)) {
    throw new RuntimeException('Release signing failed.');
}
$envelope = json_encode(['manifest' => base64_encode($message), 'signature' => base64_encode($signature)], JSON_THROW_ON_ERROR);
$public = file_get_contents($root.'/modules/OpenSimAcarsServer/Config/update-public.pub');
$verified = AcarsRelease::manifest($envelope, $public);
AcarsRelease::files($output.'/acars-module.zip', $verified);
file_put_contents($output.'/acars-release.json', $envelope);
echo 'Signed and verified version '.$manifest['version'].' ('.count($hashes)." files).\n";
