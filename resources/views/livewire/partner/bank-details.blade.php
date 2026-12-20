<div class="max-w-3xl mx-auto space-y-6">
    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs">
        <h1 class="text-xl font-extrabold text-[#0A2540]">Bank &amp; Payout Details</h1>
        <p class="text-xs text-slate-500 mt-1">Account numbers are encrypted at rest and masked in all displays.</p>
    </div>

    @if ($flashSuccess)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-semibold text-emerald-800">{{ $flashSuccess }}</div>
    @endif

    @if ($bank)
        <div class="rounded-2xl bg-[#0A2540] text-white p-5 flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="text-xs text-white/70">Active Bank Account</p>
                <p class="text-base font-extrabold mt-0.5">{{ $bank->bank_name }} &bull; {{ $bank->account_number_masked }}</p>
                <p class="text-xs text-white/80 mt-0.5">IFSC: {{ $bank->ifsc_code }} &bull; {{ ucfirst($bank->account_type) }}</p>
            </div>
            <span class="rounded-full px-3 py-1 text-xs font-bold {{ $bank->is_verified ? 'bg-emerald-500/20 text-emerald-300' : 'bg-[#FF6B00]/20 text-[#FF6B00]' }}">
                {{ $bank->is_verified ? 'Verified' : 'Pending Verification' }}
            </span>
        </div>
    @endif

    <form wire:submit="save" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">Account Holder Name *</label>
                <input type="text" wire:model="account_holder_name" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                @error('account_holder_name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">Bank Name *</label>
                <input type="text" wire:model="bank_name" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                @error('bank_name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">Account Number *</label>
                <input type="password" wire:model="account_number" placeholder="Enter 9-18 digit account number" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                @error('account_number') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">IFSC Code *</label>
                <input type="text" wire:model="ifsc_code" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm uppercase">
                @error('ifsc_code') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">Account Type</label>
                <select wire:model="account_type" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                    <option value="savings">Savings</option>
                    <option value="current">Current</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-[#0A2540] mb-1">UPI ID (Optional)</label>
                <input type="text" wire:model="upi_id" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
            </div>
        </div>
        <button type="submit" class="rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-6 py-2.5 text-xs font-extrabold text-white cursor-pointer">
            Save Bank Details
        </button>
    </form>
</div>
