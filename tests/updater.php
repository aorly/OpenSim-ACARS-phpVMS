<?php

// Integration checks against the Laravel dependencies of a phpVMS test host.
$autoload = $argv[1] ?? '';
if (!is_file($autoload)) {
    throw new RuntimeException('Usage: php tests/updater.php /path/to/phpvms/vendor/autoload.php');
}
require $autoload;
foreach (['AcarsManagementStore','AcarsRelease','AcarsDiagnostics','AcarsUpdateService'] as $name) {
    require __DIR__.'/../modules/OpenSimAcarsServer/Services/'.$name.'.php';
}

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Modules\OpenSimAcarsServer\Services\AcarsDiagnostics;
use Modules\OpenSimAcarsServer\Services\AcarsManagementStore;
use Modules\OpenSimAcarsServer\Services\AcarsRelease;
use Modules\OpenSimAcarsServer\Services\AcarsUpdateService;

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
function rejected(callable $action, string $message): void
{
    try {
        $action();
    } catch (\Throwable $exception) {
        expect(str_contains($exception->getMessage(), $message), 'Unexpected failure: '.$exception->getMessage());
        return;
    }
    throw new RuntimeException('Expected rejection: '.$message);
}

$root = sys_get_temp_dir().'/au-'.bin2hex(random_bytes(3));
foreach (['modules/OpenSimAcarsServer/Config','modules/OpenSimAcarsServer/Services','modules/OpenSimAcarsServer/Providers','modules/OpenSimAcarsServer/Database/Migrations','public/jetsgo/css','public/jetsgo/js','storage/framework/views'] as $dir) {
    mkdir($root.'/'.$dir, 0777, true);
}
$app = new Application($root);
$app->useStoragePath($root.'/storage');
Facade::setFacadeApplication($app);
$fs = new class extends Illuminate\Filesystem\Filesystem {
    public ?string $failPath = null;
    public function replace($path, $contents, $mode = null) {
        if ($path === $this->failPath) {
            $this->failPath = null;
            throw new RuntimeException('Simulated disk failure');
        }
        return parent::replace($path, $contents, $mode);
    }
};
$app->instance('files', $fs);
$app->instance('config', new Illuminate\Config\Repository([]));
$app->instance('blade.compiler', new Illuminate\View\Compilers\BladeCompiler($fs, $root.'/storage/framework/views'));
$kernel = new class {
    public int $calls = 0;
    public function call($command) { $this->calls++; return 0; }
};
$app->instance(Illuminate\Contracts\Console\Kernel::class, $kernel);
$app->instance(Illuminate\Http\Client\Factory::class, new Illuminate\Http\Client\Factory);
file_put_contents($root.'/version.json', '{"version":"7.0.13"}');

