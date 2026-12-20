<div>
    @if ($isCompleted)
        <section class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-xs space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div>
                    <p class="text-[11px] font-extrabold uppercase tracking-wider text-[#FF6B00]">Rate Your Experience</p>
                    <h2 class="text-base sm:text-lg font-extrabold text-[#0A2540]">How was your service experience?</h2>
                </div>
                <span class="rounded-full bg-emerald-50 border border-emerald-200 px-3 py-1 text-[11px] font-bold text-emerald-700">
                    Work Completed
                </span>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-[#F8FAFC] border border-slate-100 p-3.5 text-xs">
                <div>
                    <p class="font-bold text-[#0A2540]">{{ $freshBooking->mistri?->name ?? 'Assigned Mistri' }}</p>
                    <p class="text-slate-500">{{ $freshBooking->service_name_snapshot }} &middot; <span class="font-mono font-semibold text-[#FF6B00]">{{ $freshBooking->booking_number }}</span></p>
                </div>
            </div>

            @if ($flashMessage)
                <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-semibold text-emerald-800">
                    {{ $flashMessage }}
                </div>
            @endif
            @if ($errorMessage)
                <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs font-semibold text-rose-700">
                    {{ $errorMessage }}
                </div>
            @endif

            @if ($existingReview)
                @php
                    $statusBadge = match ($existingReview->status) {
                        'approved' => ['Published', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
                        'rejected', 'flagged' => ['Hidden / Moderated', 'bg-rose-50 text-rose-700 border-rose-200'],
                        default => ['Pending Approval', 'bg-amber-50 text-amber-800 border-amber-200'],
                    };
                @endphp
                <div class="rounded-2xl bg-[#F8FAFC] border border-slate-200 p-4 sm:p-5 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm font-extrabold text-[#0A2540]">Thank you for your feedback.</p>
                        <span class="rounded-full border px-3 py-0.5 text-[11px] font-bold {{ $statusBadge[1] }}">
                            {{ $statusBadge[0] }}
                        </span>
                    </div>
                    <div class="flex items-center gap-1 text-lg" aria-label="{{ $existingReview->rating }} out of 5 stars">
                        @for ($i = 1; $i <= 5; $i++)
                            <span class="{{ $i <= $existingReview->rating ? 'text-[#FF6B00]' : 'text-slate-300' }}">★</span>
                        @endfor
                        <span class="ml-2 text-xs font-bold text-[#0A2540]">{{ $existingReview->rating }} / 5</span>
                    </div>
                    @if ($existingReview->comment)
                        <p class="text-xs sm:text-sm text-slate-700 leading-relaxed">{{ $existingReview->comment }}</p>
                    @endif
                    @if (in_array($existingReview->status, ['rejected', 'flagged'], true) && $existingReview->moderation_reason)
                        <p class="text-xs text-rose-700 font-medium">Moderation note: {{ $existingReview->moderation_reason }}</p>
                    @endif
                </div>
            @else
                <form wire:submit.prevent="submitReview" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-[#0A2540] mb-2">Select Stars *</label>
                        <div class="flex items-center gap-2">
                            @for ($star = 1; $star <= 5; $star++)
                                <button type="button"
                                    wire:click="setRating({{ $star }})"
                                    aria-label="Rate {{ $star }} star{{ $star > 1 ? 's' : '' }}"
                                    class="w-10 h-10 rounded-xl border text-xl flex items-center justify-center transition cursor-pointer {{ $rating >= $star ? 'bg-[#FFF1E6] border-[#FF6B00] text-[#FF6B00]' : 'bg-white border-slate-200 text-slate-300 hover:border-[#FF6B00]/50' }}">
                                    ★
                                </button>
                            @endfor
                            @if ($rating > 0)
                                <span class="text-xs font-bold text-[#0A2540] ml-2">{{ $rating }} / 5</span>
                            @endif
                        </div>
                        @error('rating') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <label for="review-comment" class="block text-xs font-bold text-[#0A2540]">Write Your Review *</label>
                            <span class="text-[11px] font-semibold text-slate-500">{{ mb_strlen($comment) }} / 1000</span>
                        </div>
                        <textarea id="review-comment"
                            rows="4"
                            wire:model.live.debounce.150ms="comment"
                            minlength="10"
                            maxlength="1000"
                            placeholder="Share your experience with the Mistri. What went well?"
                            class="w-full min-h-[115px] rounded-xl border border-slate-300 bg-[#F8FAFC] px-4 py-3 text-sm text-[#0A2540] placeholder:text-slate-400 transition focus:bg-white focus:border-[#FF6B00] focus:ring-2 focus:ring-[#FF6B00]/20 focus:outline-none"></textarea>
                        @error('comment') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>

                    <button type="submit"
                        wire:loading.attr="disabled"
                        wire:target="submitReview"
                        class="w-full sm:w-auto rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-6 py-3 text-xs sm:text-sm font-extrabold text-white shadow-xs transition cursor-pointer disabled:opacity-60">
                        <span wire:loading.remove wire:target="submitReview">Submit Review</span>
                        <span wire:loading wire:target="submitReview">Submitting...</span>
                    </button>
                </form>
            @endif
        </section>
    @endif
</div>
