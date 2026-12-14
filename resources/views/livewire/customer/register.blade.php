<div class="space-y-5">
    <div>
        <h2 class="text-xl sm:text-2xl font-extrabold text-[#0A2540] tracking-tight">Create Your Mistri Da Account</h2>
        <p class="mt-1 text-xs sm:text-sm text-[#64748B] leading-relaxed">
            Join Mistri Da and book trusted home professionals easily.
        </p>
    </div>

    @if ($statusMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-3.5 py-2.5 text-xs font-semibold text-emerald-700">
            {{ $statusMessage }}
        </div>
    @endif

    @if (! $otpMandatory)
        <form wire:submit="registerWithPassword" class="space-y-3.5">
            <div>
                <label for="customer-register-name" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                    Full Name
                </label>
                <input id="customer-register-name"
                       type="text"
                       wire:model="name"
                       placeholder="Enter your full name"
                       autocomplete="name"
                       class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm text-[#0A2540] placeholder:text-slate-400 focus:border-[#FF6B00] focus:bg-white focus:outline-none">
                @error('name')
                    <p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="customer-register-phone" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                    Mobile Number
                </label>
                <div class="flex items-center rounded-xl border border-slate-200 bg-[#F8FAFC] focus-within:border-[#FF6B00] focus-within:bg-white transition">
                    <span class="pl-3.5 pr-2.5 text-sm font-bold text-[#0A2540] border-r border-slate-200">+91</span>
                    <input id="customer-register-phone"
                           type="tel"
                           wire:model="phone"
                           placeholder="Enter 10-digit mobile number"
                           autocomplete="tel"
                           class="w-full bg-transparent px-3 py-2.5 text-sm text-[#0A2540] placeholder:text-slate-400 focus:outline-none">
                </div>
                @error('phone')
                    <p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="customer-register-email" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                    Email Address <span class="text-slate-400 font-normal normal-case">(Optional)</span>
                </label>
                <input id="customer-register-email"
                       type="email"
                       wire:model="email"
                       placeholder="you@example.com"
                       autocomplete="email"
                       class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2.5 text-sm text-[#0A2540] placeholder:text-slate-400 focus:border-[#FF6B00] focus:bg-white focus:outline-none">
                @error('email')
                    <p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="customer-register-password" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                        Password
                    </label>
                    <div class="relative flex items-center rounded-xl border border-slate-200 bg-[#F8FAFC] focus-within:border-[#FF6B00] focus-within:bg-white transition">
                        <input id="customer-register-password"
                               type="password"
                               wire:model="password"
                               placeholder="Min. 8 chars (letters & numbers)"
                               autocomplete="new-password"
                               class="w-full bg-transparent pl-3.5 pr-12 py-2.5 text-sm text-[#0A2540] placeholder:text-slate-400 focus:outline-none">
                        <button type="button"
                                onclick="const i = document.getElementById('customer-register-password'); const show = i.type === 'password'; i.type = show ? 'text' : 'password'; this.textContent = show ? 'Hide' : 'Show';"
                                class="absolute right-2.5 text-[11px] font-bold text-[#0A2540]/70 hover:text-[#FF6B00] cursor-pointer">
                            Show
                        </button>
                    </div>
                    @error('password')
                        <p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="customer-register-password-confirm" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                        Confirm Password
                    </label>
                    <div class="relative flex items-center rounded-xl border border-slate-200 bg-[#F8FAFC] focus-within:border-[#FF6B00] focus-within:bg-white transition">
                        <input id="customer-register-password-confirm"
                               type="password"
                               wire:model="password_confirmation"
                               placeholder="Re-enter password"
                               autocomplete="new-password"
                               class="w-full bg-transparent pl-3.5 pr-12 py-2.5 text-sm text-[#0A2540] placeholder:text-slate-400 focus:outline-none">
                        <button type="button"
                                onclick="const i = document.getElementById('customer-register-password-confirm'); const show = i.type === 'password'; i.type = show ? 'text' : 'password'; this.textContent = show ? 'Hide' : 'Show';"
                                class="absolute right-2.5 text-[11px] font-bold text-[#0A2540]/70 hover:text-[#FF6B00] cursor-pointer">
                            Show
                        </button>
                    </div>
                </div>
            </div>

            <button type="submit"
                    wire:loading.attr="disabled"
                    class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-4 py-3 text-sm font-extrabold text-white shadow-sm transition cursor-pointer disabled:opacity-60">
                <span wire:loading.remove wire:target="registerWithPassword">Create Account</span>
                <span wire:loading wire:target="registerWithPassword">Creating Account...</span>
            </button>
        </form>
    @elseif (! $otpSent)
        <form wire:submit="sendOtp" class="space-y-4">
            <div>
                <label for="customer-register-name" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                    Full Name
                </label>
                <input id="customer-register-name"
                       type="text"
                       wire:model="name"
                       placeholder="Enter your full name"
                       autocomplete="name"
                       class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-3 text-sm text-[#0A2540] placeholder:text-slate-400 focus:border-[#FF6B00] focus:bg-white focus:outline-none">
                @error('name')
                    <p class="mt-1.5 text-xs font-semibold text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="customer-register-phone" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                    Mobile Number
                </label>
                <div class="flex items-center rounded-xl border border-slate-200 bg-[#F8FAFC] focus-within:border-[#FF6B00] focus-within:bg-white transition">
                    <span class="pl-3.5 pr-2.5 text-sm font-bold text-[#0A2540] border-r border-slate-200">+91</span>
                    <input id="customer-register-phone"
                           type="tel"
                           wire:model="phone"
                           placeholder="Enter 10-digit mobile number"
                           autocomplete="tel"
                           class="w-full bg-transparent px-3 py-3 text-sm text-[#0A2540] placeholder:text-slate-400 focus:outline-none">
                </div>
                @error('phone')
                    <p class="mt-1.5 text-xs font-semibold text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="customer-register-email" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                    Email Address <span class="text-slate-400 font-normal normal-case">(Optional)</span>
                </label>
                <input id="customer-register-email"
                       type="email"
                       wire:model="email"
                       placeholder="you@example.com"
                       autocomplete="email"
                       class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-3 text-sm text-[#0A2540] placeholder:text-slate-400 focus:border-[#FF6B00] focus:bg-white focus:outline-none">
                @error('email')
                    <p class="mt-1.5 text-xs font-semibold text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit"
                    wire:loading.attr="disabled"
                    class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-4 py-3 text-sm font-extrabold text-white shadow-sm transition cursor-pointer disabled:opacity-60">
                <span wire:loading.remove wire:target="sendOtp">Send Verification OTP</span>
                <span wire:loading wire:target="sendOtp">Sending OTP...</span>
            </button>
        </form>
    @else
        <form wire:submit="verifyAndRegister" class="space-y-4">
            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label for="customer-register-otp" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600">
                        Enter 6-Digit OTP
                    </label>
                    <button type="button" wire:click="resetOtpStep" class="text-xs font-bold text-[#FF6B00] hover:underline cursor-pointer">
                        Edit Details
                    </button>
                </div>
                <input id="customer-register-otp"
                       type="text"
                       inputmode="numeric"
                       wire:model="otp"
                       maxlength="8"
                       placeholder="Enter OTP"
                       autocomplete="one-time-code"
                       class="w-full rounded-xl border border-slate-200 bg-[#F8FAFC] px-4 py-3 text-center text-lg font-extrabold tracking-[0.25em] text-[#0A2540] placeholder:tracking-normal placeholder:text-sm placeholder:font-normal focus:border-[#FF6B00] focus:bg-white focus:outline-none">
                @error('otp')
                    <p class="mt-1.5 text-xs font-semibold text-red-600">{{ $message }}</p>
                @enderror
                @error('phone')
                    <p class="mt-1.5 text-xs font-semibold text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit"
                    wire:loading.attr="disabled"
                    class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-4 py-3 text-sm font-extrabold text-white shadow-sm transition cursor-pointer disabled:opacity-60">
                <span wire:loading.remove wire:target="verifyAndRegister">Verify &amp; Create Account</span>
                <span wire:loading wire:target="verifyAndRegister">Creating Account...</span>
            </button>

            <div class="text-center">
                <button type="button" wire:click="resendOtp" class="text-xs font-bold text-[#0A2540] hover:text-[#FF6B00] cursor-pointer">
                    Resend OTP
                </button>
            </div>
        </form>
    @endif

    @if ($googleOAuthEnabled)
        <div class="relative py-1">
            <div class="absolute inset-0 flex items-center" aria-hidden="true">
                <div class="w-full border-t border-slate-200"></div>
            </div>
            <div class="relative flex justify-center text-[11px] font-bold uppercase tracking-wider">
                <span class="bg-white px-3 text-slate-400">OR</span>
            </div>
        </div>

        <a href="{{ route('auth.google') }}"
           class="w-full inline-flex items-center justify-center gap-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 px-4 py-2.5 text-sm font-bold text-[#0A2540] transition">
            <svg class="w-4 h-4" viewBox="0 0 24 24" aria-hidden="true">
                <path fill="#4285F4" d="M23.5 12.3c0-.8-.1-1.6-.2-2.3H12v4.5h6.5c-.3 1.5-1.1 2.8-2.4 3.6v3h3.9c2.3-2.1 3.5-5.2 3.5-8.8z"/>
                <path fill="#34A853" d="M12 24c3.2 0 6-1.1 8-3l-3.9-3c-1.1.7-2.5 1.2-4.1 1.2-3.1 0-5.8-2.1-6.8-5H1.2v3.1C3.2 21.3 7.3 24 12 24z"/>
                <path fill="#FBBC05" d="M5.2 14.2c-.2-.7-.4-1.4-.4-2.2s.2-1.5.4-2.2V6.7H1.2C.4 8.3 0 10.1 0 12s.4 3.7 1.2 5.3l4-3.1z"/>
                <path fill="#EA4335" d="M12 4.8c1.8 0 3.3.6 4.6 1.8l3.4-3.4C18 1.2 15.2 0 12 0 7.3 0 3.2 2.7 1.2 6.7l4 3.1c1-2.9 3.7-5 6.8-5z"/>
            </svg>
            <span>Continue with Google</span>
        </a>
    @endif

    <div class="pt-3 border-t border-slate-100 text-center text-xs text-slate-500">
        Already have an account?
        <a href="{{ route('login') }}" data-switch-auth-tab="login" class="font-bold text-[#FF6B00] hover:underline">
            Login
        </a>
    </div>
</div>
