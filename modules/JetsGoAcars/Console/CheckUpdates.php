<?php

namespace Modules\JetsGoAcars\Console;

use Illuminate\Console\Command;
use Modules\JetsGoAcars\Services\AcarsUpdateService;

class CheckUpdates extends Command
{
    protected $signature = 'acars:check-updates';
    protected $description = 'Check the public stable ACARS module release';

    public function handle(AcarsUpdateService $updates): int
    {
        $result = $updates->check(true);
        $this->line($result['error'] ?? $result['message']);
        return isset($result['error']) ? 1 : 0;
    }
}
