<?php

namespace Modules\OpenSimAcarsServer\Console;

use Illuminate\Console\Command;
use Modules\OpenSimAcarsServer\Services\AcarsUpdateService;

class RestoreUpdate extends Command
{
    protected $signature = 'acars:restore-update {--force : Restore the last module backup without prompting}';
    protected $description = 'Recover the previous ACARS module files after an update';

    public function handle(AcarsUpdateService $updates): int
    {
        if (!$this->option('force') && !$this->confirm('Restore the previous ACARS module files?')) {
            return 1;
        }
        try {
            $updates->rollback(0);
            $this->info('Previous module files restored.');
            return 0;
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());
            return 1;
        }
    }
}
