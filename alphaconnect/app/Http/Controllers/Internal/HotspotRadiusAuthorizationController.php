<?php

namespace App\Http\Controllers\Internal;

use App\Exceptions\HotspotAuthorizationDenied;
use App\Http\Controllers\Controller;
use App\Services\Hotspot\HotspotRadiusAuthorizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Throwable;

class HotspotRadiusAuthorizationController extends Controller
{
    public function authorize(
        Request $request,
        HotspotRadiusAuthorizationService $authorization
    ): JsonResponse {
        $validator = Validator::make($request->all(), [
            'username' => ['required', 'string', 'max:150'],
            'nas_ip' => ['required', 'ip'],
        ]);

        if ($validator->fails()) {
            return response()->json(['decision' => 'reject'], 422);
        }

        try {
            return response()->json($authorization->authorize(
                $validator->validated()['username'],
                $validator->validated()['nas_ip']
            ));
        } catch (HotspotAuthorizationDenied) {
            return response()->json(['decision' => 'reject']);
        } catch (Throwable $exception) {
            Log::warning('Internal Hotspot authorization failed closed.', [
                'exception_class' => $exception::class,
            ]);

            return response()->json(['decision' => 'reject'], 503);
        }
    }

    public function release(
        Request $request,
        HotspotRadiusAuthorizationService $authorization
    ): JsonResponse {
        $validator = Validator::make($request->all(), [
            'reservation_id' => ['required', 'uuid'],
            'username' => ['required', 'string', 'max:150'],
            'nas_ip' => ['required', 'ip'],
        ]);

        if ($validator->fails()) {
            return response()->json(['released' => false], 422);
        }

        try {
            return response()->json([
                'released' => $authorization->release(
                    $validator->validated()['reservation_id'],
                    $validator->validated()['username'],
                    $validator->validated()['nas_ip']
                ),
            ]);
        } catch (Throwable $exception) {
            Log::warning('Internal Hotspot authorization reservation release failed.', [
                'exception_class' => $exception::class,
            ]);

            return response()->json(['released' => false], 503);
        }
    }
}
