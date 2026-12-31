<?php

namespace App\Livewire\Website;

use App\Enums\PaymentMethod;
use App\Enums\UserStatus;
use App\Models\CustomerAddress;
use App\Models\IntegrationSetting;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\Service;
use App\Models\ServiceAddon;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\Booking\AvailableMistriService;
use App\Services\Booking\BookingService;
use App\Services\Customer\CustomerAddressService;
use App\Services\Location\LocationResolutionService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;

class BookMistri extends Component
{
    use WithFileUploads;
    public Service $service;

    public MistriProfile $profile;

    public ?int $selectedAddressId = null;

    public string $service_area_id = '';

    public string $scheduled_date = '';

    public string $scheduled_time = '';

    public string $address_line = '';

    public string $problem_description = '';

    public string $payment_method = 'cash_on_service';

    /** @var list<int> */
    public array $addon_ids = [];

    public string $coupon_code = '';

    public ?string $errorMessage = null;

    public ?string $addressFlash = null;

    public bool $partnerEligibleForAddress = true;

    public ?string $resolvedAreaLabel = null;

    // Add / Edit Address Modal State
    public bool $showAddressModal = false;

    public ?int $editingAddressId = null;

    public string $addrType = 'home';

    public string $addrRecipientName = '';

    public string $addrPhone = '';

    public string $addrHouse = '';

    public string $addrFloor = '';

    public string $addrStreet = '';

    public string $addrArea = '';

    public string $addrLandmark = '';

    public string $addrInstructions = '';

    public string $addrContactMode = 'myself';

    public mixed $addrDoorImage = null;

    public ?string $addrExistingDoorImageUrl = null;

    public bool $addrRemoveDoorImage = false;

    public string $locationSearchQuery = '';

    /** @var list<array{label: string, subtitle: string, latitude: float, longitude: float, area_name: string, city_name: string}> */
    public array $locationSuggestions = [];

    public string $addrResolvedPlace = '';

    public string $addrResolvedCity = '';

    public bool $addrSheetExpanded = false;

    public ?string $addrLatitude = null;

    public ?string $addrLongitude = null;

    public bool $addrIsDefault = false;

    public ?string $addrGpsStatus = null;

    public bool $addrGpsInCoverage = false;

    public function mount(Service $service, MistriProfile $profile, AvailableMistriService $availableMistris, CustomerAddressService $addressService): void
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
                ->with('serviceArea.city:id,name')
                ->orderByDesc('is_default')
                ->orderByDesc('id')
                ->first();

