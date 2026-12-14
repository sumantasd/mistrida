@php
    $initialTab = ($initialTab ?? 'login') === 'register' ? 'register' : 'login';
    $heroImageUrl = asset('images/website/hero-technician.jpg');
@endphp

<section
    id="customer-auth-portal"
    data-initial-tab="{{ $initialTab }}"
    class="relative overflow-hidden bg-gradient-to-br from-[#F5F8FC] via-white to-[#EEF4FA] border-t border-slate-100"
>
    {{-- Bottom-left decorative navy & orange waves (desktop) --}}
    <svg class="hidden lg:block pointer-events-none absolute bottom-0 left-0 w-[460px] h-24 text-[#FF6B00] z-20" viewBox="0 0 460 96" fill="none" preserveAspectRatio="none" aria-hidden="true">
        <path d="M0 14C120 0 265 44 460 96H0V14Z" fill="currentColor"/>
    </svg>
    <svg class="hidden lg:block pointer-events-none absolute bottom-0 left-0 w-[420px] h-16 text-[#0A2540] z-20" viewBox="0 0 420 64" fill="none" preserveAspectRatio="none" aria-hidden="true">
        <path d="M0 12C115 2 245 32 420 64H0V12Z" fill="currentColor"/>
    </svg>

    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-5 sm:py-8 lg:py-12 relative z-10">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-center">

            {{-- LEFT COLUMN: Hero Illustration & Service Highlights --}}
            <div class="lg:col-span-7">
                {{-- Mobile Compact Hero --}}
                <div class="lg:hidden rounded-2xl overflow-hidden bg-[#0A2540] text-white shadow-md relative">
                    <img
                        src="{{ $heroImageUrl }}"
                        alt="Mistri Da verified home service professional"
                        class="w-full h-44 sm:h-52 object-cover object-[75%_20%]"
                    >
                    <div class="absolute inset-0 bg-gradient-to-r from-[#061F36]/95 via-[#0A2540]/80 to-[#0A2540]/20"></div>
                    <div class="absolute inset-0 p-4 sm:p-5 flex flex-col justify-center max-w-[78%]">
                        <span class="inline-flex w-fit items-center rounded-full bg-[#FF6B00]/20 border border-[#FF6B00]/40 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-[#FF9B4D]">
                            Mistri Da Home Services
                        </span>
                        <h1 class="mt-2 text-lg sm:text-xl font-extrabold leading-tight tracking-tight">
                            Book Trusted Home Professionals <span class="text-[#FF6B00]">in Minutes</span>
                        </h1>
                        <p class="mt-1 text-[11px] sm:text-xs text-white/80 leading-snug">
                            Find skilled and reliable professionals for all your home service needs.
                        </p>
                    </div>
                </div>

                {{-- Desktop Two-Column Hero Composition --}}
                <div class="hidden lg:block relative rounded-[24px] overflow-hidden border border-slate-200/70 bg-white shadow-[0_18px_45px_rgba(10,37,64,0.08)] min-h-[540px]">
                    <img
                        src="{{ $heroImageUrl }}"
                        alt="Mistri Da verified home service professional"
                        class="absolute inset-0 w-full h-full object-cover object-[78%_20%]"
                    >
                    <div class="absolute inset-0 bg-gradient-to-r from-[#F5F8FC] via-[#F5F8FC]/92 via-45% to-transparent"></div>

                    <div class="relative z-10 p-8 xl:p-10 max-w-[58%] flex flex-col justify-between min-h-[540px]">
                        <div class="space-y-4">
                            <h1 class="text-[34px] xl:text-[40px] font-extrabold text-[#0A2540] leading-[1.15] tracking-tight">
                                Book Trusted<br>
                                Home Professionals<br>
                                <span class="text-[#FF6B00]">in Minutes</span>
                            </h1>
                            <p class="text-sm xl:text-[15px] text-[#64748B] leading-relaxed max-w-sm">
                                Find skilled and reliable professionals for all your home service needs.
                            </p>
                        </div>

                        <div class="space-y-3 mt-8 pb-6">
                            <div class="flex items-center gap-3.5 rounded-2xl bg-white/95 backdrop-blur border border-slate-200/80 px-4 py-3 shadow-xs max-w-[290px]">
                                <span class="w-10 h-10 rounded-xl bg-[#FFF1E6] text-[#FF6B00] flex items-center justify-center shrink-0">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                        <rect x="3" y="4" width="18" height="18" rx="2"/>
                                        <path stroke-linecap="round" d="M16 2v4M8 2v4M3 10h18"/>
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 15l2 2 4-4"/>
                                    </svg>
                                </span>
                                <div class="min-w-0">
                                    <p class="text-xs font-extrabold text-[#0A2540]">Book a Service</p>
                                    <p class="text-[11px] font-medium text-[#64748B]">in a Few Clicks</p>
                                </div>
                            </div>

                            <div class="flex items-center gap-3.5 rounded-2xl bg-white/95 backdrop-blur border border-slate-200/80 px-4 py-3 shadow-xs max-w-[290px]">
                                <span class="w-10 h-10 rounded-xl bg-[#FFF1E6] text-[#FF6B00] flex items-center justify-center shrink-0">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/>
                                    </svg>
                                </span>
                                <div class="min-w-0">
                                    <p class="text-xs font-extrabold text-[#0A2540]">Verified &amp; Skilled</p>
                                    <p class="text-[11px] font-medium text-[#64748B]">Mistris</p>
                                </div>
                            </div>

                            <div class="flex items-center gap-3.5 rounded-2xl bg-white/95 backdrop-blur border border-slate-200/80 px-4 py-3 shadow-xs max-w-[290px]">
                                <span class="w-10 h-10 rounded-xl bg-[#FFF1E6] text-[#FF6B00] flex items-center justify-center shrink-0">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 4h11M6 9h11M11 4c3 0 5 2 5 5s-2 5-5 5H6l8 6"/>
                                    </svg>
                                </span>
                                <div class="min-w-0">
                                    <p class="text-xs font-extrabold text-[#0A2540]">Safe &amp; Hassle-free</p>
                                    <p class="text-[11px] font-medium text-[#64748B]">Experience</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- RIGHT COLUMN: Unified Authentication Card --}}
            <div class="lg:col-span-5">
                <div class="bg-white rounded-[22px] border border-slate-200/80 shadow-[0_20px_50px_rgba(10,37,64,0.10)] p-5 sm:p-7">

                    {{-- Segmented Login / Register Tabs --}}
                    <div role="tablist" aria-label="Authentication Mode" class="grid grid-cols-2 gap-1.5 rounded-full bg-[#F5F8FC] border border-slate-200/80 p-1">
                        <button
                            type="button"
                            role="tab"
                            data-auth-tab="login"
                            aria-selected="{{ $initialTab === 'login' ? 'true' : 'false' }}"
                            class="inline-flex items-center justify-center gap-2 rounded-full py-2.5 px-4 text-sm font-bold transition cursor-pointer {{ $initialTab === 'login' ? 'bg-[#0A2540] text-white shadow-sm' : 'text-[#0A2540] hover:bg-white/70' }}"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <circle cx="12" cy="8" r="4"/>
                                <path stroke-linecap="round" d="M4 20c1.5-4 5-6 8-6s6.5 2 8 6"/>
                            </svg>
                            <span>Login</span>
                        </button>

                        <button
                            type="button"
                            role="tab"
                            data-auth-tab="register"
                            aria-selected="{{ $initialTab === 'register' ? 'true' : 'false' }}"
                            class="inline-flex items-center justify-center gap-2 rounded-full py-2.5 px-4 text-sm font-bold transition cursor-pointer {{ $initialTab === 'register' ? 'bg-[#0A2540] text-white shadow-sm' : 'text-[#0A2540] hover:bg-white/70' }}"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/>
                                <circle cx="9" cy="7" r="4"/>
                                <path stroke-linecap="round" d="M19 8v6m3-3h-6"/>
                            </svg>
                            <span>Register</span>
                        </button>
                    </div>

                    {{-- Tab Panels --}}
                    <div class="mt-6">
                        <div data-auth-panel="login" class="{{ $initialTab === 'login' ? '' : 'hidden' }}">
                            <livewire:customer.login />
                        </div>

                        <div data-auth-panel="register" class="{{ $initialTab === 'register' ? '' : 'hidden' }}">
                            <livewire:customer.register />
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</section>

