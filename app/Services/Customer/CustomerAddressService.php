<?php

namespace App\Services\Customer;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\CustomerAddress;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\Location\LocationResolutionService;
use App\Services\Media\MediaStorageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CustomerAddressService
{
    public function __construct(
        private readonly LocationResolutionService $resolver,
        private readonly MediaStorageService $media,
    ) {}

    /**
     * @return Collection<int, CustomerAddress>
     */
    public function listForCustomer(User $customer): Collection
    {
        return CustomerAddress::query()
            ->where('user_id', $customer->id)
            ->with('serviceArea.city:id,name,district,state')
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveAddress(User $customer, array $data, ?int $addressId = null): CustomerAddress
    {
        $addressType = in_array(strtolower((string) ($data['address_type'] ?? 'home')), ['home', 'work', 'other'], true)
            ? strtolower((string) ($data['address_type'] ?? 'home'))
            : 'home';

        $label = match ($addressType) {
            'work' => 'Work',
            'other' => 'Other',
            default => 'Home',
        };

        $house = trim((string) ($data['house_flat_building'] ?? ''));
        $floor = trim((string) ($data['floor'] ?? ''));
        $street = trim((string) ($data['street_road'] ?? ''));
        $areaLocality = trim((string) ($data['area_locality'] ?? ''));
        $landmark = trim((string) ($data['landmark'] ?? ''));
        $instructions = trim((string) ($data['additional_instructions'] ?? ''));
        $composedLine = trim(implode(', ', array_filter([$house, $floor !== '' ? "Floor {$floor}" : '', $street, $areaLocality])));
        $addressLine = trim((string) ($data['address_line'] ?? '')) !== '' ? trim((string) $data['address_line']) : $composedLine;

        if ($addressLine === '') {
            throw ValidationException::withMessages(['house_flat_building' => 'Please enter your complete street address.']);
        }

        $hasLat = isset($data['latitude']) && $data['latitude'] !== '' && $data['latitude'] !== null;
        $hasLng = isset($data['longitude']) && $data['longitude'] !== '' && $data['longitude'] !== null;

        if ($hasLat xor $hasLng) {
            throw ValidationException::withMessages(['latitude' => 'Both latitude and longitude are required for GPS verification.']);
        }

        $serviceAreaId = null;
        $cityId = null;
        $cityName = trim((string) ($data['city'] ?? ''));
        $stateName = trim((string) ($data['state'] ?? ''));
        $pincode = trim((string) ($data['pincode'] ?? ''));
        $lat = null;
        $lng = null;
        $isGpsVerified = false;
        $coverageStatus = 'unverified';

        if ($hasLat && $hasLng) {
            $gps = $this->resolver->resolve($data['latitude'], $data['longitude']);
            if (! $gps['in_coverage']) {
                throw ValidationException::withMessages([
                    'latitude' => LocationResolutionService::NO_COVERAGE_MESSAGE,
                ]);
            }

            $lat = $gps['latitude'];
            $lng = $gps['longitude'];
            $serviceAreaId = $gps['service_area_id'];
            $cityId = $gps['city_id'];
            $cityName = (string) ($gps['city_name'] ?? $cityName);
            $matchedArea = $gps['matched_areas'][0] ?? null;
            if (is_array($matchedArea)) {
                $stateName = (string) ($matchedArea['state'] ?? $stateName);
                $pincode = (string) ($matchedArea['pincode'] ?? $pincode);
            }
            $isGpsVerified = true;
            $coverageStatus = 'verified';
        }

        $doorImageFile = ($data['door_image'] ?? null) instanceof UploadedFile ? $data['door_image'] : null;
        $removeDoorImage = (bool) ($data['remove_door_image'] ?? false);

        return DB::transaction(function () use (
            $customer,
            $addressId,
            $data,
            $label,
            $addressType,
            $house,
            $floor,
            $street,
            $areaLocality,
            $addressLine,
            $landmark,
            $instructions,
            $cityName,
            $stateName,
            $pincode,
            $cityId,
            $serviceAreaId,
            $lat,
            $lng,
            $isGpsVerified,
            $coverageStatus,
            $doorImageFile,
            $removeDoorImage,
        ): CustomerAddress {
            $duplicate = CustomerAddress::query()
                ->where('user_id', $customer->id)
                ->whereRaw('LOWER(address_line) = ?', [mb_strtolower($addressLine)])
                ->where('service_area_id', $serviceAreaId)
                ->when($addressId !== null, fn ($q) => $q->whereKeyNot($addressId))
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'house_flat_building' => 'A saved address with these exact details already exists.',
                ]);
            }

            $makeDefault = (bool) ($data['is_default'] ?? false);
            $hasAny = CustomerAddress::query()->where('user_id', $customer->id)->exists();
            if (! $hasAny) {
                $makeDefault = true;
            }

            if ($makeDefault) {
                CustomerAddress::query()
                    ->where('user_id', $customer->id)
                    ->update(['is_default' => false]);
            }

            $payload = [
                'user_id' => $customer->id,
                'label' => $label,
                'address_type' => $addressType,
                'recipient_name' => trim((string) ($data['recipient_name'] ?? $customer->name)),
                'phone' => trim((string) ($data['phone'] ?? $customer->phone ?? '')),
                'house_flat_building' => $house !== '' ? $house : null,
                'floor' => $floor !== '' ? $floor : null,
                'street_road' => $street !== '' ? $street : null,
                'area_locality' => $areaLocality !== '' ? $areaLocality : null,
                'address_line' => $addressLine,
                'landmark' => $landmark !== '' ? $landmark : null,
                'additional_instructions' => $instructions !== '' ? $instructions : null,
                'city' => $cityName !== '' ? $cityName : null,
                'state' => $stateName !== '' ? $stateName : null,
                'pincode' => $pincode !== '' ? $pincode : null,
                'city_id' => $cityId,
                'service_area_id' => $serviceAreaId,
                'latitude' => $lat,
                'longitude' => $lng,
                'is_gps_verified' => $isGpsVerified,
                'coverage_status' => $coverageStatus,
                'is_default' => $makeDefault,
            ];

            if ($addressId !== null) {
                $address = CustomerAddress::query()
                    ->where('user_id', $customer->id)
                    ->findOrFail($addressId);

                if ($doorImageFile !== null) {
                    $newPath = $this->media->storePrivatePreview($doorImageFile, "customer-addresses/{$customer->id}", 1200, 82);
                    if ($address->door_image_path) {
                        Storage::disk($this->media->privateDisk())->delete($address->door_image_path);
                    }
                    $payload['door_image_path'] = $newPath;
                } elseif ($removeDoorImage && $address->door_image_path) {
                    Storage::disk($this->media->privateDisk())->delete($address->door_image_path);
                    $payload['door_image_path'] = null;
                }

                $address->update($payload);

                return $address->fresh('serviceArea.city');
            }

            if ($doorImageFile !== null) {
                $payload['door_image_path'] = $this->media->storePrivatePreview($doorImageFile, "customer-addresses/{$customer->id}", 1200, 82);
            }

            return CustomerAddress::create($payload)->load('serviceArea.city');
        });
    }

    public function setDefault(User $customer, int $addressId): CustomerAddress
    {
        return DB::transaction(function () use ($customer, $addressId): CustomerAddress {
            $address = CustomerAddress::query()
                ->where('user_id', $customer->id)
                ->findOrFail($addressId);

            CustomerAddress::query()
                ->where('user_id', $customer->id)
                ->update(['is_default' => false]);

            $address->update(['is_default' => true]);

            return $address->fresh('serviceArea.city');
        });
    }

    public function deleteAddress(User $customer, int $addressId): void
    {
        $address = CustomerAddress::query()
            ->where('user_id', $customer->id)
            ->findOrFail($addressId);

        $inUseByActiveBooking = Booking::query()
            ->where('customer_address_id', $address->id)
            ->whereIn('status', [
                BookingStatus::Pending->value,
                BookingStatus::Accepted->value,
                BookingStatus::Confirmed->value,
                BookingStatus::InProgress->value,
            ])
            ->exists();

        if ($inUseByActiveBooking) {
            throw ValidationException::withMessages([
                'address' => 'This address is linked to an active booking and cannot be deleted until the booking is completed or cancelled.',
            ]);
        }

        if ($address->door_image_path) {
            Storage::disk($this->media->privateDisk())->delete($address->door_image_path);
        }

        $wasDefault = (bool) $address->is_default;
        $address->delete();

        if ($wasDefault) {
            $next = CustomerAddress::query()
                ->where('user_id', $customer->id)
                ->orderByDesc('id')
                ->first();
            $next?->update(['is_default' => true]);
        }
    }

    /**
     * Re-verify a Customer's saved address for Checkout & Booking authority.
     *
     * @return array{
     *     address: CustomerAddress,
     *     service_area: ServiceArea,
     *     latitude: float,
     *     longitude: float,
     *     distance_km: float
     * }
     */
    public function verifyAddressForCheckout(User $customer, int $addressId): array
    {
        $address = CustomerAddress::query()
            ->where('user_id', $customer->id)
            ->findOrFail($addressId);

        if ($address->latitude === null || $address->longitude === null) {
            throw ValidationException::withMessages([
                'selectedAddressId' => 'Selected address is not GPS-verified. Please edit the address and pin your location on the map.',
            ]);
        }

        $gps = $this->resolver->resolve($address->latitude, $address->longitude);
        if (! $gps['in_coverage'] || $gps['service_area_id'] === null) {
            throw ValidationException::withMessages([
                'selectedAddressId' => LocationResolutionService::NO_COVERAGE_MESSAGE,
            ]);
        }

        $area = ServiceArea::query()
            ->where('id', $gps['service_area_id'])
            ->where('is_active', true)
            ->whereHas('city', fn ($q) => $q->where('is_active', true))
            ->with('city:id,name,state')
            ->first();

        if ($area === null) {
            throw ValidationException::withMessages([
                'selectedAddressId' => LocationResolutionService::NO_COVERAGE_MESSAGE,
            ]);
        }

        if ((int) $address->service_area_id !== (int) $area->id || ! $address->is_gps_verified || $address->coverage_status !== 'verified') {
            $address->forceFill([
                'service_area_id' => $area->id,
                'city_id' => $area->city_id,
                'is_gps_verified' => true,
                'coverage_status' => 'verified',
            ])->save();
        }

        return [
            'address' => $address->fresh('serviceArea.city'),
            'service_area' => $area,
            'latitude' => (float) $gps['latitude'],
            'longitude' => (float) $gps['longitude'],
            'distance_km' => (float) $gps['distance_km'],
        ];
    }
}
