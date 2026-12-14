<div class="space-y-6">
    <div>
        <h1 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">Partner Support</h1>
        <p class="text-xs sm:text-sm text-slate-600">Submit support requests and track responses from the Mistri Da team.</p>
    </div>

    @if ($flashMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-semibold text-emerald-800">{{ $flashMessage }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <form wire:submit="submitTicket" class="rounded-[16px] bg-white border border-slate-200 p-5 shadow-xs space-y-4">
            <h2 class="text-sm font-extrabold text-[#0A2540]">New Support Request</h2>
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">Category *</label>
                <select wire:model="category" class="w-full rounded-[12px] border border-slate-200 px-3 py-2 text-xs">
                    @foreach ($categories as $catKey => $catLabel)
                        <option value="{{ $catKey }}">{{ $catLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">Subject *</label>
                <input type="text" wire:model="subject" class="w-full rounded-[12px] border border-slate-200 px-3 py-2 text-xs" />
                @error('subject') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">Description *</label>
                <textarea rows="4" wire:model="description" class="w-full rounded-[12px] border border-slate-200 px-3 py-2 text-xs"></textarea>
                @error('description') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="w-full rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-4 py-2.5 text-xs font-bold text-white cursor-pointer">Submit Ticket</button>
        </form>

        <div class="lg:col-span-2 space-y-3">
            @forelse ($tickets as $ticket)
                <article class="rounded-[16px] bg-white border border-slate-200 p-4 sm:p-5 shadow-xs space-y-2">
                    <div class="flex items-center justify-between gap-2 text-xs">
                        <span class="font-extrabold text-[#0A2540]">{{ $ticket->ticket_number ?? '#'.$ticket->id }} &middot; {{ $ticket->subject }}</span>
                        <span class="px-2.5 py-0.5 rounded-full bg-slate-100 font-bold text-[#0A2540]">{{ ucfirst(str_replace('_', ' ', (string) $ticket->status)) }}</span>
                    </div>
                    <p class="text-xs text-slate-600">{{ $ticket->description }}</p>
                    @if ($ticket->publicMessages->isNotEmpty())
                        <div class="pt-2 border-t border-slate-100 space-y-1.5">
                            @foreach ($ticket->publicMessages as $msg)
                                <p class="text-[11px] text-slate-600"><strong>{{ $msg->sender?->name ?? 'Support' }}:</strong> {{ $msg->message }}</p>
                            @endforeach
                        </div>
                    @endif
                </article>
            @empty
                <div class="rounded-[16px] bg-white border border-slate-200 p-8 text-center text-xs sm:text-sm text-slate-500">
                    No support requests submitted yet.
                </div>
            @endforelse
            <div>{{ $tickets->links() }}</div>
        </div>
    </div>
</div>