<script>
(() => {
    const root = document.getElementById('customer-auth-portal');
    if (!root) return;

    const tabs = Array.from(root.querySelectorAll('[data-auth-tab]'));
    const panels = Array.from(root.querySelectorAll('[data-auth-panel]'));
    const loginUrl = @json(route('login'));
    const registerUrl = @json(route('register'));

    function switchTab(target, updateHistory = true) {
        if (target !== 'login' && target !== 'register') return;

        tabs.forEach((btn) => {
            const active = btn.getAttribute('data-auth-tab') === target;
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
            btn.classList.toggle('bg-[#0A2540]', active);
            btn.classList.toggle('text-white', active);
            btn.classList.toggle('shadow-sm', active);
            btn.classList.toggle('text-[#0A2540]', !active);
            btn.classList.toggle('hover:bg-white/70', !active);
        });

        panels.forEach((panel) => {
            const active = panel.getAttribute('data-auth-panel') === target;
            panel.classList.toggle('hidden', !active);
        });

        if (updateHistory && window.history && typeof window.history.replaceState === 'function') {
            window.history.replaceState({}, '', target === 'register' ? registerUrl : loginUrl);
        }
    }

    tabs.forEach((btn) => {
        btn.addEventListener('click', () => {
            switchTab(btn.getAttribute('data-auth-tab'));
        });
    });

    root.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-switch-auth-tab]');
        if (!trigger) return;
        event.preventDefault();
        switchTab(trigger.getAttribute('data-switch-auth-tab'));
    });
})();
</script>
