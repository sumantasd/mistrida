<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Admin\ActivityLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class BusinessContactService
{
    public const SETTING_GROUP = 'business_contact';

    public const CACHE_KEY = 'business_contact.settings';

    public const DEFAULTS = [
        'business_name' => 'Mistrida Technologies',
        'phone_country_code' => '+91',
        'phone_number' => '7029737769',
        'email' => 'support@mistrida.com',
        'address_line' => '2 No. Rathdanga Muchipara Lane',
        'area_locality' => 'Rathtala Busstand',
        'city' => 'Ranaghat',
        'district' => 'Nadia',
        'state' => 'West Bengal',
        'country' => 'India',
        'pin_code' => '741201',
        'website_url' => 'https://mistrida.com',
    ];

    public function __construct(
        protected ActivityLogger $activityLogger,
    ) {}

    /**
     * Retrieve cached centralized business contact settings.
     *
     * @return array<string, string>
     */
    public function get(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function (): array {
            $rows = SystemSetting::query()
                ->where('group', self::SETTING_GROUP)
                ->pluck('value', 'key')
                ->all();

            $merged = [];
            foreach (self::DEFAULTS as $key => $default) {
                $val = trim((string) ($rows[$key] ?? ''));
                $merged[$key] = $val !== '' ? $val : $default;
            }

            $countryCode = str_starts_with($merged['phone_country_code'], '+')
                ? $merged['phone_country_code']
                : '+'.$merged['phone_country_code'];
            $phoneDigits = preg_replace('/\D+/', '', $merged['phone_number']) ?: self::DEFAULTS['phone_number'];
            $international = trim($countryCode.' '.$phoneDigits);
            $telDigits = preg_replace('/[^+\d]/', '', $international) ?: '+917029737769';

            $addressParts = array_values(array_filter([
                $merged['address_line'],
                $merged['area_locality'],
                $merged['city'],
                $merged['district'],
                $merged['state'],
                $merged['country'],
            ], fn (string $v): bool => $v !== ''));

            $fullAddress = implode(', ', $addressParts);
            if ($merged['pin_code'] !== '') {
                $fullAddress .= ' – PIN '.$merged['pin_code'];
            }

            return array_merge($merged, [
                'phone_country_code' => $countryCode,
                'phone_number' => $phoneDigits,
                'phone_international' => $international,
                'phone_href' => 'tel:'.$telDigits,
                'email_href' => 'mailto:'.$merged['email'],
                'full_address' => $fullAddress,
            ]);
        });
    }

    /**
     * Validate, persist, audit-log, and refresh cache for centralized business contact settings.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public function update(array $data, User $actor): array
    {
        $validator = Validator::make($data, [
            'business_name' => ['required', 'string', 'min:2', 'max:150'],
            'phone_country_code' => ['required', 'string', 'regex:/^\+?\d{1,4}$/'],
            'phone_number' => ['required', 'string', 'regex:/^[\d\s\-]{7,15}$/'],
            'email' => ['required', 'email', 'max:160'],
            'address_line' => ['required', 'string', 'min:3', 'max:255'],
            'area_locality' => ['nullable', 'string', 'max:150'],
            'city' => ['required', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:100'],
            'country' => ['required', 'string', 'max:100'],
            'pin_code' => ['required', 'string', 'regex:/^[A-Za-z0-9\-\s]{4,12}$/'],
            'website_url' => ['required', 'url', 'max:200'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $validated = $validator->validated();
        $before = $this->get();

        $normalizedCountryCode = str_starts_with(trim($validated['phone_country_code']), '+')
            ? trim($validated['phone_country_code'])
            : '+'.trim($validated['phone_country_code']);
        $normalizedPhone = preg_replace('/\D+/', '', (string) $validated['phone_number']) ?? '';

        if (strlen($normalizedPhone) < 7 || strlen($normalizedPhone) > 15) {
            throw ValidationException::withMessages([
                'phone_number' => 'Business phone number must contain 7 to 15 digits.',
            ]);
        }

        $toSave = [
            'business_name' => trim((string) $validated['business_name']),
            'phone_country_code' => $normalizedCountryCode,
            'phone_number' => $normalizedPhone,
            'email' => trim((string) $validated['email']),
            'address_line' => trim((string) $validated['address_line']),
            'area_locality' => trim((string) ($validated['area_locality'] ?? '')),
            'city' => trim((string) $validated['city']),
            'district' => trim((string) ($validated['district'] ?? '')),
            'state' => trim((string) $validated['state']),
            'country' => trim((string) $validated['country']),
            'pin_code' => trim((string) $validated['pin_code']),
            'website_url' => rtrim(trim((string) $validated['website_url']), '/'),
        ];

        $oldChanged = [];
        $newChanged = [];
        foreach ($toSave as $key => $newVal) {
            if (($before[$key] ?? '') !== $newVal) {
                $oldChanged[$key] = $before[$key] ?? '';
                $newChanged[$key] = $newVal;
            }
        }

        DB::transaction(function () use ($toSave, $oldChanged, $newChanged, $actor): void {
            foreach ($toSave as $key => $value) {
                SystemSetting::query()->updateOrCreate(
                    ['group' => self::SETTING_GROUP, 'key' => $key],
                    ['value' => $value, 'is_public' => true]
                );
            }

            if ($newChanged !== []) {
                $this->activityLogger->log(
                    action: 'business_contact.updated',
                    summary: 'Updated global business contact information',
                    actor: $actor,
                    oldValues: $oldChanged,
                    newValues: $newChanged,
                );
            }
        });

        $this->forgetCache();

        return $this->get();
    }

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
