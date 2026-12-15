<?php

namespace Modules\OpenSimAcarsServer\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Modules\OpenSimAcarsServer\Services\AcarsUpdateService;

class AcarsManagementController extends Controller
{
    public function check(AcarsUpdateService $updates)
    {
        $result = $updates->check(true);
        return redirect()->to(route('jetsgoacars.admin.index').'#updates')
            ->with('status', $result['error'] ?? $result['message']);
    }

    public function install(Request $request, AcarsUpdateService $updates)
    {
        $input = $request->validate(['version' => ['required','regex:/^\d+\.\d+\.\d+$/D'], 'confirm' => 'accepted']);
        return $this->run(fn () => $updates->install($input['version'], (int) $request->user()->id), 'Module updated. Review the overview and test a pilot connection.');
    }

    public function rollback(Request $request, AcarsUpdateService $updates)
    {
        $request->validate(['confirm' => 'accepted']);
        return $this->run(fn () => $updates->rollback((int) $request->user()->id), 'Previous module files restored.');
    }

    private function run(callable $action, string $success)
    {
        try {
            $action();
            return redirect()->to(route('jetsgoacars.admin.index').'#updates')->with('status', $success);
        } catch (\RuntimeException $exception) {
            return redirect()->to(route('jetsgoacars.admin.index').'#updates')->withErrors(['updates' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            Log::error('ACARS module maintenance failed.', ['exception' => get_class($exception)]);
            return redirect()->to(route('jetsgoacars.admin.index').'#updates')->withErrors(['updates' => 'Module maintenance could not complete. Check the recovery status before retrying.']);
        }
    }
}
