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

            <form wire:submit="saveAuthOtp" class="space-y-5">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                    <label class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 p-3 text-xs font-semibold cursor-pointer">
                        <span>Password Login</span>
                        <input type="checkbox" wire:model="passwordLoginEnabled" class="rounded border-slate-300 text-[#FF7900]" />
                    </label>
                    <label class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 p-3 text-xs font-semibold cursor-pointer">
                        <span>OTP Master Switch</span>
                        <input type="checkbox" wire:model="otpEnabled" class="rounded border-slate-300 text-[#FF7900]" />
                    </label>
                    <label class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 p-3 text-xs font-semibold cursor-pointer">
                        <span>WhatsApp OTP</span>
                        <input type="checkbox" wire:model="whatsappOtpEnabled" class="rounded border-slate-300 text-[#FF7900]" />
                    </label>
                    <label class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 p-3 text-xs font-semibold cursor-pointer">
                        <span>Firebase OTP</span>
                        <input type="checkbox" wire:model="firebaseOtpEnabled" class="rounded border-slate-300 text-[#FF7900]" />
                    </label>
                    <label class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 p-3 text-xs font-semibold cursor-pointer">
                        <span>MSG91 SMS OTP</span>
                        <input type="checkbox" wire:model="msg91OtpEnabled" class="rounded border-slate-300 text-[#FF7900]" />
                    </label>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Default OTP Provider</label>
                        <select wire:model="defaultOtpProvider" class="w-full rounded-lg border-slate-300 text-sm">
                            <option value="">None</option>
                            <option value="whatsapp">WhatsApp Cloud API</option>
                            <option value="firebase">Firebase Phone Auth</option>
                            <option value="msg91">MSG91 SMS OTP</option>
                        </select>
                    </div>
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
                    Save Auth &amp; OTP Settings
                </button>
            </form>

            {{-- Read-Only Provider Configuration Status (Single Source of Truth: Integrations Tab) --}}
            <div class="pt-5 border-t border-slate-200 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-[#092D55]">Provider Configuration Status</h3>
                        <p class="text-[11px] text-slate-500">Credentials and API keys are managed centrally under System Settings &rarr; Integrations.</p>
                    </div>
                    <button type="button" wire:click="switchTab('integrations')"
                        class="rounded-lg border border-slate-300 hover:bg-slate-50 px-3 py-1.5 text-xs font-semibold text-[#092D55] cursor-pointer">
                        Configure Credentials in Integrations &rarr;
                    </button>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    @foreach ($authProvidersOverview as $provider)
                        <div class="rounded-xl border border-slate-200 p-3.5 bg-slate-50/70 flex items-center justify-between gap-2">
                            <div>
                                <p class="text-xs font-bold text-[#092D55]">{{ $provider['label'] }}</p>
                                <p class="text-[11px] text-slate-500">{{ strtoupper($provider['environment']) }}</p>
                            </div>
                            <div class="flex flex-col items-end gap-1">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $provider['is_configured'] ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">
                                    {{ $provider['is_configured'] ? 'Configured' : 'Not Configured' }}
                                </span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $provider['is_enabled'] ? 'bg-blue-100 text-blue-700' : 'bg-slate-200 text-slate-600' }}">
                                    {{ $provider['is_enabled'] ? 'Enabled' : 'Disabled' }}
                                </span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @else
        <div class="space-y-8">
            {{-- 1. Authentication Providers (Single Source of Truth) --}}
            <section class="space-y-4">
                <div>
                    <h2 class="text-sm font-bold text-[#092D55]">Authentication Providers</h2>
                    <p class="text-xs text-slate-500">Store provider credentials here. Enabling or disabling login methods is controlled in Authentication &amp; OTP.</p>
                </div>
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                    @foreach ($authProvidersOverview as $pKey => $provider)
                        <form wire:submit="saveAuthProvider('{{ $pKey }}')" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <h3 class="text-sm font-bold text-[#092D55]">{{ $provider['label'] }}</h3>
                                    <p class="text-[11px] text-slate-500 uppercase">{{ strtoupper($provider['environment']) }}</p>
                                </div>
                                <div class="flex flex-col items-end gap-1">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $provider['is_configured'] ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">
                                        {{ $provider['is_configured'] ? 'Configured' : 'Not Configured' }}
                                    </span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $provider['is_enabled'] ? 'bg-blue-100 text-blue-700' : 'bg-slate-100 text-slate-600' }}">
                                        {{ $provider['is_enabled'] ? 'Enabled' : 'Disabled' }}
                                    </span>
                                    @if (($provider['test_status'] ?? 'testing_required') === 'testing_required')
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600">Testing Required</span>
                                    @endif
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-slate-600 mb-1">Environment</label>
                                <select wire:model="authProviderForms.{{ $pKey }}.environment" class="w-full rounded-lg border-slate-300 text-xs">
                                    <option value="sandbox">Sandbox</option>
                                    <option value="production">Production</option>
                                </select>
                            </div>

                            @if ($pKey === 'whatsapp_otp')
                                <div>
                                    <label class="block text-xs font-medium text-slate-600 mb-1">Phone Number ID</label>
                                    <input type="text" wire:model="authProviderForms.whatsapp_otp.phone_number_id" placeholder="Phone Number ID" class="w-full rounded-lg border-slate-300 text-xs" />
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-600 mb-1">Business Account ID (Optional)</label>
                                    <input type="text" wire:model="authProviderForms.whatsapp_otp.business_account_id" placeholder="Business Account ID" class="w-full rounded-lg border-slate-300 text-xs" />
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <label class="block text-xs font-medium text-slate-600 mb-1">Template Name</label>
                                        <input type="text" wire:model="authProviderForms.whatsapp_otp.template_name" placeholder="Approved Template" class="w-full rounded-lg border-slate-300 text-xs" />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-slate-600 mb-1">Language</label>
                                        <input type="text" wire:model="authProviderForms.whatsapp_otp.template_language" placeholder="en_US" class="w-full rounded-lg border-slate-300 text-xs" />
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-600 mb-1">Access Token <span class="text-slate-400 font-mono">{{ $provider['masked_fields']['access_token'] ?? 'Not set' }}</span></label>
                                    <input type="password" wire:model="authProviderForms.whatsapp_otp.access_token" placeholder="Leave blank to preserve existing" class="w-full rounded-lg border-slate-300 text-xs" />
                                </div>
                            @elseif ($pKey === 'msg91_otp')
                                <div>
                                    <label class="block text-xs font-medium text-slate-600 mb-1">Template ID</label>
                                    <input type="text" wire:model="authProviderForms.msg91_otp.template_id" placeholder="MSG91 Template ID" class="w-full rounded-lg border-slate-300 text-xs" />
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-600 mb-1">Sender ID (Optional)</label>
                                    <input type="text" wire:model="authProviderForms.msg91_otp.sender_id" placeholder="Sender ID" class="w-full rounded-lg border-slate-300 text-xs" />
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-600 mb-1">Auth Key <span class="text-slate-400 font-mono">{{ $provider['masked_fields']['auth_key'] ?? 'Not set' }}</span></label>
                                    <input type="password" wire:model="authProviderForms.msg91_otp.auth_key" placeholder="Leave blank to preserve existing" class="w-full rounded-lg border-slate-300 text-xs" />
                                </div>
                            @else
                                <div>
                                    <label class="block text-xs font-medium text-slate-600 mb-1">Firebase Project ID</label>
                                    <input type="text" wire:model="authProviderForms.firebase_otp.project_id" placeholder="Firebase Project ID" class="w-full rounded-lg border-slate-300 text-xs" />
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-600 mb-1">Web API Key (Optional) <span class="text-slate-400 font-mono">{{ $provider['masked_fields']['web_api_key'] ?? '' }}</span></label>
                                    <input type="password" wire:model="authProviderForms.firebase_otp.web_api_key" placeholder="Leave blank to preserve existing" class="w-full rounded-lg border-slate-300 text-xs" />
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-600 mb-1">Service Account JSON (Optional) <span class="text-slate-400 font-mono">{{ $provider['masked_fields']['service_account_json'] ?? '' }}</span></label>
                                    <textarea wire:model="authProviderForms.firebase_otp.service_account_json" rows="2" placeholder="Leave blank to preserve existing" class="w-full rounded-lg border-slate-300 text-xs"></textarea>
                                </div>
                            @endif

                            <button type="submit" class="w-full rounded-lg bg-[#092D55] hover:bg-[#061D36] text-white font-semibold px-4 py-2 text-xs cursor-pointer">
                                Save Configuration
                            </button>
                        </form>
                    @endforeach
                </div>
            </section>

            {{-- 2. Payment Gateways --}}
            <section class="bg-[#092D55] text-white rounded-2xl p-5 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="text-sm font-bold">Payment Gateways (PhonePe, Cashfree, Razorpay)</h2>
                    <p class="text-xs text-slate-300 mt-1">
                        Managed centrally in Payment Gateway Management with encrypted credentials, connection tests, and rollback history.
                    </p>
                </div>
                <a href="{{ route('admin.finance.gateway') }}" class="rounded-xl bg-[#FF7900] hover:bg-[#e56c00] px-4 py-2 text-xs font-semibold text-white">
                    Open Payment Gateway Management &rarr;
                </a>
            </section>

            {{-- 3. Notifications & Communication + 4. Maps & Location --}}
            @php($allIntegrations = $integrationsOverview['integrations'] ?? [])
            @foreach ([
                ['Notifications & Communication', ['email', 'firebase']],
                ['Maps & Location', ['google_maps']],
            ] as [$sectionTitle, $sectionKeys])
                <section class="space-y-4">
                    <h2 class="text-sm font-bold text-[#092D55]">{{ $sectionTitle }}</h2>
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                        @foreach ($sectionKeys as $key)
                            @if (isset($allIntegrations[$key]))
                                @php($item = $allIntegrations[$key])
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
                            @endif
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    @endif
</div>
