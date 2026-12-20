<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <div>
            <h1 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">Customer Reviews</h1>
            <p class="text-xs sm:text-sm text-slate-600">Approved ratings and feedback from completed customer bookings.</p>
        </div>
        <div class="rounded-[12px] bg-white border border-slate-200 px-4 py-2 text-xs font-bold text-[#0A2540]">
            Rating: {{ $profile->total_reviews > 0 ? number_format((float) $profile->avg_rating, 1).' / 5 ('.$profile->total_reviews.' reviews)' : 'No reviews yet' }}
        </div>
    </div>

    <div class="space-y-3">
        @forelse ($reviews as $review)
            <article class="rounded-[16px] bg-white border border-slate-200 p-4 sm:p-5 shadow-xs space-y-1.5">
                <div class="flex items-center justify-between gap-2 text-xs">
                    <span class="font-extrabold text-[#0A2540]">
                        {{ $review->customer?->name ?? 'Verified Customer' }} &middot; {{ $review->service?->name }}
                        @if ($review->booking?->booking_number)
                            <span class="font-mono text-[#FF6B00] ml-1">{{ $review->booking->booking_number }}</span>
                        @endif
                    </span>
                    <span class="font-extrabold text-[#FF6B00] shrink-0">{{ $review->rating }} / 5 ★</span>
                </div>
                <p class="text-xs sm:text-sm text-slate-600">{{ $review->comment }}</p>
                <p class="text-[11px] text-slate-400">{{ $review->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</p>
            </article>
        @empty
            <div class="rounded-[16px] bg-white border border-slate-200 p-8 text-center text-xs sm:text-sm text-slate-500">
                No approved customer reviews yet.
            </div>
        @endforelse
    </div>

    <div>{{ $reviews->links() }}</div>
</div>
