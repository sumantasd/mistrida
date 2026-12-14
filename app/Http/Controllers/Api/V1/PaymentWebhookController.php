<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Finance\GatewayConfigService;
use App\Services\Finance\OnlinePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function publicConfig(GatewayConfigService $gatewayConfigService): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Public payment configuration retrieved.',
            'data' => $gatewayConfigService->getPublicPaymentConfig(),
        ]);
    }

    public function handle(Request $request, string $providerKey, OnlinePaymentService $onlinePaymentService): JsonResponse
    {
        if (! in_array($providerKey, GatewayConfigService::PROVIDERS, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Unsupported payment gateway provider.',
            ], 404);
        }

        $rawBody = $request->getContent();
        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            $payload = $request->all();
        }

        $result = $onlinePaymentService->handleWebhook(
            providerKey: $providerKey,
            rawBody: $rawBody,
            headers: $request->headers->all(),
            payload: $payload
        );

        return response()->json([
            'success' => $result['ok'],
            'status' => $result['status'],
            'message' => $result['message'],
        ], $result['http_status']);
    }
}