            if ($defaultAddr !== null) {
                $this->applySelectedAddress($defaultAddr, $availableMistris, $addressService, $user);
            }
        }

        $this->syncDefaultSlot($availableMistris);
    }

    public function updatedScheduledDate(AvailableMistriService $availableMistris): void
    {
        $this->scheduled_time = '';
        $this->syncDefaultSlot($availableMistris);
    }

    public function selectAddress(int $addressId, CustomerAddressService $addressService, AvailableMistriService $availableMistris): void
    {
        $this->errorMessage = null;
        $this->addressFlash = null;
        $user = $this->authenticatedCustomer();
        if ($user === null) {
            return;
        }

        $address = CustomerAddress::query()
            ->where('user_id', $user->id)
            ->with('serviceArea.city:id,name')
            ->findOrFail($addressId);

        $this->applySelectedAddress($address, $availableMistris, $addressService, $user);
        $this->scheduled_time = '';
        $this->syncDefaultSlot($availableMistris);
    }

    public function openAddAddressModal(): void
    {
        $this->resetAddressForm();
        $user = $this->authenticatedCustomer();
        if ($user !== null) {
            $this->addrContactMode = 'myself';
            $this->addrRecipientName = (string) $user->name;
            $this->addrPhone = (string) ($user->phone ?? '');
        }
        $this->showAddressModal = true;
    }

    public function openEditAddressModal(int $addressId): void
    {
        $user = $this->authenticatedCustomer();
        if ($user === null) {
            return;
        }

        $addr = CustomerAddress::query()->with('serviceArea.city:id,name')->where('user_id', $user->id)->findOrFail($addressId);
        $this->resetErrorBag();
        $this->editingAddressId = $addr->id;
        $this->addrType = (string) ($addr->address_type ?: 'home');
        $this->addrRecipientName = (string) ($addr->recipient_name ?? $user->name);
        $this->addrPhone = (string) ($addr->phone ?? $user->phone ?? '');
        $this->addrContactMode = ($this->addrRecipientName === (string) $user->name && $this->addrPhone === (string) ($user->phone ?? ''))
            ? 'myself'
            : 'someone_else';
        $this->addrHouse = (string) ($addr->house_flat_building ?? '');
        $this->addrFloor = (string) ($addr->floor ?? '');
        $this->addrStreet = (string) ($addr->street_road ?? $addr->address_line);
        $this->addrArea = (string) ($addr->area_locality ?? '');
        $this->addrLandmark = (string) ($addr->landmark ?? '');
        $this->addrInstructions = (string) ($addr->additional_instructions ?? '');
        $this->addrDoorImage = null;
        $this->addrExistingDoorImageUrl = $addr->doorImageUrl();
        $this->addrRemoveDoorImage = false;
        $this->addrLatitude = $addr->latitude !== null ? (string) $addr->latitude : null;
        $this->addrLongitude = $addr->longitude !== null ? (string) $addr->longitude : null;
        $this->addrIsDefault = (bool) $addr->is_default;
        $this->addrGpsInCoverage = (bool) $addr->is_gps_verified;
        $this->addrResolvedPlace = (string) ($addr->serviceArea?->name ?? $addr->area_locality ?? '');
        $this->addrResolvedCity = (string) ($addr->serviceArea?->city?->name ?? $addr->city ?? '');
        $this->addrGpsStatus = $addr->is_gps_verified && $addr->serviceArea
            ? "Verified: {$addr->serviceArea->name} ({$addr->serviceArea->city?->name})"
            : null;
        $this->addrSheetExpanded = false;
        $this->showAddressModal = true;
    }

    public function updatedAddrContactMode(string $mode): void
    {
        $user = $this->authenticatedCustomer();
        if ($mode === 'myself' && $user !== null) {
            $this->addrRecipientName = (string) $user->name;
            $this->addrPhone = (string) ($user->phone ?? '');
        } elseif ($mode === 'someone_else') {
            $this->addrRecipientName = '';
            $this->addrPhone = '';
        }
        $this->resetErrorBag(['addrRecipientName', 'addrPhone']);
    }

    public function updatedLocationSearchQuery(string $value): void
    {
        $term = trim($value);
        if (mb_strlen($term) < 2) {
            $this->locationSuggestions = [];

            return;
        }

        $areas = ServiceArea::query()
            ->where('is_active', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->with('city:id,name,district,state')
            ->where(function ($q) use ($term): void {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('pincode', 'like', "%{$term}%")
                    ->orWhereHas('city', fn ($cq) => $cq->where('name', 'like', "%{$term}%"));
            })
            ->limit(8)
            ->get();

        $this->locationSuggestions = $areas->map(fn (ServiceArea $area): array => [
            'label' => $area->name,
            'subtitle' => trim(implode(', ', array_filter([$area->city?->name, $area->pincode ? "PIN {$area->pincode}" : null]))),
            'latitude' => (float) $area->latitude,
            'longitude' => (float) $area->longitude,
            'area_name' => $area->name,
            'city_name' => (string) ($area->city?->name ?? ''),
        ])->values()->all();
    }

    public function selectLocationSuggestion(int $index, LocationResolutionService $resolver): void
    {
        $item = $this->locationSuggestions[$index] ?? null;
        if (! is_array($item)) {
            return;
        }

        $this->locationSearchQuery = $item['label'];
        $this->locationSuggestions = [];
        $this->updateMapCoordinates(
            (string) $item['latitude'],
            (string) $item['longitude'],
            $resolver,
            $item['label'],
            null,
            $item['area_name'],
            $item['city_name']
        );
        $this->dispatch('mistri-map-move-to', lat: $item['latitude'], lng: $item['longitude']);
    }

    public function updateMapCoordinates(
        string $lat,
        string $lng,
        LocationResolutionService $resolver,
        ?string $resolvedPlace = null,
        ?string $resolvedStreet = null,
        ?string $resolvedArea = null,
        ?string $resolvedCity = null,
    ): void {
        $this->addrLatitude = $lat;
        $this->addrLongitude = $lng;
        if ($resolvedPlace !== null && $resolvedPlace !== '') {
            $this->addrResolvedPlace = $resolvedPlace;
        }
        if ($resolvedCity !== null && $resolvedCity !== '') {
            $this->addrResolvedCity = $resolvedCity;
        }
        if ($resolvedStreet !== null && $resolvedStreet !== '' && $this->addrStreet === '') {
            $this->addrStreet = $resolvedStreet;
        }
        if ($resolvedArea !== null && $resolvedArea !== '' && $this->addrArea === '') {
            $this->addrArea = $resolvedArea;
        }

        $this->previewGpsCoordinates($resolver);
    }

    public function removeDoorImage(): void
    {
        $this->addrDoorImage = null;
        $this->addrExistingDoorImageUrl = null;
        $this->addrRemoveDoorImage = true;
        $this->resetErrorBag('addrDoorImage');
    }

    public function toggleAddressSheet(): void
    {
        $this->addrSheetExpanded = ! $this->addrSheetExpanded;
    }

    public function previewGpsCoordinates(LocationResolutionService $resolver): void
    {
        $this->resetErrorBag(['addrLatitude', 'addrLongitude']);
        $this->addrGpsStatus = null;
        $this->addrGpsInCoverage = false;

        try {
            $gps = $resolver->resolve($this->addrLatitude, $this->addrLongitude);
            if ($gps['in_coverage']) {
                $this->addrGpsInCoverage = true;
                $this->addrGpsStatus = "Service Area: {$gps['service_area_name']} ({$gps['city_name']})";
                $this->addrResolvedPlace = (string) ($gps['service_area_name'] ?? $this->addrResolvedPlace);
                $this->addrResolvedCity = (string) ($gps['city_name'] ?? $this->addrResolvedCity);
                if ($this->addrArea === '' && $gps['service_area_name']) {
                    $this->addrArea = (string) $gps['service_area_name'];
                }
            } else {
                $this->addrGpsStatus = LocationResolutionService::NO_COVERAGE_MESSAGE;
                $this->addError('addrLatitude', LocationResolutionService::NO_COVERAGE_MESSAGE);
            }
        } catch (ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first() ?? 'Invalid GPS coordinates.';
            $this->addrGpsStatus = $msg;
            $this->addError('addrLatitude', $msg);
        }
    }

    public function saveAddress(CustomerAddressService $addressService, AvailableMistriService $availableMistris): void
    {
        $user = $this->authenticatedCustomer();
        if ($user === null) {
            return;
        }

        $this->validate([
            'addrType' => ['required', 'in:home,work,other'],
            'addrContactMode' => ['required', 'in:myself,someone_else'],
            'addrRecipientName' => ['required', 'string', 'min:2', 'max:120'],
            'addrPhone' => ['required', 'string', 'regex:/^[+]?[0-9\s\-]{8,18}$/'],
            'addrHouse' => ['required', 'string', 'min:1', 'max:180'],
            'addrFloor' => ['nullable', 'string', 'max:60'],
            'addrStreet' => ['required', 'string', 'min:2', 'max:180'],
            'addrArea' => ['required', 'string', 'min:2', 'max:180'],
            'addrLandmark' => ['nullable', 'string', 'max:200'],
            'addrInstructions' => ['nullable', 'string', 'max:300'],
            'addrDoorImage' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'addrLatitude' => ['nullable', 'numeric', 'between:-90,90'],
            'addrLongitude' => ['nullable', 'numeric', 'between:-180,180'],
            'addrIsDefault' => ['boolean'],
        ]);

        try {
            $saved = $addressService->saveAddress($user, [
                'address_type' => $this->addrType,
                'recipient_name' => $this->addrRecipientName,
                'phone' => $this->addrPhone,
                'house_flat_building' => $this->addrHouse,
                'floor' => $this->addrFloor,
                'street_road' => $this->addrStreet,
                'area_locality' => $this->addrArea,
                'landmark' => $this->addrLandmark,
                'additional_instructions' => $this->addrInstructions,
                'door_image' => $this->addrDoorImage,
                'remove_door_image' => $this->addrRemoveDoorImage,
                'latitude' => $this->addrLatitude,
                'longitude' => $this->addrLongitude,
                'is_default' => $this->addrIsDefault,
            ], $this->editingAddressId);

            $this->showAddressModal = false;
            $this->addressFlash = $saved->is_gps_verified
                ? "Address saved and verified for {$saved->serviceArea?->name}."
                : 'Address saved (unverified GPS — pin location on map before booking).';

            $this->applySelectedAddress($saved, $availableMistris, $addressService, $user);
        } catch (ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first() ?? $e->getMessage();
            $this->addError('addrLatitude', $msg);
        }
    }

    public function setDefaultAddress(int $addressId, CustomerAddressService $addressService, AvailableMistriService $availableMistris): void
    {
        $user = $this->authenticatedCustomer();
        if ($user === null) {
            return;
        }

        $updated = $addressService->setDefault($user, $addressId);
        $this->addressFlash = 'Default address updated.';
        $this->applySelectedAddress($updated, $availableMistris, $addressService, $user);
    }

    public function deleteAddress(int $addressId, CustomerAddressService $addressService, AvailableMistriService $availableMistris): void
    {
        $user = $this->authenticatedCustomer();
        if ($user === null) {
            return;
        }

        try {
            $addressService->deleteAddress($user, $addressId);
            if ($this->selectedAddressId === $addressId) {
                $this->selectedAddressId = null;
                $next = $addressService->listForCustomer($user)->first();
                if ($next !== null) {
                    $this->applySelectedAddress($next, $availableMistris, $addressService, $user);
                }
            }
            $this->addressFlash = 'Saved address removed.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function closeAddressModal(): void
    {
        $this->showAddressModal = false;
    }

    public function submitBooking(BookingService $bookingService): mixed
    {
        $this->errorMessage = null;

        $customer = $this->authenticatedCustomer();
        if ($customer === null) {
            $this->errorMessage = 'Please sign in with an active customer account to confirm your booking.';

            return null;
        }

        if ($this->selectedAddressId !== null && ! $this->partnerEligibleForAddress) {
            $this->errorMessage = 'Selected Mistri is not available for the selected address.';

            return null;
        }

        $rules = [
            'scheduled_date' => ['required', 'date'],
            'scheduled_time' => ['required', 'string', 'max:10'],
            'problem_description' => ['nullable', 'string', 'max:2000'],
            'payment_method' => ['required', 'in:cash_on_service'],
            'addon_ids' => ['array'],
            'addon_ids.*' => ['integer'],
            'coupon_code' => ['nullable', 'string', 'max:50'],
        ];

        if ($this->selectedAddressId === null) {
            $rules['service_area_id'] = ['required', 'integer', 'exists:service_areas,id'];
            $rules['address_line'] = ['required', 'string', 'min:5', 'max:500'];
        }

        $validated = $this->validate($rules);

        try {
            $payload = [
                'service_id' => $this->service->id,
                'mistri_id' => $this->profile->user_id,
                'scheduled_date' => $validated['scheduled_date'],
                'scheduled_time' => $validated['scheduled_time'],
                'problem_description' => trim((string) ($validated['problem_description'] ?? '')),
                'payment_method' => PaymentMethod::CashOnService->value,
                'addon_ids' => array_map('intval', $this->addon_ids),
                'coupon_code' => $validated['coupon_code'] ?? null,
            ];

            if ($this->selectedAddressId !== null) {
                $payload['customer_address_id'] = $this->selectedAddressId;
            } else {
                $payload['service_area_id'] = (int) $validated['service_area_id'];
                $payload['address_line'] = $validated['address_line'];
            }

            $booking = $bookingService->createBooking($customer, $payload);

            return redirect()->route('customer.bookings.show', $booking->id);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();

            return null;
        }
    }

    public function render(AvailableMistriService $availableMistris, CustomerAddressService $addressService): View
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

        $customer = $this->authenticatedCustomer();
        $savedAddresses = $customer !== null ? $addressService->listForCustomer($customer) : collect();

        $slotSummary = $this->scheduled_date !== ''
            ? $availableMistris->availableSlotsForDate($this->profile, $this->scheduled_date, $this->service)
            : ['available' => false, 'reason' => 'Select a date to view slots.', 'slots' => []];

        $minDateIst = CarbonImmutable::now('Asia/Kolkata')->toDateString();

        $googleMaps = IntegrationSetting::query()
            ->where('provider_key', 'google_maps')
            ->where('is_enabled', true)
            ->first();
        $googleMapsApiKey = '';
        if ($googleMaps !== null) {
            try {
                $googleMapsApiKey = is_array($googleMaps->encrypted_credentials)
                    ? trim((string) ($googleMaps->encrypted_credentials['api_key'] ?? ''))
                    : '';
            } catch (DecryptException) {
                Log::warning('Google Maps encrypted credentials could not be decrypted on booking page.', [
                    'integration_setting_id' => $googleMaps->id,
                ]);
            }
        }

        return view('livewire.website.book-mistri', [
            'basePrice' => $basePrice,
            'inspectionFee' => $inspectionFee,
            'addonsTotal' => $addonsTotal,
            'estimatedTotal' => $estimatedTotal,
            'isCustomerAuthenticated' => $customer !== null,
            'customerUser' => $customer,
            'savedAddresses' => $savedAddresses,
            'slotSummary' => $slotSummary,
            'minDateIst' => $minDateIst,
            'googleMapsApiKey' => $googleMapsApiKey,
        ]);
    }

    private function authenticatedCustomer(): ?User
    {
        $user = Auth::guard('web')->user();

        return ($user instanceof User && $user->status === UserStatus::Active && $user->hasRole('customer'))
            ? $user
            : null;
    }

    private function applySelectedAddress(
        CustomerAddress $address,
        AvailableMistriService $availableMistris,
        CustomerAddressService $addressService,
        User $user,
    ): void {
        $this->selectedAddressId = $address->id;
        $this->address_line = (string) $address->address_line;

        if ($address->latitude !== null && $address->longitude !== null) {
            try {
                $verified = $addressService->verifyAddressForCheckout($user, $address->id);
                $area = $verified['service_area'];
                $this->service_area_id = (string) $area->id;
                $this->resolvedAreaLabel = "{$area->name} ({$area->city?->name})";
                $this->partnerEligibleForAddress = $availableMistris->isMistriEligibleForService(
                    profile: $this->profile,
                    service: $this->service,
                    serviceAreaId: (int) $area->id,
                    enforceLocation: true,
                );
            } catch (ValidationException $e) {
                $this->service_area_id = '';
                $this->resolvedAreaLabel = collect($e->errors())->flatten()->first();
                $this->partnerEligibleForAddress = false;
            }
        } else {
            $this->service_area_id = '';
            $this->resolvedAreaLabel = 'GPS verification required for this address';
            $this->partnerEligibleForAddress = false;
        }
    }

    private function syncDefaultSlot(AvailableMistriService $availableMistris): void
    {
        if ($this->scheduled_date === '') {
            return;
        }

        $summary = $availableMistris->availableSlotsForDate($this->profile, $this->scheduled_date, $this->service);
        if ($summary['available'] && $summary['slots'] !== []) {
            if (! in_array($this->scheduled_time, $summary['slots'], true)) {
                $this->scheduled_time = $summary['slots'][0];
            }
        } else {
            $this->scheduled_time = '';
        }
    }

    private function resetAddressForm(): void
    {
        $this->resetErrorBag();
        $this->editingAddressId = null;
        $this->addrType = 'home';
        $this->addrContactMode = 'myself';
        $this->addrRecipientName = '';
        $this->addrPhone = '';
        $this->addrHouse = '';
        $this->addrFloor = '';
        $this->addrStreet = '';
        $this->addrArea = '';
        $this->addrLandmark = '';
        $this->addrInstructions = '';
        $this->addrDoorImage = null;
        $this->addrExistingDoorImageUrl = null;
        $this->addrRemoveDoorImage = false;
        $this->locationSearchQuery = '';
        $this->locationSuggestions = [];
        $this->addrResolvedPlace = '';
        $this->addrResolvedCity = '';
        $this->addrSheetExpanded = false;
        $this->addrLatitude = null;
        $this->addrLongitude = null;
        $this->addrIsDefault = false;
        $this->addrGpsStatus = null;
        $this->addrGpsInCoverage = false;
    }
}
