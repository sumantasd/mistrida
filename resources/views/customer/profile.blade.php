@extends('layouts.website')

@section('content')
    @php
        $user = auth()->user();
        $initials = \App\Support\CustomerAvatar::initials($user);
        $avatarUrl = \App\Support\CustomerAvatar::url($user);
    @endphp

    <div class="bg-[#F5F8FC] border-t border-slate-100 min-h-[70vh]">
        {{-- MOBILE APP-LIKE PROFILE (< 1024px) --}}
        <div class="lg:hidden px-4 py-4 space-y-4">
            {{-- Compact Mobile Identity Card --}}
            <section class="rounded-2xl bg-[#0A2540] text-white p-4 shadow-sm flex items-center gap-3.5 relative overflow-hidden">
                <div class="w-13 h-13 rounded-2xl bg-[#FF6B00] text-white flex items-center justify-center text-lg font-extrabold shrink-0 overflow-hidden shadow-xs">
                    @if ($avatarUrl)
                        <img src="{{ $avatarUrl }}" alt="{{ $user?->name }}" class="w-full h-full object-cover">
                    @else
                        <span>{{ $initials }}</span>
                    @endif
                </div>
                <div class="min-w-0 flex-1">
                    <h1 class="text-base font-extrabold truncate leading-tight">{{ $user?->name }}</h1>
                    <p class="text-xs text-white/85 mt-0.5 truncate">{{ $user?->phone ?: $user?->email }}</p>
                    @if ($user?->email && $user?->phone)
                        <p class="text-[11px] text-white/65 truncate mt-0.5">{{ $user->email }}</p>
                    @endif
                </div>
                <a href="{{ route('customer.profile.edit') }}"
                   class="shrink-0 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-3 py-2 text-xs font-bold text-white shadow-xs transition">
                    Edit Profile
                </a>
            </section>

            {{-- Group 1: ACCOUNT --}}
            <div class="space-y-1.5">
                <p class="px-1 text-[11px] font-extrabold uppercase tracking-wider text-[#64748B]">Account</p>
                <section class="bg-white rounded-2xl border border-slate-200/80 divide-y divide-slate-100 shadow-2xs overflow-hidden">
                    <a href="{{ route('customer.dashboard') }}" class="min-h-[68px] px-4 py-3 flex items-center justify-between gap-3 active:bg-slate-50 transition">
                        <div class="flex items-center gap-3.5 min-w-0">
                            <span class="w-10 h-10 rounded-xl bg-[#FFF1E6] text-[#FF6B00] flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <rect x="3" y="4" width="18" height="18" rx="2"/>
                                    <path stroke-linecap="round" d="M16 2v4M8 2v4M3 10h18"/>
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <p class="text-sm font-bold text-[#172B45]">My Bookings</p>
                                <p class="text-[11px] text-[#64748B] truncate">Track active, completed &amp; past services</p>
                            </div>
                        </div>
                        <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                        </svg>
                    </a>

                    <a href="{{ route('customer.addresses') }}" class="min-h-[68px] px-4 py-3 flex items-center justify-between gap-3 active:bg-slate-50 transition">
                        <div class="flex items-center gap-3.5 min-w-0">
                            <span class="w-10 h-10 rounded-xl bg-slate-100 text-[#0A2540] flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <p class="text-sm font-bold text-[#172B45]">Saved Addresses</p>
                                <p class="text-[11px] text-[#64748B] truncate">Home, Work &amp; service locations</p>
                            </div>
                        </div>
                        <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                        </svg>
                    </a>

                    <a href="{{ route('customer.payments') }}" class="min-h-[68px] px-4 py-3 flex items-center justify-between gap-3 active:bg-slate-50 transition">
                        <div class="flex items-center gap-3.5 min-w-0">
                            <span class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <p class="text-sm font-bold text-[#172B45]">Payment History</p>
                                <p class="text-[11px] text-[#64748B] truncate">Pay on Service bills &amp; receipts</p>
                            </div>
                        </div>
                        <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                        </svg>
                    </a>
                </section>
            </div>

            {{-- Group 2: DISCOVER --}}
            <div class="space-y-1.5">
                <p class="px-1 text-[11px] font-extrabold uppercase tracking-wider text-[#64748B]">Discover</p>
                <section class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
                    <a href="{{ route('website.offers') }}" class="min-h-[68px] px-4 py-3 flex items-center justify-between gap-3 active:bg-slate-50 transition">
                        <div class="flex items-center gap-3.5 min-w-0">
                            <span class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/>
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <p class="text-sm font-bold text-[#172B45]">Offers &amp; Coupons</p>
                                <p class="text-[11px] text-[#64748B] truncate">Active promo codes &amp; savings</p>
                            </div>
                        </div>
                        <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                        </svg>
                    </a>
                </section>
            </div>

            {{-- Group 3: SUPPORT --}}
            <div class="space-y-1.5">
                <p class="px-1 text-[11px] font-extrabold uppercase tracking-wider text-[#64748B]">Support</p>
                <section class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
                    <a href="{{ route('website.contact') }}" class="min-h-[68px] px-4 py-3 flex items-center justify-between gap-3 active:bg-slate-50 transition">
                        <div class="flex items-center gap-3.5 min-w-0">
                            <span class="w-10 h-10 rounded-xl bg-blue-50 text-blue-700 flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 5.636l-3.536 3.536m0 5.656l3.536 3.536M9.172 9.172L5.636 5.636m3.536 9.192l-3.536 3.536M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-5 0a4 4 0 11-8 0 4 4 0 018 0z"/>
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <p class="text-sm font-bold text-[#172B45]">Help &amp; Support</p>
                                <p class="text-[11px] text-[#64748B] truncate">Get assistance from Mistri Da support</p>
                            </div>
                        </div>
                        <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                        </svg>
                    </a>
                </section>
            </div>

            {{-- Mobile Sign Out --}}
            <form method="POST" action="{{ route('logout') }}" class="pt-1">
                @csrf
                <button type="submit" class="w-full min-h-[48px] rounded-xl border border-rose-200 bg-white hover:bg-rose-50 active:bg-rose-100 px-4 py-3 text-sm font-bold text-rose-600 transition cursor-pointer">
                    Sign Out
                </button>
            </form>
        </div>

        {{-- DESKTOP PROFILE DASHBOARD (>= 1024px) --}}
        <div class="hidden lg:block max-w-[1220px] mx-auto px-6 lg:px-8 py-8 space-y-7">
            <nav class="hidden lg:flex text-xs text-[#64748B] items-center gap-1.5" aria-label="Breadcrumb">
                <a href="{{ route('website.home') }}" class="hover:text-[#0A2540]">Home</a>
                <span>&gt;</span>
                <span class="text-[#0A2540] font-semibold">My Profile</span>
            </nav>

            {{-- Profile Hero Card --}}
            <section class="rounded-[24px] bg-gradient-to-r from-[#0A2540] via-[#061F36] to-[#173B5A] text-white p-7 xl:p-8 shadow-md flex items-center justify-between gap-6 relative overflow-hidden">
                <div class="flex items-center gap-5 min-w-0 relative z-10">
                    <div class="w-20 h-20 rounded-2xl bg-[#FF6B00] text-white flex items-center justify-center text-2xl font-extrabold shrink-0 overflow-hidden shadow-md ring-4 ring-white/10">
                        @if ($avatarUrl)
                            <img src="{{ $avatarUrl }}" alt="{{ $user?->name }}" class="w-full h-full object-cover">
                        @else
                            <span>{{ $initials }}</span>
                        @endif
                    </div>
                    <div class="min-w-0">
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-[#FF6B00]/20 border border-[#FF6B00]/40 px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wider text-[#FF9B4D]">
                            Customer Account
                        </span>
                        <h1 class="mt-1.5 text-2xl xl:text-[28px] font-extrabold tracking-tight truncate">{{ $user?->name }}</h1>
                        <div class="mt-1.5 flex flex-wrap items-center gap-x-5 gap-y-1 text-sm text-white/85">
                            @if ($user?->phone)
                                <span class="inline-flex items-center gap-1.5">
                                    <svg class="w-4 h-4 text-[#FF6B00]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 002.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 01-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 00-1.091-.852H4.5A2.25 2.25 0 002.25 4.5v2.25z"/>
                                    </svg>
                                    <span>{{ $user->phone }}</span>
                                </span>
                            @endif
                            @if ($user?->email)
                                <span class="inline-flex items-center gap-1.5">
                                    <svg class="w-4 h-4 text-[#FF6B00]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75"/>
                                    </svg>
                                    <span>{{ $user->email }}</span>
                                </span>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="relative z-10 shrink-0 flex items-center gap-3">
                    <a href="{{ route('customer.profile.edit') }}"
                       class="inline-flex items-center justify-center gap-2 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 px-4 py-3 text-sm font-bold text-white transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/>
                        </svg>
                        <span>Edit Profile</span>
                    </a>
                    <a href="{{ route('website.services') }}"
                       class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-5 py-3 text-sm font-extrabold text-white shadow-sm transition">
                        <span>Book New Service</span>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/>
                        </svg>
                    </a>
                </div>
            </section>

            {{-- Account Dashboard Menu (2-Column Grid) --}}
            <section aria-label="Account Dashboard Menu" class="grid grid-cols-2 gap-4">
                <a href="{{ route('customer.dashboard') }}"
                   class="group bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs hover:shadow-md hover:border-[#FF6B00]/40 transition flex items-center justify-between gap-4">
                    <div class="flex items-center gap-4 min-w-0">
                        <span class="w-12 h-12 rounded-xl bg-[#FFF1E6] text-[#FF6B00] flex items-center justify-center shrink-0">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <rect x="3" y="4" width="18" height="18" rx="2"/>
                                <path stroke-linecap="round" d="M16 2v4M8 2v4M3 10h18"/>
                            </svg>
                        </span>
                        <div class="min-w-0">
                            <p class="text-base font-extrabold text-[#172B45] group-hover:text-[#0A2540]">My Bookings</p>
                            <p class="text-xs text-[#64748B] mt-0.5">Track active, completed, and past service requests</p>
                        </div>
                    </div>
                    <svg class="w-5 h-5 text-slate-400 group-hover:text-[#FF6B00] group-hover:translate-x-0.5 transition shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                    </svg>
                </a>

                <a href="{{ route('customer.addresses') }}"
                   class="group bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs hover:shadow-md hover:border-[#FF6B00]/40 transition flex items-center justify-between gap-4">
                    <div class="flex items-center gap-4 min-w-0">
                        <span class="w-12 h-12 rounded-xl bg-slate-100 text-[#0A2540] flex items-center justify-center shrink-0">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                        </span>
                        <div class="min-w-0">
                            <p class="text-base font-extrabold text-[#172B45] group-hover:text-[#0A2540]">Saved Addresses</p>
                            <p class="text-xs text-[#64748B] mt-0.5">Manage Home, Work, and default service locations</p>
                        </div>
                    </div>
                    <svg class="w-5 h-5 text-slate-400 group-hover:text-[#FF6B00] group-hover:translate-x-0.5 transition shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                    </svg>
                </a>

                <a href="{{ route('customer.payments') }}"
                   class="group bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs hover:shadow-md hover:border-[#FF6B00]/40 transition flex items-center justify-between gap-4">
                    <div class="flex items-center gap-4 min-w-0">
                        <span class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center shrink-0">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                            </svg>
                        </span>
                        <div class="min-w-0">
                            <p class="text-base font-extrabold text-[#172B45] group-hover:text-[#0A2540]">Payment History</p>
                            <p class="text-xs text-[#64748B] mt-0.5">View Pay on Service bills and payment receipts</p>
                        </div>
                    </div>
                    <svg class="w-5 h-5 text-slate-400 group-hover:text-[#FF6B00] group-hover:translate-x-0.5 transition shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                    </svg>
                </a>

                <a href="{{ route('website.offers') }}"
                   class="group bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs hover:shadow-md hover:border-[#FF6B00]/40 transition flex items-center justify-between gap-4">
                    <div class="flex items-center gap-4 min-w-0">
                        <span class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/>
                            </svg>
                        </span>
                        <div class="min-w-0">
                            <p class="text-base font-extrabold text-[#172B45] group-hover:text-[#0A2540]">Offers &amp; Coupons</p>
                            <p class="text-xs text-[#64748B] mt-0.5">Check active promo codes and seasonal savings</p>
                        </div>
                    </div>
                    <svg class="w-5 h-5 text-slate-400 group-hover:text-[#FF6B00] group-hover:translate-x-0.5 transition shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                    </svg>
                </a>

                <a href="{{ route('website.contact') }}"
                   class="col-span-2 group bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs hover:shadow-md hover:border-[#FF6B00]/40 transition flex items-center justify-between gap-4">
                    <div class="flex items-center gap-4 min-w-0">
                        <span class="w-12 h-12 rounded-xl bg-blue-50 text-blue-700 flex items-center justify-center shrink-0">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 5.636l-3.536 3.536m0 5.656l3.536 3.536M9.172 9.172L5.636 5.636m3.536 9.192l-3.536 3.536M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-5 0a4 4 0 11-8 0 4 4 0 018 0z"/>
                            </svg>
                        </span>
                        <div class="min-w-0">
                            <p class="text-base font-extrabold text-[#172B45] group-hover:text-[#0A2540]">Help &amp; Support</p>
                            <p class="text-xs text-[#64748B] mt-0.5">Need help with a booking? Contact Mistri Da support</p>
                        </div>
                    </div>
                    <svg class="w-5 h-5 text-slate-400 group-hover:text-[#FF6B00] group-hover:translate-x-0.5 transition shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                    </svg>
                </a>
            </section>

            {{-- Desktop Sign Out --}}
            <form method="POST" action="{{ route('logout') }}" class="flex justify-end">
                @csrf
                <button type="submit"
                        class="inline-flex items-center justify-center gap-2 rounded-xl border border-rose-200 bg-white hover:bg-rose-50 px-6 py-3 text-sm font-bold text-rose-600 shadow-2xs transition cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9"/>
                    </svg>
                    <span>Sign Out</span>
                </button>
            </form>
        </div>
    </div>
@endsection
