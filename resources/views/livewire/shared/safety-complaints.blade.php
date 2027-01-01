<div class="max-w-4xl mx-auto px-4 sm:px-6 py-6 space-y-6">
    <div class="space-y-1">
        <h1 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">Safety &amp; Complaints</h1>
        <p class="text-xs sm:text-sm text-slate-600">Report misconduct, harassment, or safety concerns linked to a booking.</p>
    </div>

    {{-- Emergency Notice --}}
    <div class="rounded-2xl border border-rose-300 bg-rose-50 p-4 flex items-start gap-3">
        <svg class="w-5 h-5 text-rose-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
        </svg>
        <p class="text-xs sm:text-sm font-semibold text-rose-900 leading-relaxed">
            If you are in immediate danger, move to a safe location and contact local emergency services or police directly. Do not wait for a response from the platform.
        </p>
    </div>

    @if ($flashMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs sm:text-sm font-semibold text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs sm:text-sm font-semibold text-rose-800">{{ $errorMessage }}</div>
    @endif

    {{-- Submit a Complaint --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
        <h2 class="text-base font-extrabold text-[#0A2540]">Submit a Complaint</h2>

        <form wire:submit="submitComplaint" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Select Booking *</label>
                    <select wire:model.live="bookingId" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-xs sm:text-sm">
                        <option value="">Choose an eligible booking...</option>
                        @foreach ($eligibleBookings as $eb)
                            <option value="{{ $eb->id }}">{{ $eb->booking_number }} — {{ $eb->service_name_snapshot }}</option>
                        @endforeach
                    </select>
                    @error('bookingId') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="block text-xs font-bold text-[#0A2540] mb-1">Complaint Category *</label>
                    <select wire:model="category" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-xs sm:text-sm">
                        @foreach (\App\Services\Admin\SupportManagementService::SAFETY_CATEGORIES as $catKey => $catLabel)
                            <option value="{{ $catKey }}">{{ $catLabel }}</option>
                        @endforeach
                    </select>
                    @error('category') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                </div>
            </div>

            @if ($selectedBooking && $otherPartyName)
                <div class="rounded-xl bg-[#F4F7FB] border border-slate-200 px-4 py-2.5 text-xs text-[#0A2540]">
                    <span class="font-bold">Reported {{ $roleLabel }}:</span> {{ $otherPartyName }}
                    <span class="text-slate-500 ml-2">({{ $selectedBooking->booking_number }})</span>
                </div>
            @endif

            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">Detailed Description *</label>
                <textarea wire:model="description" rows="4" placeholder="Describe what happened clearly (minimum 10 characters)..." class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-xs sm:text-sm"></textarea>
                @error('description') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
            </div>

            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">Photo / Video Evidence (Optional)</label>
                <input type="file" wire:model="attachments" multiple accept=".jpg,.jpeg,.png,.webp,.mp4,.mov,.webm" class="block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-[#FFF1E6] file:px-3 file:py-2 file:text-xs file:font-bold file:text-[#FF6B00]" />
                <p class="text-[11px] text-slate-500 mt-1">Allowed: JPG, PNG, WEBP, MP4, MOV, WEBM (max 20 MB per file).</p>
                @error('attachments.*') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
            </div>

            <button type="submit" wire:loading.attr="disabled" class="rounded-xl bg-[#FF6B00] hover:bg-[#e56d00] disabled:opacity-60 text-white font-bold px-5 py-2.5 text-xs sm:text-sm cursor-pointer transition">
                <span wire:loading.remove wire:target="submitComplaint">Submit Complaint</span>
                <span wire:loading wire:target="submitComplaint">Submitting...</span>
            </button>
        </form>
    </div>

    {{-- My Complaints --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
        <h2 class="text-base font-extrabold text-[#0A2540]">My Complaints</h2>

        @if ($complaints->isEmpty())
            <p class="text-xs sm:text-sm text-slate-500">You have not submitted any safety complaints.</p>
        @else
            <div class="space-y-3">
                @foreach ($complaints as $cmp)
                    <div class="rounded-xl border border-slate-200 p-4 space-y-2 text-xs sm:text-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-extrabold text-[#0A2540]">{{ $cmp->complaint_code ?? $cmp->ticket_number }}</span>
                            <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold bg-[#FFF1E6] text-[#FF6B00]">
                                {{ $cmp->safetyStatusLabel() }}
                            </span>
                        </div>
                        <div class="text-xs text-slate-600 flex flex-wrap gap-x-4 gap-y-1">
                            <span><strong>Booking:</strong> {{ $cmp->booking?->booking_number ?? '—' }}</span>
                            <span><strong>Category:</strong> {{ \App\Services\Admin\SupportManagementService::SAFETY_CATEGORIES[$cmp->category] ?? $cmp->category }}</span>
                            <span><strong>Submitted:</strong> {{ $cmp->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</span>
                        </div>
                        <p class="text-xs text-slate-700 leading-relaxed">{{ $cmp->description }}</p>
                        @if ($cmp->resolution_notes)
                            <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-3 py-2 text-xs text-emerald-900">
                                <strong>Resolution Remarks:</strong> {{ $cmp->resolution_notes }}
                            </div>
                        @endif
                        @if ($cmp->attachments->isNotEmpty())
                            <div class="flex flex-wrap gap-2 pt-1">
                                @foreach ($cmp->attachments as $att)
                                    <a href="{{ route($attachmentRouteName, $att->id) }}" target="_blank" class="rounded-lg border border-slate-200 px-2.5 py-1 text-[11px] font-semibold text-[#0A2540] hover:border-[#FF6B00]">
                                        Evidence: {{ $att->original_name }}
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
