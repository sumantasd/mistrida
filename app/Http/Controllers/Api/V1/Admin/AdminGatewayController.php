<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\IntegrationSettingHistory;
use App\Models\PaymentWebhookLog;
use App\Services\Finance\GatewayConfigService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminGatewayController extends Controller
{
    public function index(GatewayConfigService $gatewayConfigService): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Payment gateways retrieved.',
            'data' => [
                'providers' => $gatewayConfigService->listProvidersPublic(),
                'public_config' => $gatewayConfigService->getPublicPaymentConfig(),
            ],
        ]);
    }

    public function update(Request $request, string $providerKey, GatewayConfigService $gatewayConfigService): JsonResponse
    {
        $validated = $request->validate([
            'environment' => ['required', 'in:sandbox,production'],
            'callback_url' => ['nullable', 'url', 'max:500'],
            'merchant_id' => ['nullable', 'string', 'max:150'],
            'client_id' => ['nullable', 'string', 'max:150'],
            'client_secret' => ['nullable', 'string', 'max:255'],
            'client_version' => ['nullable', 'string', 'max:20'],
            'app_id' => ['nullable', 'string', 'max:150'],
            'key_id' => ['nullable', 'string', 'max:150'],
            'key_secret' => ['nullable', 'string', 'max:255'],
            'webhook_secret' => ['nullable', 'string', 'max:255'],
            'webhook_username' => ['nullable', 'string', 'max:150'],
            'webhook_password' => ['nullable', 'string', 'max:255'],
            'api_version' => ['nullable', 'string', 'max:30'],
        ]);

        $provider = $gatewayConfigService->updateProviderConfig($providerKey, $validated, $request->user());

        return response()->json([
            'success' => true,
            'message' => "{$provider['label']} configuration updated.",
            'data' => $provider,
        ]);
    }

    public function test(Request $request, string $providerKey, GatewayConfigService $gatewayConfigService): JsonResponse
    {
        $outcome = $gatewayConfigService->testProviderConnection($providerKey, $request->user());

        return response()->json([
            'success' => $outcome['result']['ok'],
            'message' => $outcome['result']['message'],
            'data' => $outcome,
        ], $outcome['result']['ok'] ? 200 : 422);
    }

    public function activate(Request $request, string $providerKey, GatewayConfigService $gatewayConfigService): JsonResponse
    {
        $provider = $gatewayConfigService->activateProvider($providerKey, $request->user());

        return response()->json([
            'success' => true,
            'message' => "{$provider['label']} is now the active online payment gateway.",
            'data' => $provider,
        ]);
    }

    public function deactivate(Request $request, string $providerKey, GatewayConfigService $gatewayConfigService): JsonResponse
    {
        $provider = $gatewayConfigService->deactivateProvider($providerKey, $request->user());

        return response()->json([
            'success' => true,
            'message' => "{$provider['label']} deactivated.",
            'data' => $provider,
        ]);
    }

    public function history(Request $request): JsonResponse
    {
        $query = IntegrationSettingHistory::query()
            ->with('updater:id,name')
            ->latest('id');

        if ($request->filled('provider_key')) {
            $query->where('provider_key', (string) $request->query('provider_key'));
        }

        return response()->json([
            'success' => true,
            'message' => 'Gateway configuration history retrieved.',
            'data' => $query->paginate(20),
        ]);
    }

    public function rollback(Request $request, int $historyId, GatewayConfigService $gatewayConfigService): JsonResponse
    {
        $provider = $gatewayConfigService->rollbackToHistory($historyId, $request->user());

        return response()->json([
            'success' => true,
            'message' => "Rolled back {$provider['label']} configuration.",
            'data' => $provider,
        ]);
    }

    public function webhooks(Request $request): JsonResponse
    {
        $query = PaymentWebhookLog::query()->latest('id');

        if ($request->filled('provider_key')) {
            $query->where('provider_key', (string) $request->query('provider_key'));
        }

        return response()->json([
            'success' => true,
            'message' => 'Webhook logs retrieved.',
            'data' => $query->paginate(20),
        ]);
    }
}
