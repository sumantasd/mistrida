<div class="space-y-6">
    @if ($flashMessage)
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-lg bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    {{-- Tab Navigation --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap gap-2">
        @foreach ([
            'general' => 'General',
            'booking' => 'Booking',
            'auth_otp' => 'Authentication & OTP',
            'integrations' => 'Integrations',
        ] as $tabKey => $tabLabel)
            <button type="button"
                    wire:click="switchTab('{{ $tabKey }}')"
                    class="rounded-xl px-4 py-2 text-xs font-semibold transition-colors cursor-pointer {{ $activeTab === $tabKey ? 'bg-[#092D55] text-white' : 'bg-[#F4F7FB] text-slate-700 hover:bg-slate-200' }}">
                {{ $tabLabel }}
            </button>
        @endforeach
    </div>

    @if ($activeTab === 'general')
        <div class="bg-white rounded-2xl border border-slate-200 p-6 max-w-3xl space-y-5">
            <div class="flex items-center gap-4 border-b border-slate-100 pb-4">
                <img src="{{ asset('images/mistri-da-logo.png') }}" alt="Mistri Da" class="h-10 w-auto object-contain" />
                <div>
                    <h2 class="text-base font-bold text-[#092D55]">General Platform Settings</h2>
                    <p class="text-xs text-slate-500">Official branding, support contact, currency, and Asia/Kolkata display defaults.</p>
                </div>
            </div>

            <form wire:submit="saveGeneral" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Platform Name</label>
                        <input type="text" wire:model="platformName" class="w-full rounded-lg border-slate-300 text-sm" />
                        @error('platformName') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Default Currency</label>
                        <input type="text" wire:model="defaultCurrency" maxlength="3" class="w-full rounded-lg border-slate-300 text-sm uppercase" />
                        @error('defaultCurrency') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Support Email</label>
                        <input type="email" wire:model="supportEmail" class="w-full rounded-lg border-slate-300 text-sm" />
                        @error('supportEmail') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Support Phone</label>
                        <input type="text" wire:model="supportPhone" class="w-full rounded-lg border-slate-300 text-sm" />
                        @error('supportPhone') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Timezone</label>
                        <input type="text" wire:model="timezone" class="w-full rounded-lg border-slate-300 text-sm" />
                        @error('timezone') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Date Format</label>
                            <input type="text" wire:model="dateFormat" class="w-full rounded-lg border-slate-300 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Time Format</label>
                            <input type="text" wire:model="timeFormat" class="w-full rounded-lg border-slate-300 text-sm" />
                        </div>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Business Address</label>
                    <textarea wire:model="businessAddress" rows="2" class="w-full rounded-lg border-slate-300 text-sm"></textarea>
                    @error('businessAddress') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                </div>

                <button type="submit" class="rounded-lg bg-[#FF7900] hover:bg-[#e56c00] text-white font-semibold px-5 py-2 text-sm cursor-pointer">
                    Save General Settings
                </button>
            </form>
        </div>
    @elseif ($activeTab === 'booking')
        <div class="bg-white rounded-2xl border border-slate-200 p-6 max-w-3xl space-y-5">
            <div>
                <h2 class="text-base font-bold text-[#092D55]">Booking Lifecycle Settings</h2>
                <p class="text-xs text-slate-500">Directly read by BookingSettingsService and the pending booking expiry scheduler.</p>
            </div>

            <form wire:submit="saveBooking" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Pending Response Timeout (Minutes)</label>
                        <input type="number" wire:model="responseTimeoutMinutes" class="w-full rounded-lg border-slate-300 text-sm" />
                        @error('responseTimeoutMinutes') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Cancellation Window (Minutes)</label>
                        <input type="number" wire:model="cancellationWindowMinutes" class="w-full rounded-lg border-slate-300 text-sm" />
                        @error('cancellationWindowMinutes') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Max Advance Booking (Days)</label>
                        <input type="number" wire:model="maxAdvanceBookingDays" class="w-full rounded-lg border-slate-300 text-sm" />
                        @error('maxAdvanceBookingDays') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div class="flex flex-wrap gap-6 pt-2">
                    <label class="inline-flex items-center gap-2 text-sm">
                        <input type="checkbox" wire:model="allowCustomerCancellation" class="rounded border-slate-300 text-[#FF7900]" />
                        <span>Allow Customer Cancellation</span>
                    </label>
                    <label class="inline-flex items-center gap-2 text-sm">
                        <input type="checkbox" wire:model="autoExpirePending" class="rounded border-slate-300 text-[#FF7900]" />
                        <span>Auto-Expire Unaccepted Bookings</span>
                    </label>
                </div>

                <button type="submit" class="rounded-lg bg-[#FF7900] hover:bg-[#e56c00] text-white font-semibold px-5 py-2 text-sm cursor-pointer">
                    Save Booking Settings
                </button>
            </form>
        </div>
    @elseif ($activeTab === 'auth_otp')
        <div class="bg-white rounded-2xl border border-slate-200 p-6 max-w-3xl space-y-5">
            <div>
                <h2 class="text-base font-bold text-[#092D55]">Authentication &amp; OTP Policy</h2>
                <p class="text-xs text-slate-500">Controls OTP expiry, resend cooldown, and verification attempts in OtpService. Unconfigured external drivers cannot be activated.</p>
            </div>

            <form wire:submit="saveAuthOtp" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Active OTP Driver</label>
                        <select wire:model="activeOtpProvider" class="w-full rounded-lg border-slate-300 text-sm">
                            <option value="development">Development (Safe Non-Sending)</option>
                            <option value="whatsapp">WhatsApp Provider</option>
                            <option value="sms">SMS Provider</option>
                        </select>
                        @error('activeOtpProvider') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>
                    <div class="flex items-center pt-5">
                        <label class="inline-flex items-center gap-2 text-sm">
                            <input type="checkbox" wire:model="developmentMode" class="rounded border-slate-300 text-[#FF7900]" />
                            <span>Development / Testing Mode</span>
                        </label>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">OTP Length</label>
                        <input type="number" wire:model="otpLength" class="w-full rounded-lg border-slate-300 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Expiry (Sec)</label>
                        <input type="number" wire:model="expirySeconds" class="w-full rounded-lg border-slate-300 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Cooldown (Sec)</label>
                        <input type="number" wire:model="resendCooldownSeconds" class="w-full rounded-lg border-slate-300 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Max Attempts</label>
                        <input type="number" wire:model="maxAttempts" class="w-full rounded-lg border-slate-300 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Hourly Limit</label>
                        <input type="number" wire:model="rateLimitPerHour" class="w-full rounded-lg border-slate-300 text-sm" />
                    </div>
                </div>

                <button type="submit" class="rounded-lg bg-[#FF7900] hover:bg-[#e56c00] text-white font-semibold px-5 py-2 text-sm cursor-pointer">
                    Save OTP Settings
                </button>
            </form>
        </div>
    @else
        <div class="space-y-6">
            {{-- Payment Gateways Summary (Reuses Phase 2.8.1 Gateway Management) --}}
            <div class="bg-[#092D55] text-white rounded-2xl p-5 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="text-sm font-bold">Payment Gateways (PhonePe, Cashfree, Razorpay)</h2>
                    <p class="text-xs text-slate-300 mt-1">
                        Managed centrally in Payment Gateway Management with encrypted credentials, connection tests, and rollback history.
                    </p>
                </div>
                <a href="{{ route('admin.finance.gateway') }}" class="rounded-xl bg-[#FF7900] hover:bg-[#e56c00] px-4 py-2 text-xs font-semibold text-white">
                    Open Payment Gateway Management &rarr;
                </a>
            </div>

            {{-- Non-Payment Integrations Grid --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                @foreach (($integrationsOverview['integrations'] ?? []) as $key => $item)
                    <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                        <div class="flex items-center justify-between">
                            <div>
                                <h3 class="text-sm font-bold text-[#092D55]">{{ $item['label'] }}</h3>
                                <p class="text-[11px] text-slate-500 uppercase">{{ $item['category'] }} &bull; {{ $item['environment'] }}</p>
                            </div>
                            <span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $item['is_enabled'] ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                {{ $item['is_enabled'] ? 'Enabled' : ($item['is_configured'] ? 'Configured (Disabled)' : 'Not Configured') }}
                            </span>
                        </div>

                        <form wire:submit="saveIntegration('{{ $key }}')" class="space-y-3">
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-medium text-slate-600 mb-1">Environment</label>
                                    <select wire:model="integrationForms.{{ $key }}.environment" class="w-full rounded-lg border-slate-300 text-xs">
                                        <option value="sandbox">Sandbox</option>
                                        <option value="production">Production</option>
                                    </select>
                                </div>
                                <div class="flex items-center pt-4">
                                    <label class="inline-flex items-center gap-2 text-xs">
                                        <input type="checkbox" wire:model="integrationForms.{{ $key }}.is_enabled" class="rounded border-slate-300 text-[#FF7900]" />
                                        <span>Enable Integration</span>
                                    </label>
                                </div>
                            </div>

                            @foreach ($item['fields'] as $field)
                                @php($isSecret = str_contains($field, 'secret') || str_contains($field, 'password') || str_contains($field, 'key'))
                                <div>
                                    <label class="block text-xs font-medium text-slate-600 mb-1">
                                        {{ ucwords(str_replace('_', ' ', $field)) }}
                                        <span class="text-slate-400 font-mono">{{ $item['masked_fields'][$field] ?? 'Not set' }}</span>
                                    </label>
                                    <input type="{{ $isSecret ? 'password' : 'text' }}"
                                           wire:model="integrationForms.{{ $key }}.{{ $field }}"
                                           placeholder="Leave blank to preserve existing"
                                           class="w-full rounded-lg border-slate-300 text-xs" />
                                </div>
                            @endforeach

                            <button type="submit" class="rounded-lg bg-[#092D55] hover:bg-[#061D36] text-white px-4 py-1.5 text-xs font-semibold cursor-pointer">
                                Save {{ $item['label'] }}
                            </button>
                        </form>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
