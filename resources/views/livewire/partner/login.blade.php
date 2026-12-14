<div class="max-w-md mx-auto bg-white rounded-[16px] border border-slate-200 shadow-sm p-6 sm:p-8 space-y-5">
    <div>
        <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-[#FF6B00]/10 text-[#FF6B00] text-[11px] font-bold uppercase tracking-wider">Partner Portal</span>
        <h1 class="mt-2 text-xl sm:text-2xl font-extrabold text-[#0A2540]">Partner Login</h1>
        <p class="mt-1 text-xs sm:text-sm text-slate-600">Sign in with your registered mobile number and OTP.</p>
    </div>

    @if ($statusMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-3.5 py-2.5 text-xs font-medium text-emerald-800">
            {{ $statusMessage }}
        </div>
    @endif

    <div class="space-y-4">
        <div>
            <label for="partner-login-phone" class="block text-xs font-bold text-[#0A2540] mb-1.5">Mobile Number</label>
            <input
                id="partner-login-phone"
                type="tel"
                wire:model="phone"
                placeholder="10-digit mobile number"
                class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm text-[#0A2540] focus:border-[#FF6B00] focus:ring-[#FF6B00]"
                @disabled($otpSent)
            />
            @error('phone') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
        </div>

        @if (! $otpSent)
            <button
                type="button"
                wire:click="sendOtp"
                wire:loading.attr="disabled"
                class="w-full rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-5 py-3 text-sm font-bold text-white shadow-xs transition cursor-pointer"
            >
                Send OTP
            </button>
        @else
            <div>
                <label for="partner-login-otp" class="block text-xs font-bold text-[#0A2540] mb-1.5">Enter OTP</label>
                <input
                    id="partner-login-otp"
                    type="text"
                    wire:model="otp"
                    placeholder="6-digit OTP"
                    class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm text-[#0A2540] focus:border-[#FF6B00] focus:ring-[#FF6B00]"
                />
                @error('otp') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div class="flex flex-col sm:flex-row gap-2.5">
                <button
                    type="button"
                    wire:click="verifyOtp"
                    wire:loading.attr="disabled"
                    class="flex-1 rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-5 py-3 text-sm font-bold text-white shadow-xs transition cursor-pointer"
                >
                    Verify &amp; Sign In
                </button>
                <button
                    type="button"
                    wire:click="sendOtp"
                    class="rounded-[12px] border border-slate-200 px-4 py-3 text-xs font-bold text-[#0A2540] hover:bg-slate-50 cursor-pointer"
                >
                    Resend
                </button>
            </div>
        @endif
    </div>

    <div class="pt-3 border-t border-slate-100 text-center text-xs text-slate-600">
        New to Mistri Da?
        <a href="{{ route('partner.register') }}" class="font-bold text-[#FF6B00] hover:underline">Register as a Partner</a>
    </div>
</div>
