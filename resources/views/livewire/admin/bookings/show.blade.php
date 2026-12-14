<div class="space-y-6">
    <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-xs font-medium text-slate-500">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-[#092D55]">Dashboard</a> /
                <a href="{{ route('admin.bookings.index') }}" class="hover:text-[#092D55]">Bookings</a> /
                <span class="text-[#092D55] font-semibold">{{ $booking->booking_number }}</span>
            </p>
            <div class="mt-2 flex flex-wrap items-center gap-3">
                <h1 class="text-xl sm:text-2xl font-bold font-mono text-[#092D55]">{{ $booking->booking_number }}</h1>
                <span class="rounded-full bg-[#FFF4E8] px-3 py-0.5 text-xs font-semibold text-[#FF7900]">
                    {{ $booking->status?->label() }}
                </span>
            </div>
            <p class="mt-1 text-xs text-slate-500">
                Expires at: {{ $booking->request_expires_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }} (Asia/Kolkata)
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if ($booking->status === \App\Enums\BookingStatus::Accepted && auth()->user()->can('bookings.confirm'))
                <button type="button" wire:click="confirmBooking" class="rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white cursor-pointer">Confirm Booking</button>
            @endif
            @if ($booking->status === \App\Enums\BookingStatus::Confirmed && auth()->user()->can('bookings.update'))
                <button type="button" wire:click="startBooking" class="rounded-xl bg-[#092D55] px-3.5 py-2 text-xs font-semibold text-white cursor-pointer">Start Service</button>
            @endif
            @if ($booking->status === \App\Enums\BookingStatus::InProgress && auth()->user()->can('bookings.update'))
                <button type="button" wire:click="completeBooking" class="rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white cursor-pointer">Complete Service</button>
            @endif
            @if (in_array($booking->status, [\App\Enums\BookingStatus::Pending, \App\Enums\BookingStatus::Rejected, \App\Enums\BookingStatus::Expired], true) && auth()->user()->can('bookings.reassign'))
                <button type="button" wire:click="openReassignModal" class="rounded-xl bg-[#FF7900] px-3.5 py-2 text-xs font-semibold text-white cursor-pointer">Reassign (Consent)</button>
            @endif
            @if (in_array($booking->status, [\App\Enums\BookingStatus::Pending, \App\Enums\BookingStatus::Accepted, \App\Enums\BookingStatus::Confirmed], true) && auth()->user()->can('bookings.cancel'))
                <button type="button" wire:click="openCancelModal" class="rounded-xl bg-rose-600 px-3.5 py-2 text-xs font-semibold text-white cursor-pointer">Cancel</button>
            @endif
        </div>
    </div>

    @if ($flashSuccess)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $flashSuccess }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Snapshots & Details --}}
        <div class="space-y-6">
            <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs space-y-2.5 text-xs">
                <h2 class="text-sm font-bold text-[#092D55]">Customer &amp; Mistri</h2>
                <p><span class="text-slate-500">Customer:</span> <span class="font-semibold">{{ $booking->customer?->name }}</span></p>
                <p><span class="text-slate-500">Selected Mistri:</span> <span class="font-semibold">{{ $booking->mistri?->name }} ({{ $booking->mistri?->mistriProfile?->provider_code }})</span></p>
                <p><span class="text-slate-500">Schedule:</span> {{ $booking->scheduled_date?->format('d M Y') }} at {{ $booking->scheduled_time }}</p>
                <p><span class="text-slate-500">Address:</span> {{ implode(', ', array_filter((array) $booking->address_snapshot)) }}</p>
                <div class="rounded-xl bg-[#F4F7FB] p-3 text-slate-700">{{ $booking->problem_description }}</div>
                @if ($booking->rejection_reason)
                    <p class="text-rose-700 font-medium">Rejection: {{ $booking->rejection_reason }}</p>
                @endif
                @if ($booking->cancellation_reason)
                    <p class="text-rose-700 font-medium">Cancellation: {{ $booking->cancellation_reason }}</p>
                @endif
            </div>

            <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs space-y-2 text-xs">
                <h2 class="text-sm font-bold text-[#092D55]">Pricing Snapshot (INR &#8377;)</h2>
                <p class="flex justify-between"><span>{{ $booking->service_name_snapshot }} ({{ $booking->pricing_type_snapshot }})</span><span class="font-semibold">&#8377;{{ number_format((float) $booking->service_base_price_snapshot, 2) }}</span></p>
                <p class="flex justify-between text-slate-500"><span>Inspection Fee</span><span>&#8377;{{ number_format((float) $booking->inspection_fee_snapshot, 2) }}</span></p>
                @foreach ($booking->addons as $ad)
                    <p class="flex justify-between text-slate-600"><span>+ {{ $ad->addon_name_snapshot }}</span><span>&#8377;{{ number_format((float) $ad->addon_price_snapshot, 2) }}</span></p>
                @endforeach
                <div class="border-t border-slate-200 pt-2 flex justify-between font-bold text-sm text-[#092D55]">
                    <span>Estimated Total</span>
                    <span>&#8377;{{ number_format((float) $booking->estimated_total_snapshot, 2) }}</span>
                </div>
                @php $latestAdminPayment = $booking->payments->sortByDesc('id')->first(); @endphp
                @if ($latestAdminPayment)
                    <div class="border-t border-slate-100 pt-2 flex items-center justify-between text-xs">
                        <span class="text-slate-600">Payment: <strong class="text-[#092D55]">{{ $latestAdminPayment->payment_method?->label() }}</strong></span>
                        <span class="rounded-full px-2 py-0.5 font-semibold {{ $latestAdminPayment->status === \App\Enums\PaymentStatus::Paid ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-800' }}">
                            {{ $latestAdminPayment->status?->label() }}
                        </span>
                    </div>
                @endif
            </div>
        </div>

        {{-- Attachments, Timeline & Reassignments --}}
        <div class="lg:col-span-2 space-y-6">
            <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs">
                <h2 class="text-sm font-bold text-[#092D55] mb-3">Private Attachments</h2>
                @if ($booking->attachments->count() === 0)
                    <p class="text-xs text-slate-500">No attachments uploaded.</p>
                @else
                    <div class="space-y-2 text-xs">
                        @foreach ($booking->attachments as $att)
                            <div class="flex items-center justify-between rounded-xl bg-[#F4F7FB] p-3">
                                <span>{{ $att->original_name }} ({{ number_format($att->file_size / 1024, 1) }} KB)</span>
                                <a href="{{ route('admin.bookings.attachment', $att->id) }}" target="_blank" class="font-semibold text-[#092D55] hover:underline">View</a>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs">
                <h2 class="text-sm font-bold text-[#092D55] mb-3">Status Timeline</h2>
                <ul class="divide-y divide-slate-100 text-xs">
                    @foreach ($booking->statusHistories as $hist)
                        <li class="py-2 flex justify-between gap-2">
                            <div>
                                <span class="font-semibold text-slate-900">{{ $hist->from_status ?? 'new' }} &rarr; {{ $hist->to_status }}</span>
                                <p class="text-slate-600">{{ $hist->remarks }}</p>
                            </div>
                            <span class="text-slate-400 shrink-0">{{ $hist->actor?->name ?? 'Scheduler' }} &bull; {{ $hist->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-xs">
                <h2 class="text-sm font-bold text-[#092D55] mb-3">Consent-Based Reassignment History</h2>
                @if ($booking->reassignments->count() === 0)
                    <p class="text-xs text-slate-500">No reassignments recorded.</p>
                @else
                    <ul class="divide-y divide-slate-100 text-xs">
                        @foreach ($booking->reassignments as $re)
                            <li class="py-2">
                                <p class="font-semibold text-slate-900">{{ $re->fromMistri?->name }} &rarr; {{ $re->toMistri?->name }}</p>
                                <p class="text-slate-600">Consent: {{ $re->consent_method }} ({{ $re->customer_consent_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }})</p>
                                @if ($re->consent_notes)
                                    <p class="text-slate-500">{{ $re->consent_notes }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>

    @if ($showCancelModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl space-y-4">
                <h3 class="text-base font-bold text-[#092D55]">Cancel Booking</h3>
                <form wire:submit="cancelBooking" class="space-y-3">
                    <textarea wire:model="cancellationReason" rows="3" placeholder="Cancellation reason..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
                    @error('cancellationReason') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    <div class="flex justify-end gap-2">
                        <button type="button" wire:click="closeModals" class="rounded-xl border border-slate-300 px-4 py-2 text-sm cursor-pointer">Close</button>
                        <button type="submit" class="rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white cursor-pointer">Confirm Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if ($showReassignModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl space-y-4">
                <h3 class="text-base font-bold text-[#092D55]">Reassign Booking (Customer Consent Required)</h3>
                <form wire:submit="reassignBooking" class="space-y-3">
                    <select wire:model="newMistriId" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Select Eligible Mistri...</option>
                        @foreach ($eligibleMistris as $em)
                            <option value="{{ $em->id }}">{{ $em->name }} ({{ $em->mistriProfile?->provider_code }})</option>
                        @endforeach
                    </select>
                    @error('newMistriId') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer">
                        <input type="checkbox" wire:model="customerConsentRecorded" class="rounded border-slate-300 text-[#FF7900]">
                        <span>I confirm explicit customer consent was obtained before reassigning</span>
                    </label>
                    @error('customerConsentRecorded') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    <input type="text" wire:model="consentMethod" placeholder="Consent method (e.g. phone_call, whatsapp)" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    @error('consentMethod') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    <textarea wire:model="consentNotes" rows="2" placeholder="Consent notes..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
                    <div class="flex justify-end gap-2">
                        <button type="button" wire:click="closeModals" class="rounded-xl border border-slate-300 px-4 py-2 text-sm cursor-pointer">Close</button>
                        <button type="submit" class="rounded-xl bg-[#FF7900] px-4 py-2 text-sm font-semibold text-white cursor-pointer">Reassign</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
