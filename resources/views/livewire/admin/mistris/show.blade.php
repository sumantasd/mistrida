<div class="space-y-6">
    @php
        $profile = $mistri->mistriProfile;
        $vVal = $profile?->verification_status?->value ?? 'pending';
        $aVal = $mistri->status?->value ?? 'inactive';
        $vBadge = match ($vVal) {
            'verified' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'rejected' => 'bg-rose-50 text-rose-700 border-rose-200',
            default => 'bg-[#FFF4E8] text-[#FF7900] border-[#FDE4C8]',
        };
    @endphp

    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-xs font-medium text-slate-500">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a>
                <span class="mx-1">/</span>
                <a href="{{ route('admin.mistris.index') }}" class="hover:text-[#092D55]">Mistris</a>
                <span class="mx-1">/</span>
                <span class="text-[#092D55] font-semibold">{{ $profile?->provider_code ?? $mistri->name }}</span>
            </p>
            <div class="mt-2 flex flex-wrap items-center gap-3">
                <img src="{{ $profile ? $profile->avatarUrl() : \App\Support\MistriAvatar::url(null) }}" alt="{{ $mistri->name }}" class="w-12 h-12 rounded-xl object-cover border border-slate-200 bg-[#F4F7FB] shrink-0">
                <h1 class="text-xl sm:text-2xl font-bold text-[#092D55]">{{ $mistri->name }}</h1>
                <span class="rounded-full bg-[#092D55]/10 px-2.5 py-0.5 font-mono text-xs font-semibold text-[#092D55]">
                    {{ $profile?->provider_code }}
                </span>
                <span class="rounded-full border px-2.5 py-0.5 text-xs font-semibold {{ $vBadge }}">
                    KYC: {{ ucfirst($vVal) }}
                </span>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if ($profile && auth()->user()->can('mistris.verify'))
                <a href="{{ route('admin.kyc.show', $profile->id) }}"
                   class="rounded-xl bg-[#FF7900] px-4 py-2 text-sm font-semibold text-white hover:bg-[#e56d00]">
                    Review KYC
                </a>
            @endif
            <button type="button" wire:click="openEdit"
                    class="rounded-xl border border-[#092D55]/30 px-4 py-2 text-sm font-semibold text-[#092D55] hover:bg-[#092D55]/5 cursor-pointer">
                Edit Profile
            </button>
            @if ($aVal !== 'active')
                <button type="button" wire:click="confirmStatusChange('active')"
                        class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-semibold text-white cursor-pointer">
                    Activate
                </button>
            @else
                <button type="button" wire:click="confirmStatusChange('suspended')"
                        class="rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white cursor-pointer">
                    Suspend
                </button>
                <button type="button" wire:click="confirmStatusChange('inactive')"
                        class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 cursor-pointer">
                    Deactivate
                </button>
            @endif
        </div>
    </div>

    @if ($flashSuccess)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $flashSuccess }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Profile & Job Eligibility --}}
        <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
            <h2 class="text-base font-bold text-[#092D55]">Mistri Profile</h2>
            <dl class="space-y-2.5 text-sm">
                <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                    <dt class="text-slate-500">Phone</dt>
                    <dd class="font-mono text-slate-900">{{ $mistri->phone }}</dd>
                </div>
                <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                    <dt class="text-slate-500">Email</dt>
                    <dd class="text-slate-900">{{ $mistri->email ?? '—' }}</dd>
                </div>
                <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                    <dt class="text-slate-500">Account Status</dt>
                    <dd class="font-semibold text-slate-900">{{ ucfirst($aVal) }}</dd>
                </div>
                <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                    <dt class="text-slate-500">Job Acceptance</dt>
                    <dd class="font-semibold {{ $profile?->canAcceptJobs() ? 'text-emerald-700' : 'text-rose-700' }}">
                        {{ $profile?->canAcceptJobs() ? 'Eligible' : 'Blocked (Requires Active + Verified)' }}
                    </dd>
                </div>
                <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                    <dt class="text-slate-500">Experience</dt>
                    <dd class="text-slate-900">{{ $profile?->experience_years ?? 0 }} years</dd>
                </div>
                <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                    <dt class="text-slate-500">Service Area</dt>
                    <dd class="text-slate-900">{{ $profile?->service_area_summary ?? '—' }}</dd>
                </div>
                <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                    <dt class="text-slate-500">Verified By</dt>
                    <dd class="text-slate-700">{{ $profile?->verifiedBy?->name ?? '—' }}</dd>
                </div>
                <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                    <dt class="text-slate-500">Verified At</dt>
                    <dd class="text-slate-700">{{ $profile?->verified_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500 mb-1">Bio</dt>
                    <dd class="rounded-xl bg-[#F4F7FB] p-3 text-xs text-slate-700">{{ $profile?->bio ?? 'No bio provided.' }}</dd>
                </div>
            </dl>
        </div>

        {{-- Verification History & Future Modules --}}
        <div class="lg:col-span-2 space-y-6">
            <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs">
                <h2 class="text-base font-bold text-[#092D55] mb-3">Verification History</h2>
                @if (! $profile || $profile->verificationLogs->count() === 0)
                    <div class="rounded-xl bg-[#F4F7FB] p-5 text-center text-xs text-slate-500">
                        No verification review history recorded yet.
                    </div>
                @else
                    <ul class="divide-y divide-slate-100 text-xs">
                        @foreach ($profile->verificationLogs as $log)
                            <li class="py-2.5 flex items-start justify-between gap-3">
                                <div>
                                    <p class="font-semibold text-slate-900">
                                        {{ ucfirst($log->from_status ?? 'new') }} &rarr; {{ ucfirst($log->to_status) }}
                                    </p>
                                    <p class="text-slate-600">{{ $log->reason ?? '—' }}</p>
                                    <p class="text-slate-400 mt-0.5">By {{ $log->actor?->name ?? 'System' }}</p>
                                </div>
                                <span class="text-slate-500 shrink-0">{{ $log->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
                <h2 class="text-base font-bold text-[#092D55]">Categories, Skills, Availability &amp; Service Areas</h2>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                    <div class="rounded-xl bg-[#F4F7FB] p-3.5 border border-slate-200">
                        <p class="font-semibold text-[#092D55] mb-2">Assigned Categories</p>
                        @if (! $profile || $profile->categories->count() === 0)
                            <p class="text-slate-500">No categories assigned yet.</p>
                        @else
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($profile->categories as $cat)
                                    <span class="rounded-md bg-white border border-slate-200 px-2 py-0.5 font-medium text-slate-800">{{ $cat->name }}</span>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="rounded-xl bg-[#F4F7FB] p-3.5 border border-slate-200">
                        <p class="font-semibold text-[#092D55] mb-2">Assigned Skills</p>
                        @if (! $profile || $profile->skills->count() === 0)
                            <p class="text-slate-500">No skills assigned yet.</p>
                        @else
                            <ul class="space-y-1">
                                @foreach ($profile->skills as $sk)
                                    <li class="flex items-center justify-between gap-2">
                                        <span class="text-slate-800 font-medium">{{ $sk->name }} ({{ ucfirst($sk->pivot->proficiency_level) }})</span>
                                        <span class="rounded px-1.5 py-0.5 text-[10px] {{ $sk->pivot->is_verified_claim ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-200 text-slate-600' }}">
                                            {{ $sk->pivot->is_verified_claim ? 'Verified' : 'Unverified Claim' }}
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    <div class="rounded-xl bg-[#F4F7FB] p-3.5 border border-slate-200">
                        <p class="font-semibold text-[#092D55] mb-2">Weekly Availability (Asia/Kolkata)</p>
                        @if (! $profile || $profile->availabilities->count() === 0)
                            <p class="text-slate-500">No weekly schedule configured.</p>
                        @else
                            <ul class="space-y-1">
                                @foreach ($profile->availabilities as $slot)
                                    <li class="flex justify-between">
                                        <span>{{ \App\Models\MistriAvailability::DAYS[$slot->day_of_week] ?? $slot->day_of_week }}</span>
                                        <span class="font-mono">{{ $slot->start_time }} - {{ $slot->end_time }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    <div class="rounded-xl bg-[#F4F7FB] p-3.5 border border-slate-200">
                        <p class="font-semibold text-[#092D55] mb-2">Service Areas</p>
                        @if (! $profile || $profile->serviceAreas->count() === 0)
                            <p class="text-slate-500">No service areas assigned.</p>
                        @else
                            <ul class="space-y-1">
                                @foreach ($profile->serviceAreas as $sa)
                                    <li class="flex items-center justify-between gap-2">
                                        <span>{{ $sa->name }} ({{ $sa->city?->name }})</span>
                                        @if ($sa->pivot->is_primary)
                                            <span class="rounded bg-[#FF7900]/15 px-1.5 py-0.5 text-[10px] font-semibold text-[#FF7900]">Primary</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>

                <div class="rounded-xl bg-[#F4F7FB] border border-slate-200 p-3.5 text-xs flex flex-wrap items-center justify-between gap-2">
                    <span class="font-semibold text-[#092D55]">Performance Summary:</span>
                    <span>Jobs: {{ $profile?->total_jobs_completed ?? 0 }} &bull; Rating: {{ number_format((float) ($profile?->avg_rating ?? 0), 2) }} &bull; Reviews: {{ $profile?->total_reviews ?? 0 }}</span>
                    @if (! $bookingSummary['available'])
                        <span class="text-[#FF7900] font-medium">Full bookings breakdown available after Phase 6</span>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Edit Modal --}}
    @if ($showEditModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-lg rounded-2xl bg-white border border-slate-200 shadow-xl overflow-hidden">
                <div class="bg-[#092D55] px-6 py-4 flex items-center justify-between text-white">
                    <h3 class="text-base font-semibold">Edit Mistri Profile</h3>
                    <button type="button" wire:click="closeModals" class="text-slate-300 hover:text-white text-sm cursor-pointer">Close</button>
                </div>
                <form wire:submit="saveMistri" class="p-6 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Full Name</label>
                            <input type="text" wire:model="name" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                            @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Email</label>
                            <input type="email" wire:model="email" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                            @error('email') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Experience (Years)</label>
                            <input type="number" min="0" max="70" wire:model="experience_years" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                            @error('experience_years') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Service Area Summary</label>
                            <input type="text" wire:model="service_area_summary" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-600 mb-1">Bio</label>
                        <textarea wire:model="bio" rows="3" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-[#092D55] focus:outline-none"></textarea>
                    </div>
                    <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                        <input type="checkbox" wire:model="is_available" class="rounded border-slate-300 text-[#FF7900]">
                        <span>Available for jobs (enforced only when Active + Verified)</span>
                    </label>
                    <div class="pt-2 flex justify-end gap-3 border-t border-slate-100">
                        <button type="button" wire:click="closeModals" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 cursor-pointer">Cancel</button>
                        <button type="submit" class="rounded-xl bg-[#FF7900] px-4 py-2 text-sm font-semibold text-white hover:bg-[#e56d00] cursor-pointer">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if ($showStatusConfirmModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white border border-slate-200 shadow-xl p-6 space-y-4">
                <h3 class="text-lg font-semibold text-[#092D55]">Confirm Account Status</h3>
                <p class="text-sm text-slate-600">
                    Change <span class="font-semibold text-slate-900">{{ $mistri->name }}</span> to
                    <span class="font-semibold text-slate-900">{{ ucfirst($statusTargetValue) }}</span>?
                </p>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" wire:click="closeModals" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 cursor-pointer">Cancel</button>
                    <button type="button" wire:click="executeStatusChange" class="rounded-xl bg-[#FF7900] px-4 py-2 text-sm font-semibold text-white hover:bg-[#e56d00] cursor-pointer">Confirm</button>
                </div>
            </div>
        </div>
    @endif
</div>
