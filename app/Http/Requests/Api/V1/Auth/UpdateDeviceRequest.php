<?php

namespace App\Http\Requests\Api\V1\Auth;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDeviceRequest extends FormRequest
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
            'fcm_token' => ['sometimes', 'nullable', 'string', 'min:10', 'max:4096'],
            'device_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'app_version' => ['sometimes', 'nullable', 'string', 'max:40'],
            'last_active_at' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