$key = openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
expect($key !== false, 'Test signing-key generation failed.');
$publicKey = openssl_pkey_get_details($key)['key'];
function releaseFixture(string $version, $key, string $publicKey, string $root, bool $migration = false): array
{
    $files = [
        AcarsRelease::MODULE.'Config/update-public.pub' => $publicKey,
        AcarsRelease::MODULE.'Database/Migrations/test.php' => '<?php // '.($migration ? 'changed' : 'unchanged'),
        AcarsRelease::MODULE.'Providers/OpenSimAcarsServerServiceProvider.php' => '<?php // provider '.$version,
        AcarsRelease::MODULE.'Services/Test.php' => '<?php return "'.$version.'";',
        AcarsRelease::MODULE.'module.json' => json_encode(['name'=>'OpenSimAcarsServer','version'=>$version]),
    ];
    $path = $root.'/fixture-'.bin2hex(random_bytes(4)).'.zip';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE);
    foreach ($files as $name=>$content) {
        $zip->addFromString($name,$content);
    }
    $zip->close();
    $manifest = ['schema'=>1,'version'=>$version,'min_php'=>'8.1.0','phpvms_major'=>7,'laravel_major'=>10,
        'database_changes'=>false,'zip_sha256'=>hash_file('sha256',$path),
        'files'=>array_map(fn($content)=>hash('sha256',$content),$files)];
    $message = json_encode($manifest);
    openssl_sign($message,$signature,$key,OPENSSL_ALGO_SHA256);
    return ['files'=>$files,'manifest'=>$manifest,'envelope'=>json_encode(['manifest'=>base64_encode($message),'signature'=>base64_encode($signature)]),'zip'=>file_get_contents($path),'path'=>$path];
}
$old = releaseFixture('0.1.0',$key,$publicKey,$root);
$next = releaseFixture('0.1.1',$key,$publicKey,$root);
foreach ($old['files'] as $name=>$content) {
    file_put_contents($root.'/'.$name,$content);
}
file_put_contents($root.'/'.AcarsRelease::MODULE.'release.json',$old['envelope']);
$store = new AcarsManagementStore;
$diagnostics = new class($store) extends AcarsDiagnostics {
    public int $active = 0;
    public function activeFlights(): int { return $this->active; }
};
$updates = new AcarsUpdateService($store,$diagnostics);
function serve(array $fixture): void
{
    $tag = 'v'.$fixture['manifest']['version'];
    $base = 'https://github.com/'.AcarsUpdateService::REPOSITORY.'/releases/download/'.$tag.'/';
    Http::fake([
        'api.github.com/*' => Http::response([
            'tag_name'=>$tag,'prerelease'=>false,'draft'=>false,'published_at'=>gmdate(DATE_ATOM),'body'=>'Test release',
            'assets'=>[['name'=>'acars-module.zip','browser_download_url'=>$base.'acars-module.zip'],['name'=>'acars-release.json','browser_download_url'=>$base.'acars-release.json']],
        ]),
        $base.'acars-release.json' => Http::response($fixture['envelope']),
        $base.'acars-module.zip' => Http::response($fixture['zip']),
    ]);
}
serve($next);
expect(AcarsRelease::manifest($next['envelope'],$publicKey)['version']==='0.1.1','Valid signature failed');
expect(count(AcarsRelease::files($next['path'],$next['manifest']))===5,'Archive verification failed');
$tampered=json_decode($next['envelope'],true);
$tampered['manifest']=base64_encode('{}');
rejected(fn()=>AcarsRelease::manifest(json_encode($tampered),$publicKey),'signature');
foreach (['../.env','modules/OpenSimAcarsServer/../../.env','modules/OpenSimAcarsServer/.env','public/index.php','modules/OpenSimAcarsServer/release.json'] as $path) {
    expect(!AcarsRelease::allowed($path),'Unsafe path accepted');
}
$bad=$next['manifest']; $bad['zip_sha256']=str_repeat('0',64);
rejected(fn()=>AcarsRelease::files($next['path'],$bad),'checksum');
$updates->install('0.1.1',42);
expect($updates->version()==='0.1.1','Install failed');
expect($store->read('installation')['status']==='installed','Install receipt missing');
expect($kernel->calls===3,'Caches were not refreshed');
$updates->rollback(42);
expect($updates->version()==='0.1.0','Rollback failed');
expect($store->read('installation')['status']==='restored','Rollback receipt missing');
file_put_contents($root.'/'.AcarsRelease::MODULE.'Services/Test.php','<?php // local customization');
rejected(fn()=>$updates->install('0.1.1',42),'Local module changes');
file_put_contents($root.'/'.AcarsRelease::MODULE.'Services/Test.php',$old['files'][AcarsRelease::MODULE.'Services/Test.php']);
$diagnostics->active=1;
rejected(fn()=>$updates->install('0.1.1',42),'active and paused');
$diagnostics->active=0;
$held=$store->lock();
rejected(fn()=>$updates->install('0.1.1',42),'busy');
fclose($held);
$fs->failPath=$root.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,AcarsRelease::MODULE.'Services/Test.php');
rejected(fn()=>$updates->install('0.1.1',42),'previous files were restored');
expect($updates->version()==='0.1.0','Partial installation failed to restore');
foreach ($old['files'] as $name=>$content) {
    expect(file_get_contents($root.'/'.$name)===$content,'Recovery mismatch '.$name);
}
$receipt=$store->read('installation');
$receipt['status']='installing';
$store->write('installation',$receipt);
file_put_contents($root.'/'.AcarsRelease::MODULE.'Services/Test.php',$next['files'][AcarsRelease::MODULE.'Services/Test.php']);
rejected(fn()=>$updates->install('0.1.1',42),'interrupted');
$updates->rollback(42);
expect(file_get_contents($root.'/'.AcarsRelease::MODULE.'Services/Test.php')===$old['files'][AcarsRelease::MODULE.'Services/Test.php'],'Interrupted update recovery failed');
// Reset the HTTP factory so a new release is the only matching fake.
Facade::clearResolvedInstance(Illuminate\Http\Client\Factory::class);
$app->instance(Illuminate\Http\Client\Factory::class,new Illuminate\Http\Client\Factory);
serve(releaseFixture('0.1.2',$key,$publicKey,$root,true));
rejected(fn()=>$updates->install('0.1.2',42),'Database changes');
echo "PASS: signatures, paths, checksums, installation, rollback, local changes, active flights, locking, disk failure, interrupted recovery and migration rejection.\n";
$fs->deleteDirectory($root);
