<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Enums\DevicePlatform;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('fcm_token') && is_string($this->input('fcm_token'))) {
            $trimmed = trim($this->input('fcm_token'));
            $this->merge(['fcm_token' => $trimmed === '' ? null : $trimmed]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'platform' => ['required', 'string', Rule::enum(DevicePlatform::class)],
            'device_id' => ['nullable', 'string', 'max:150'],
            'fcm_token' => ['nullable', 'string', 'min:10', 'max:4096'],
            'device_name' => ['nullable', 'string', 'max:150'],
            'app_version' => ['nullable', 'string', 'max:40'],
        ];
    }
}
