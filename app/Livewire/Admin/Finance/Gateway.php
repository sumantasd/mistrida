<?php

namespace App\Livewire\Admin\Finance;

use App\Models\IntegrationSettingHistory;
use App\Models\PaymentWebhookLog;
use App\Services\Finance\GatewayConfigService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Gateway extends Component
{
    /** @var array<string, array<string, mixed>> */
    public array $forms = [
        'phonepe' => [
            'environment' => 'sandbox',
            'merchant_id' => '',
            'client_id' => '',
            'client_secret' => '',
            'client_version' => '1',
            'webhook_username' => '',
            'webhook_password' => '',
            'webhook_secret' => '',
            'callback_url' => '',
        ],
        'cashfree' => [
            'environment' => 'sandbox',
            'client_id' => '',
            'client_secret' => '',
            'webhook_secret' => '',
            'api_version' => '2023-08-01',
            'callback_url' => '',
        ],
        'razorpay' => [
            'environment' => 'sandbox',
            'key_id' => '',
            'key_secret' => '',
            'webhook_secret' => '',
            'callback_url' => '',
        ],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $providers = [];

    /** @var array<string, mixed> */
    public array $publicConfig = [];

    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function mount(GatewayConfigService $gatewayConfigService): void
    {
        $this->reloadState($gatewayConfigService);
    }

    public function saveProvider(string $providerKey, GatewayConfigService $gatewayConfigService): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('payments.gateway.manage'), 403);

        try {
            $payload = $this->forms[$providerKey] ?? [];
            $gatewayConfigService->updateProviderConfig($providerKey, $payload, auth()->user());

            // Clear sensitive inputs after saving so plaintext secrets never stay in Livewire state.
            foreach (['merchant_id', 'client_id', 'client_secret', 'key_id', 'key_secret', 'webhook_secret', 'webhook_username', 'webhook_password'] as $secretField) {
                if (array_key_exists($secretField, $this->forms[$providerKey])) {
                    $this->forms[$providerKey][$secretField] = '';
                }
            }

            $this->reloadState($gatewayConfigService);
            $this->flashMessage = ucfirst($providerKey).' configuration saved.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function testProvider(string $providerKey, GatewayConfigService $gatewayConfigService): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('payments.gateway.test'), 403);

        try {
            $outcome = $gatewayConfigService->testProviderConnection($providerKey, auth()->user());
            $this->reloadState($gatewayConfigService);

            if ($outcome['result']['ok']) {
                $this->flashMessage = $outcome['result']['message'];
            } else {
                $this->errorMessage = $outcome['result']['message'];
            }
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function activateProvider(string $providerKey, GatewayConfigService $gatewayConfigService): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('payments.gateway.activate'), 403);

        try {
            $provider = $gatewayConfigService->activateProvider($providerKey, auth()->user());
            $this->reloadState($gatewayConfigService);
            $this->flashMessage = "{$provider['label']} is now the active online payment gateway.";
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function deactivateProvider(string $providerKey, GatewayConfigService $gatewayConfigService): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('payments.gateway.activate'), 403);

        try {
            $provider = $gatewayConfigService->deactivateProvider($providerKey, auth()->user());
            $this->reloadState($gatewayConfigService);
            $this->flashMessage = "{$provider['label']} deactivated.";
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function rollback(int $historyId, GatewayConfigService $gatewayConfigService): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('payments.gateway.manage'), 403);

        try {
            $provider = $gatewayConfigService->rollbackToHistory($historyId, auth()->user());
            $this->reloadState($gatewayConfigService);
            $this->flashMessage = "Rolled back {$provider['label']} configuration.";
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function toggleCustomerBookingOnline(GatewayConfigService $gatewayConfigService): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('payments.gateway.activate'), 403);

        $next = ! $gatewayConfigService->isCustomerBookingOnlineEnabled();
        $gatewayConfigService->setPaymentFeatureFlag('customer_booking_online_payment_enabled', $next, auth()->user());
        $this->reloadState($gatewayConfigService);
        $this->flashMessage = 'Customer Online Booking Payment '.($next ? 'enabled.' : 'disabled.');
    }

    public function toggleSubscriptionOnline(GatewayConfigService $gatewayConfigService): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('payments.gateway.activate'), 403);

        $next = ! $gatewayConfigService->isSubscriptionOnlineEnabled();
        $gatewayConfigService->setPaymentFeatureFlag('subscription_online_payment_enabled', $next, auth()->user());
        $this->reloadState($gatewayConfigService);
        $this->flashMessage = 'Subscription Online Payment '.($next ? 'enabled.' : 'disabled.');
    }

    protected function reloadState(GatewayConfigService $gatewayConfigService): void
    {
        $this->providers = $gatewayConfigService->listProvidersPublic();
        $this->publicConfig = $gatewayConfigService->getPublicPaymentConfig();

        foreach ($this->providers as $p) {
            $key = $p['provider_key'];
            $this->forms[$key]['environment'] = $p['environment'];
            $this->forms[$key]['callback_url'] = (string) ($p['callback_url'] ?? '');
        }
    }

    protected function resetMessages(): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
    }

    public function render(): View
    {
        return view('livewire.admin.finance.gateway', [
            'histories' => IntegrationSettingHistory::query()->with('updater:id,name')->latest('id')->limit(12)->get(),
            'webhookLogs' => PaymentWebhookLog::query()->latest('id')->limit(10)->get(),
        ]);
    }
}
