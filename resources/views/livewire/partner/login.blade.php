<div class="space-y-5">
    <div>
        <h2 class="text-xl sm:text-2xl font-extrabold text-[#082B46] tracking-tight">Partner Sign In</h2>
        <p class="mt-1 text-xs sm:text-sm text-[#64748B] leading-relaxed">
            Sign in to manage your services, bookings, earnings, and payouts.
        </p>
    </div>

    @if ($statusMessage)
        <div class="rounded-[12px] bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-semibold text-emerald-700">
            {{ $statusMessage }}
        </div>
    @endif

    @if (! $otpMandatory)
        @if ($showForgotPassword)
            <div class="rounded-2xl border border-[#FDE4C8] bg-[#FFF8F1] p-4 space-y-3">
                <h2 class="text-sm font-extrabold text-[#0A2540]">Partner Password Recovery</h2>
                <p class="text-xs text-slate-600 leading-relaxed">
                    Self-service password recovery via WhatsApp OTP is not yet configured. To protect your partner account, passwords cannot be reset with a mobile number alone.
                </p>
                <div class="flex flex-wrap items-center gap-2.5 pt-1">
                    <a href="{{ app(\App\Services\BusinessContactService::class)->get()['email_href'] }}"
                       class="rounded-[12px] bg-[#FF6B00] hover:bg-[#e55f00] px-4 py-2 text-xs font-bold text-white transition">
                        Contact Partner Support
                    </a>
                    <button type="button"
                            wire:click="toggleForgotPassword"
                            class="rounded-[12px] border border-slate-200 bg-white hover:bg-slate-50 px-4 py-2 text-xs font-bold text-[#0A2540] cursor-pointer">
                        Back to Sign In
                    </button>
                </div>
            </div>
        @else
            <form wire:submit="loginWithPassword" class="space-y-4">
                <div>
                    <label for="partner-login-phone" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                        Mobile Number
                    </label>
                    <div class="flex items-center rounded-[12px] border border-slate-200 bg-[#F8FAFC] focus-within:border-[#FF6B00] focus-within:bg-white transition">
                        <span class="pl-3.5 pr-2.5 text-sm font-bold text-[#0A2540] border-r border-slate-200">+91</span>
                        <input id="partner-login-phone"
                               type="tel"
                               wire:model="phone"
                               placeholder="Enter 10-digit mobile number"
                               autocomplete="tel"
                               class="w-full bg-transparent px-3 py-3 text-sm text-[#0A2540] focus:outline-none">
                    </div>
                    @error('phone') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label for="partner-login-password" class="block text-xs font-bold uppercase tracking-wider text-slate-600">
                            Password
                        </label>
                        <button type="button" wire:click="toggleForgotPassword" class="text-xs font-bold text-[#FF6B00] hover:underline cursor-pointer">
                            Forgot Password?
                        </button>
                    </div>
                    <div class="relative flex items-center rounded-[12px] border border-slate-200 bg-[#F8FAFC] focus-within:border-[#FF6B00] focus-within:bg-white transition">
                        <input id="partner-login-password"
                               type="password"
                               wire:model="password"
                               placeholder="Enter your password"
                               autocomplete="current-password"
                               class="w-full bg-transparent pl-3.5 pr-16 py-3 text-sm text-[#0A2540] focus:outline-none">
                        <button type="button"
                                onclick="const i = document.getElementById('partner-login-password'); const s = i.type === 'password'; i.type = s ? 'text' : 'password'; this.textContent = s ? 'Hide' : 'Show';"
                                class="absolute right-3 text-xs font-bold text-[#0A2540]/70 hover:text-[#FF6B00] cursor-pointer">
                            Show
                        </button>
                    </div>
                    @error('password') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
                </div>

                <label class="inline-flex items-center gap-2 text-xs text-slate-600 cursor-pointer select-none">
                    <input type="checkbox" wire:model="remember" class="rounded border-slate-300 text-[#FF6B00] focus:ring-[#FF6B00]">
                    <span>Remember me</span>
                </label>

                <button type="submit"
                        wire:loading.attr="disabled"
                        class="w-full rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-4 py-3 text-sm font-extrabold text-white shadow-sm transition cursor-pointer disabled:opacity-60">
                    <span wire:loading.remove wire:target="loginWithPassword">Login</span>
                    <span wire:loading wire:target="loginWithPassword">Signing in...</span>
                </button>
            </form>
        @endif
    @elseif (! $otpSent)
        <form wire:submit="sendOtp" class="space-y-4">
            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Registered Mobile Number</label>
                <div class="flex items-center rounded-[12px] border border-slate-200 bg-[#F8FAFC] focus-within:border-[#FF6B00] focus-within:bg-white transition">
                    <span class="pl-3.5 pr-2 text-sm font-bold text-[#0A2540] border-r border-slate-200">+91</span>
                    <input type="tel" wire:model="phone" placeholder="10-digit mobile number" class="w-full bg-transparent px-3 py-3 text-sm text-[#0A2540] focus:outline-none">
                </div>
                @error('phone') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="w-full rounded-[12px] bg-[#FF6B00] hover:bg-[#e55f00] px-4 py-3 text-sm font-bold text-white transition cursor-pointer">
                Send OTP
            </button>
        </form>
    @else
        <form wire:submit="verifyOtp" class="space-y-4">
            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Enter 6-Digit OTP</label>
                <input type="text" wire:model="otp" inputmode="numeric" maxlength="8" placeholder="Enter OTP" class="w-full rounded-[12px] border border-slate-200 bg-[#F8FAFC] px-4 py-3 text-center text-lg font-extrabold tracking-[0.25em] text-[#0A2540] focus:border-[#FF6B00] focus:outline-none">
                @error('otp') <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="w-full rounded-[12px] bg-[#FF6B00] hover:bg-[#e55f00] px-4 py-3 text-sm font-bold text-white transition cursor-pointer">
                Verify &amp; Sign In
            </button>
        </form>
    @endif

    <div class="pt-4 border-t border-slate-100 text-center text-xs text-[#64748B]">
        New to Mistri Da?
        <a href="{{ route('partner.register') }}"
           data-switch-auth-tab="register"
           class="font-bold text-[#FF6B00] hover:underline">Create an account</a>
    </div>
</div>
