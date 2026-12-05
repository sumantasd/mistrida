<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Enums\OtpChannel;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PhoneOtpLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => PhoneNumber::normalize($this->input('phone')),
            'channel' => $this->input('channel', config('otp.default_channel', 'whatsapp')),
            'device_name' => $this->input('device_name', 'flutter-android'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $length = (int) config('otp.length', 6);

        return [
            'phone' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'channel' => ['required', 'string', Rule::enum(OtpChannel::class)],
            'otp' => ['required', 'string', "digits:{$length}"],
            'device_name' => ['required', 'string', 'min:2', 'max:100'],
        ];
    }
}
