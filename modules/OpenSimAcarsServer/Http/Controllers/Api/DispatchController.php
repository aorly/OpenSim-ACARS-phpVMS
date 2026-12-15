<?php

namespace Modules\OpenSimAcarsServer\Http\Controllers\Api;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\OpenSimAcarsServer\Services\AcarsDispatchService;

class DispatchController extends Controller
{
    public function __construct(
        private readonly AcarsDispatchService $dispatchService,
    ) {
    }

    public function active(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $dispatch = $this->dispatchService->getActiveDispatch($user);

        if ($dispatch === null) {
            return response()->json([
                'dispatch' => null,
                'site_dispatch_url' => url('/flights'),
            ]);
        }

        return response()->json([
            'dispatch' => $dispatch,
        ]);
    }
}
