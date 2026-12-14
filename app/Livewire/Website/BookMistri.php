<?php

namespace App\Livewire\Website;

use App\Enums\PaymentMethod;
use App\Enums\UserStatus;
use App\Models\CustomerAddress;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\Service;
use App\Models\ServiceAddon;
use App\Models\User;
use App\Services\Booking\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class BookMistri extends Component
{
    public Service $service;

    public MistriProfile $profile;

    public string $service_area_id = '';

    public string $scheduled_date = '';

    public string $scheduled_time = '10:00';

    public string $address_line = '';

    public string $problem_description = '';

    public string $payment_method = 'cash_on_service';

    /** @var list<int> */
    public array $addon_ids = [];

    public string $coupon_code = '';

    public ?string $errorMessage = null;

    public function mount(Service $service, MistriProfile $profile): void
    {
        $this->service = $service->loadMissing(['category', 'subcategory', 'addons' => fn ($q) => $q->where('service_addons.is_active', true)]);
        $this->profile = $profile->loadMissing(['user:id,name', 'serviceAreas' => fn ($q) => $q->where('service_areas.is_active', true)->with('city:id,name')]);

        $this->scheduled_date = CarbonImmutable::now('Asia/Kolkata')->addDay()->toDateString();

        $firstArea = $this->profile->serviceAreas->first();
        if ($firstArea !== null) {
            $this->service_area_id = (string) $firstArea->id;
        }

        $user = Auth::guard('web')->user();
        if ($user instanceof User && $user->hasRole('customer')) {
            $defaultAddr = CustomerAddress::query()
                ->where('user_id', $user->id)
                ->orderByDesc('is_default')
                ->first();
            if ($defaultAddr !== null) {
                $this->address_line = trim(implode(', ', array_filter([
                    $defaultAddr->address_line_1,
                    $defaultAddr->landmark,
                    $defaultAddr->city,
                    $defaultAddr->pincode,
                ])));
            }
        }
    }

    public function submitBooking(BookingService $bookingService): mixed
    {
        $this->errorMessage = null;

        /** @var User|null $customer */
        $customer = Auth::guard('web')->user();
        if ($customer === null || $customer->status !== UserStatus::Active || ! $customer->hasRole('customer')) {
            $this->errorMessage = 'Please sign in with an active customer account to confirm your booking.';

            return null;
        }

        $validated = $this->validate([
            'service_area_id' => ['required', 'integer', 'exists:service_areas,id'],
            'scheduled_date' => ['required', 'date'],
            'scheduled_time' => ['required', 'string', 'max:10'],
            'address_line' => ['required', 'string', 'min:5', 'max:500'],
            'problem_description' => ['required', 'string', 'min:5', 'max:2000'],
            'payment_method' => ['required', 'in:cash_on_service'],
            'addon_ids' => ['array'],
            'addon_ids.*' => ['integer'],
            'coupon_code' => ['nullable', 'string', 'max:50'],
        ]);

        try {
            $booking = $bookingService->createBooking($customer, [
                'service_id' => $this->service->id,
                'mistri_id' => $this->profile->user_id,
                'service_area_id' => (int) $validated['service_area_id'],
                'scheduled_date' => $validated['scheduled_date'],
                'scheduled_time' => $validated['scheduled_time'],
                'address_line' => $validated['address_line'],
                'problem_description' => $validated['problem_description'],
                'payment_method' => PaymentMethod::CashOnService->value,
                'addon_ids' => array_map('intval', $this->addon_ids),
                'coupon_code' => $validated['coupon_code'] ?? null,
            ]);

            return redirect()->route('customer.bookings.show', $booking->id);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();

            return null;
        }
    }

    public function render(): View
    {
        $addonsTotal = (float) ServiceAddon::query()
            ->whereIn('id', array_map('intval', $this->addon_ids))
            ->where('is_active', true)
            ->sum('price');

        $mistriPrice = MistriServicePrice::query()
            ->where('mistri_profile_id', $this->profile->id)
            ->where('service_id', $this->service->id)
            ->where('is_active', true)
            ->value('price');

        $basePrice = round((float) ($mistriPrice !== null && (float) $mistriPrice > 0 ? $mistriPrice : ($this->service->base_price ?? 0)), 2);
        $inspectionFee = round((float) ($this->service->inspection_fee ?? 0), 2);
        $estimatedTotal = round($basePrice + $inspectionFee + $addonsTotal, 2);

        $customer = Auth::guard('web')->user();
        $isCustomer = $customer instanceof User && $customer->hasRole('customer');

        return view('livewire.website.book-mistri', [
            'basePrice' => $basePrice,
            'inspectionFee' => $inspectionFee,
            'addonsTotal' => $addonsTotal,
            'estimatedTotal' => $estimatedTotal,
            'isCustomerAuthenticated' => $isCustomer,
            'customerUser' => $isCustomer ? $customer : null,
        ]);
    }
}
