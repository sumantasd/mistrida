<?php

namespace App\Livewire\Admin\Subscriptions;

use App\Models\CustomerSubscription;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Admin\SubscriptionService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(as: 'tab')]
    public string $activeTab = 'all';

    // Filters
    public string $search = '';
    public string $statusFilter = '';
    public string $planFilter = '';
    public string $dateFrom = '';
    public string $dateTo = '';

    // Plan form
    public ?int $editingPlanId = null;
    public string $planName = '';
    public string $planSlug = '';
    public string $planDescription = '';
    public string $planInterval = 'monthly';
    public string $planPrice = '199';
    public string $planDurationDays = '30';
    public string $planBenefits = '';
    public bool $planPriorityAccess = true;
    public bool $planExclusiveOffers = true;
    public bool $planSpecialSupport = true;
    public bool $planBookingPriority = true;
    public bool $planIsFreeDefault = false;
    public bool $planIsActive = true;
    public string $planDisplayOrder = '1';

    // Manual activation form
    public string $manualCustomerQuery = '';
    public string $manualCustomerId = '';
    public string $manualPlanId = '';
    public string $manualReason = '';

    // Detail & deactivation modal
    public ?int $selectedSubscriptionId = null;
    public string $deactivateReason = '';

    // Settings form
    public bool $subscriptionsEnabled = true;
    public int $expiryReminderDays = 3;
    public bool $allowCustomerCancellation = true;

    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function mount(SubscriptionService $service): void
    {
        $settings = $service->getSettings();
        $this->subscriptionsEnabled = (bool) $settings['enabled'];
        $this->expiryReminderDays = (int) $settings['expiry_reminder_days'];
        $this->allowCustomerCancellation = (bool) $settings['allow_customer_cancellation'];
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingPlanFilter(): void
    {
        $this->resetPage();
    }

    public function setTab(string $tab): void
    {
        $this->activeTab = $tab;
        $this->flashMessage = null;
        $this->errorMessage = null;
        $this->resetPage();
    }

    public function editPlan(int $planId): void
    {
        $plan = SubscriptionPlan::query()->findOrFail($planId);
        $this->editingPlanId = $plan->id;
        $this->planName = $plan->name;
        $this->planSlug = $plan->slug;
        $this->planDescription = (string) ($plan->description ?? '');
        $this->planInterval = $plan->billing_interval;
        $this->planPrice = (string) $plan->price;
        $this->planDurationDays = (string) $plan->duration_days;
        $this->planBenefits = implode("\n", $plan->benefits ?? []);
        $this->planPriorityAccess = (bool) $plan->priority_access;
        $this->planExclusiveOffers = (bool) $plan->exclusive_offers;
        $this->planSpecialSupport = (bool) $plan->special_support;
        $this->planBookingPriority = (bool) $plan->booking_priority;
        $this->planIsFreeDefault = (bool) $plan->is_free_default;
        $this->planIsActive = (bool) $plan->is_active;
        $this->planDisplayOrder = (string) $plan->display_order;
        $this->activeTab = 'plans';
    }

    public function resetPlanForm(): void
    {
        $this->editingPlanId = null;
        $this->planName = '';
        $this->planSlug = '';
        $this->planDescription = '';
        $this->planInterval = 'monthly';
        $this->planPrice = '199';
        $this->planDurationDays = '30';
        $this->planBenefits = '';
        $this->planPriorityAccess = true;
        $this->planExclusiveOffers = true;
        $this->planSpecialSupport = true;
        $this->planBookingPriority = true;
        $this->planIsFreeDefault = false;
        $this->planIsActive = true;
        $this->planDisplayOrder = '1';
    }

    public function savePlan(SubscriptionService $service): void
    {
        $this->authorizeAdminPerm(['subscriptions.plans.manage', 'subscriptions.manage']);
        $this->flashMessage = null;
        $this->errorMessage = null;

        try {
            $plan = $this->editingPlanId ? SubscriptionPlan::query()->findOrFail($this->editingPlanId) : null;
            $saved = $service->savePlan([
                'name' => $this->planName,
                'slug' => $this->planSlug !== '' ? $this->planSlug : $this->planName,
                'description' => $this->planDescription,
                'billing_interval' => $this->planInterval,
                'price' => $this->planPrice,
                'duration_days' => $this->planDurationDays,
                'benefits' => $this->planBenefits,
                'priority_access' => $this->planPriorityAccess,
                'exclusive_offers' => $this->planExclusiveOffers,
                'special_support' => $this->planSpecialSupport,
                'booking_priority' => $this->planBookingPriority,
                'is_free_default' => $this->planIsFreeDefault,
                'is_active' => $this->planIsActive,
                'display_order' => $this->planDisplayOrder,
            ], auth()->user(), $plan);

            $this->flashMessage = "Plan '{$saved->name}' saved successfully.";
            $this->resetPlanForm();
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first();
        }
    }

    public function togglePlan(int $planId, SubscriptionService $service): void
    {
        $this->authorizeAdminPerm(['subscriptions.plans.manage', 'subscriptions.manage']);
        $this->flashMessage = null;
        $this->errorMessage = null;

        try {
            $plan = SubscriptionPlan::query()->findOrFail($planId);
            $updated = $service->togglePlanStatus($plan, auth()->user());
            $this->flashMessage = "Plan '{$updated->name}' is now ".($updated->is_active ? 'active' : 'inactive').'.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first();
        }
    }

    public function deletePlan(int $planId, SubscriptionService $service): void
    {
        $this->authorizeAdminPerm(['subscriptions.plans.manage', 'subscriptions.manage']);
        $this->flashMessage = null;
        $this->errorMessage = null;

        try {
            $plan = SubscriptionPlan::query()->findOrFail($planId);
            $service->deletePlan($plan, auth()->user());
            $this->flashMessage = 'Subscription plan deleted.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first();
        }
    }

    public function manualActivate(SubscriptionService $service): void
    {
        $this->authorizeAdminPerm(['subscriptions.activate_manual', 'subscriptions.manage']);
        $this->flashMessage = null;
        $this->errorMessage = null;

        try {
            if ($this->manualCustomerId === '' || $this->manualPlanId === '') {
                throw ValidationException::withMessages(['customer' => 'Select both a customer and a plan.']);
            }
            $customer = User::query()->findOrFail((int) $this->manualCustomerId);
            $plan = SubscriptionPlan::query()->findOrFail((int) $this->manualPlanId);
            $sub = $service->manualActivate($customer, $plan, auth()->user(), $this->manualReason);

            $this->flashMessage = "Manually activated {$plan->name} ({$sub->subscription_number}) for {$customer->name}.";
            $this->manualCustomerId = '';
            $this->manualPlanId = '';
            $this->manualReason = '';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first();
        }
    }

    public function selectSubscription(int $subscriptionId): void
    {
        $this->selectedSubscriptionId = $subscriptionId;
        $this->deactivateReason = '';
    }

    public function closeDetail(): void
    {
        $this->selectedSubscriptionId = null;
        $this->deactivateReason = '';
    }

    public function manualDeactivate(SubscriptionService $service): void
    {
        $this->authorizeAdminPerm(['subscriptions.activate_manual', 'subscriptions.manage']);
        $this->flashMessage = null;
        $this->errorMessage = null;

        try {
            if (! $this->selectedSubscriptionId) {
                return;
            }
            $sub = CustomerSubscription::query()->findOrFail($this->selectedSubscriptionId);
            $service->manualDeactivate($sub, auth()->user(), $this->deactivateReason);
            $this->flashMessage = "Subscription {$sub->subscription_number} deactivated and downgraded to Free.";
            $this->deactivateReason = '';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first();
        }
    }

    public function runExpirySweep(SubscriptionService $service): void
    {
        $this->authorizeAdminPerm(['subscriptions.manage']);
        $result = $service->processScheduledLifecycle();
        $this->flashMessage = "Expiry sweep complete: {$result['expired']} expired, {$result['reminded']} reminder(s) sent.";
    }

    public function saveSettings(SubscriptionService $service): void
    {
        $this->authorizeAdminPerm(['subscriptions.settings.manage', 'subscriptions.manage']);
        $service->saveSettings([
            'enabled' => $this->subscriptionsEnabled,
            'expiry_reminder_days' => $this->expiryReminderDays,
            'allow_customer_cancellation' => $this->allowCustomerCancellation,
        ], auth()->user());

        $this->flashMessage = 'Subscription settings saved.';
    }

    /**
     * @param  list<string>  $permissions
     */
    protected function authorizeAdminPerm(array $permissions): void
    {
        $user = auth()->user();
        if (! $user) {
            abort(403);
        }
        if ($user->hasRole('super_admin')) {
            return;
        }
        foreach ($permissions as $perm) {
            if ($user->can($perm)) {
                return;
            }
        }
        abort(403, 'Insufficient subscription permission.');
    }

    public function render(SubscriptionService $service): View
    {
        $filters = [
            'search' => $this->search,
            'plan_id' => $this->planFilter,
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'status' => match ($this->activeTab) {
                'active' => 'active',
                'expired' => 'expired',
                default => $this->statusFilter,
            },
            'expiring_soon' => $this->activeTab === 'expiring',
        ];

        $subscriptions = in_array($this->activeTab, ['all', 'active', 'expiring', 'expired'], true)
            ? $service->paginateSubscriptions($filters, 15)
            : null;

        $plans = $this->activeTab === 'plans'
            ? $service->paginatePlans(['search' => $this->search], 15)
            : null;

        $payments = $this->activeTab === 'payments'
            ? Payment::query()
                ->where('payment_purpose', 'subscription')
                ->with(['customer:id,name,phone', 'customerSubscription.plan:id,name'])
                ->latest('id')
                ->paginate(15)
            : null;

        $selectedSubscription = $this->selectedSubscriptionId
            ? CustomerSubscription::query()
                ->with(['customer:id,name,phone,email', 'plan', 'activatedBy:id,name', 'payments.transactions', 'histories.actor:id,name'])
                ->find($this->selectedSubscriptionId)
            : null;

        $customers = User::query()
            ->role('customer')
            ->when(trim($this->manualCustomerQuery) !== '', fn ($q) => $q->where('name', 'like', '%'.trim($this->manualCustomerQuery).'%')
                ->orWhere('phone', 'like', '%'.trim($this->manualCustomerQuery).'%'))
            ->orderBy('name')
            ->limit(25)
            ->get(['id', 'name', 'phone']);

        return view('livewire.admin.subscriptions.index', [
            'analytics' => $service->getAnalytics(),
            'allPlans' => SubscriptionPlan::query()->orderBy('display_order')->orderBy('id')->get(['id', 'name', 'billing_interval', 'price', 'is_active']),
            'subscriptions' => $subscriptions,
            'plans' => $plans,
            'payments' => $payments,
            'selectedSubscription' => $selectedSubscription,
            'customers' => $customers,
        ]);
    }
}
