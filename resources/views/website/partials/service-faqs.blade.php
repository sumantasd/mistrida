@if (($faqs ?? collect())->isNotEmpty())
    <section class="rounded-2xl bg-white border border-slate-200/80 shadow-xs p-4 sm:p-6 space-y-3">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h2 class="text-base sm:text-xl font-extrabold text-[#0A2540]">Frequently Asked Questions</h2>
                <p class="text-[11px] sm:text-sm text-slate-500 mt-0.5">Helpful answers about scope, Mistri-specific pricing, and booking.</p>
            </div>
        </div>
        <div class="divide-y divide-slate-100">
            @foreach ($faqs as $faq)
                <details class="group py-2.5 sm:py-3.5 first:pt-1 last:pb-1">
                    <summary class="flex items-center justify-between gap-3 cursor-pointer list-none text-xs sm:text-base font-bold text-[#0A2540] hover:text-[#FF6B00] transition">
                        <span>{{ $faq->question }}</span>
                        <span class="w-6 h-6 rounded-full bg-slate-100 group-open:bg-[#FF6B00]/10 text-[#0A2540] group-open:text-[#FF6B00] flex items-center justify-center shrink-0 text-xs font-extrabold transition group-open:rotate-45">+</span>
                    </summary>
                    <p class="mt-2 text-xs sm:text-sm text-slate-600 leading-relaxed pr-4 sm:pr-6">{{ $faq->answer }}</p>
                </details>
            @endforeach
        </div>
    </section>
@endif
