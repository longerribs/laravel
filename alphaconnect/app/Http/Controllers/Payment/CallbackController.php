<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use App\Services\Payments\PaymentCallbackProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class CallbackController extends Controller
{
    protected PaymentCallbackProcessor $callbackProcessor;

    public function __construct(PaymentCallbackProcessor $callbackProcessor)
    {
        $this->callbackProcessor = $callbackProcessor;
    }

    /**
     * Webhook endpoint for Safaricom Daraja STK Push callbacks.
     *
     * The Daraja contract requires a fast 200 + ResultCode:0 acknowledgment.
     * We acknowledge ONLY structurally valid payloads that contain a
     * CheckoutRequestID, so Safaricom retries malformed requests.
     * Heavy activation work is dispatched as a job after the DB commit.
     */
    public function darajaCallback(Request $request): JsonResponse
    {
        $payload = $request->json()->all();

        if (empty($payload)) {
            $payload = json_decode($request->getContent(), true) ?: [];
        }

        // Fast structural check BEFORE doing any DB work
        $checkoutId = $payload['Body']['stkCallback']['CheckoutRequestID'] ?? null;

        if (empty($checkoutId)) {
            // Log only the structural failure — no personal data
            Log::warning('Daraja callback rejected: missing Body.stkCallback.CheckoutRequestID');

            // Return non-zero so Safaricom will retry if it was a transport error
            return response()->json([
                'ResultCode' => 1,
                'ResultDesc' => 'Invalid payload structure',
            ], 200); // HTTP 200 is always required; result is carried in body
        }

        try {
            $this->callbackProcessor->process($payload, $request->ip());
        } catch (\Throwable $e) {
            // Log sanitized failure — no payload dump
            Log::error("Callback processing exception for CheckoutID [{$checkoutId}]: " . $e->getMessage());

            // Return ResultCode:0 so Safaricom does not endlessly retry a provider-side success.
            // The activation job retry mechanism handles recovery.
            return response()->json([
                'ResultCode' => 0,
                'ResultDesc' => 'Accepted',
            ], 200);
        }

        return response()->json([
            'ResultCode' => 0,
            'ResultDesc' => 'Accepted',
        ], 200);
    }
}
