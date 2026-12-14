<div class="space-y-5">
    <div>
        <h2 class="text-xl sm:text-2xl font-extrabold text-[#0A2540] tracking-tight">Customer Sign In</h2>
        <p class="mt-1 text-xs sm:text-sm text-[#64748B] leading-relaxed">
            Sign in to manage your bookings, saved addresses, and payment history.
        </p>
    </div>

    @if ($statusMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-3.5 py-2.5 text-xs font-semibold text-emerald-700">
            {{ $statusMessage }}
        </div>
    @endif

    @if (! $otpMandatory)
        @if ($showForgotPassword)
            <div class="rounded-2xl border border-[#FDE4C8] bg-[#FFF8F1] p-4 space-y-3">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-extrabold text-[#0A2540]">Password Recovery</h3>
                        <p class="mt-1 text-xs text-[#64748B] leading-relaxed">
                            Self-service password recovery via WhatsApp OTP is not yet enabled. To protect your account, passwords cannot be reset using a mobile number alone.
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2.5 pt-1">
                    <a href="{{ route('website.contact') }}"
                       class="inline-flex items-center justify-center rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-3.5 py-2 text-xs font-bold text-white transition">
                        Contact Support
                    </a>
                    <button type="button"
                            wire:click="toggleForgotPassword"
                            class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white hover:bg-slate-50 px-3.5 py-2 text-xs font-bold text-[#0A2540] transition cursor-pointer">
                        Back to Sign In
                    </button>
                </div>
            </div>
        @else
            <form wire:submit="loginWithPassword" class="space-y-4">
                <div>
                    <label for="customer-login-phone" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                        Mobile Number
                    </label>
                    <div class="flex items-center rounded-xl border border-slate-200 bg-[#F8FAFC] focus-within:border-[#FF6B00] focus-within:bg-white transition">
                        <span class="pl-3.5 pr-2.5 text-sm font-bold text-[#0A2540] border-r border-slate-200">+91</span>
                        <input id="customer-login-phone"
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
                    <div class="flex items-center justify-between mb-1.5">
                        <label for="customer-login-password" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600">
                            Password
                        </label>
                        <button type="button"
                                wire:click="toggleForgotPassword"
                                class="text-xs font-bold text-[#FF6B00] hover:underline cursor-pointer">
                            Forgot Password?
                        </button>
                    </div>
                    <div class="relative flex items-center rounded-xl border border-slate-200 bg-[#F8FAFC] focus-within:border-[#FF6B00] focus-within:bg-white transition">
                        <input id="customer-login-password"
                               type="password"
                               wire:model="password"
                               placeholder="Enter your password"
                               autocomplete="current-password"
                               class="w-full bg-transparent pl-3.5 pr-16 py-3 text-sm text-[#0A2540] placeholder:text-slate-400 focus:outline-none">
                        <button type="button"
                                onclick="const i = document.getElementById('customer-login-password'); const show = i.type === 'password'; i.type = show ? 'text' : 'password'; this.textContent = show ? 'Hide' : 'Show';"
                                class="absolute right-3 text-xs font-bold text-[#0A2540]/70 hover:text-[#FF6B00] cursor-pointer">
                            Show
                        </button>
                    </div>
                    @error('password')
                        <p class="mt-1.5 text-xs font-semibold text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <label class="inline-flex items-center gap-2 text-xs text-slate-600 cursor-pointer select-none">
                    <input type="checkbox" wire:model="remember" class="rounded border-slate-300 text-[#FF6B00] focus:ring-[#FF6B00]">
                    <span>Remember me</span>
                </label>

                <button type="submit"
                        wire:loading.attr="disabled"
                        class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-4 py-3 text-sm font-extrabold text-white shadow-sm transition cursor-pointer disabled:opacity-60">
                    <span wire:loading.remove wire:target="loginWithPassword">Login</span>
                    <span wire:loading wire:target="loginWithPassword">Signing in...</span>
                </button>
            </form>
        @endif
    @elseif (! $otpSent)
        <form wire:submit="sendOtp" class="space-y-4">
            <div>
                <label for="customer-login-phone" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                    Mobile Number
                </label>
                <div class="flex items-center rounded-xl border border-slate-200 bg-[#F8FAFC] focus-within:border-[#FF6B00] focus-within:bg-white transition">
                    <span class="pl-3.5 pr-2.5 text-sm font-bold text-[#0A2540] border-r border-slate-200">+91</span>
                    <input id="customer-login-phone"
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

            <button type="submit"
                    wire:loading.attr="disabled"
                    class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-4 py-3 text-sm font-extrabold text-white shadow-sm transition cursor-pointer disabled:opacity-60">
                <span wire:loading.remove wire:target="sendOtp">Send OTP</span>
                <span wire:loading wire:target="sendOtp">Sending OTP...</span>
            </button>
        </form>
    @else
        <form wire:submit="verifyOtp" class="space-y-4">
            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label for="customer-login-otp" class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-600">
                        Enter 6-Digit OTP
                    </label>
                    <button type="button" wire:click="resetOtpStep" class="text-xs font-bold text-[#FF6B00] hover:underline cursor-pointer">
                        Change Number
                    </button>
                </div>
                <input id="customer-login-otp"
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
            </div>

            <button type="submit"
                    wire:loading.attr="disabled"
                    class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-4 py-3 text-sm font-extrabold text-white shadow-sm transition cursor-pointer disabled:opacity-60">
                <span wire:loading.remove wire:target="verifyOtp">Verify &amp; Continue</span>
                <span wire:loading wire:target="verifyOtp">Verifying...</span>
            </button>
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
        New to Mistri Da?
        <a href="{{ route('register') }}" data-switch-auth-tab="register" class="font-bold text-[#FF6B00] hover:underline">
            Create an account
        </a>
    </div>
</div>
