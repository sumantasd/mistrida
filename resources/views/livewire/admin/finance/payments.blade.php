<div class="space-y-6">
    @if ($flashMessage)
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-lg bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    @can('payments.manage')
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <h3 class="text-sm font-semibold text-[#092D55] mb-3">Create Booking Payment Record</h3>
            <form wire:submit="createPayment" class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Booking ID</label>
                    <input type="number" wire:model="bookingId" placeholder="e.g. 12" class="w-full rounded-lg border-slate-300 text-sm" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Payment Method</label>
                    <select wire:model="newMethod" class="w-full rounded-lg border-slate-300 text-sm">
                        <option value="cash_on_service">Cash on Service</option>
                        <option value="online_gateway">Online Gateway</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Notes (Optional)</label>
                    <input type="text" wire:model="notes" placeholder="Optional remarks" class="w-full rounded-lg border-slate-300 text-sm" />
                </div>
                <div>
                    <button type="submit" class="w-full rounded-lg bg-[#FF7900] hover:bg-[#e56c00] text-white font-semibold px-4 py-2 text-sm">
                        Create Payment
                    </button>
                </div>
            </form>
        </div>
    @endcan

    <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap gap-3 items-center">
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search PAY # or Booking #..."
            class="w-64 rounded-lg border-slate-300 text-sm" />
        <select wire:model.live="status" class="rounded-lg border-slate-300 text-sm">
            <option value="">All Statuses</option>
            @foreach (\App\Enums\PaymentStatus::cases() as $case)
                <option value="{{ $case->value }}">{{ $case->label() }}</option>
            @endforeach
        </select>
        <select wire:model.live="method" class="rounded-lg border-slate-300 text-sm">
            <option value="">All Methods</option>
            @foreach (\App\Enums\PaymentMethod::cases() as $case)
                <option value="{{ $case->value }}">{{ $case->label() }}</option>
            @endforeach
        </select>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-slate-600 font-semibold">
                    <tr>
                        <th class="px-4 py-3 text-left">Payment #</th>
                        <th class="px-4 py-3 text-left">Booking</th>
                        <th class="px-4 py-3 text-left">Customer</th>
                        <th class="px-4 py-3 text-left">Mistri</th>
                        <th class="px-4 py-3 text-left">Method</th>
                        <th class="px-4 py-3 text-right">Amount</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($payments as $payment)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-medium text-[#092D55]">{{ $payment->payment_number }}</td>
                            <td class="px-4 py-3">
                                <div class="font-medium">{{ $payment->booking?->booking_number ?? '—' }}</div>
                                <div class="text-xs text-slate-500">{{ $payment->booking?->service_name_snapshot }}</div>
                            </td>
                            <td class="px-4 py-3">{{ $payment->customer?->name ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $payment->mistri?->name ?? 'Unassigned' }}</td>
                            <td class="px-4 py-3">{{ $payment->payment_method->label() }}</td>
                            <td class="px-4 py-3 text-right font-semibold">
                                ₹{{ number_format((float) $payment->amount, 2) }}
                                @if ((float) $payment->refunded_amount > 0)
                                    <div class="text-xs text-rose-600">Refunded: ₹{{ number_format((float) $payment->refunded_amount, 2) }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-800">
                                    {{ $payment->status->label() }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('admin.finance.payments.show', $payment) }}" class="text-[#FF7900] hover:underline font-medium">
                                    Manage
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-8 text-center text-slate-500">No booking payments found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-200">{{ $payments->links() }}</div>
    </div>
</div>
