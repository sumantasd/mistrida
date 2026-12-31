<?php

namespace App\Http\Requests\Api\V1\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FirebaseVerifyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'device_name' => $this->input('device_name', 'flutter-android'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'id_token' => ['required', 'string', 'min:20'],
            'role' => ['required', 'string', Rule::in(['customer', 'mistri'])],
            'device_name' => ['required', 'string', 'min:2', 'max:100'],
        ];
    }
}
