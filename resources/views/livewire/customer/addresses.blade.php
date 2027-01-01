<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <nav class="hidden lg:flex text-xs text-slate-500 items-center gap-1.5 mb-2" aria-label="Breadcrumb">
                <a href="{{ route('website.home') }}" class="hover:text-[#0A2540]">Home</a>
                <span>&gt;</span>
                <a href="{{ route('customer.profile') }}" class="hover:text-[#0A2540]">Profile</a>
                <span>&gt;</span>
                <span class="text-[#0A2540] font-semibold">Saved Addresses</span>
            </nav>
            <h1 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">Saved Addresses</h1>
            <p class="text-xs sm:text-sm text-slate-600">Choose or manage addresses for faster Mistri bookings.</p>
        </div>

        @if(!$showForm)
            <button type="button"
                    wire:click="openCreate"
                    class="inline-flex items-center justify-center rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-4 py-2.5 text-xs sm:text-sm font-bold text-white transition">
                + Add New Address
            </button>
        @endif
    </div>

    @if($statusMessage)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs sm:text-sm font-semibold text-emerald-700">
            {{ $statusMessage }}
        </div>
    @endif

    @if($showForm)
        <form wire:submit="save" class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-sm space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-extrabold text-[#0A2540]">
                    {{ $editingId ? 'Edit Address' : 'Add New Address' }}
                </h2>
                <button type="button" wire:click="cancelForm" class="text-xs font-bold text-slate-500 hover:text-[#0A2540]">
                    Cancel
                </button>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1.5">Address Label</label>
                <div class="flex flex-wrap gap-2">
                    @foreach(['Home', 'Work', 'Other'] as $presetLabel)
                        <button type="button"
                                wire:click="$set('label', '{{ $presetLabel }}')"
                                class="rounded-xl px-3.5 py-2 text-xs font-bold border transition {{ $label === $presetLabel ? 'bg-[#0A2540] border-[#0A2540] text-white' : 'bg-white border-slate-200 text-[#0A2540]' }}">
                            {{ $presetLabel }}
                        </button>
                    @endforeach
                </div>
                @error('label') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Recipient Name</label>
                    <input type="text" wire:model="recipient_name" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm focus:border-[#FF6B00] focus:outline-none">
                    @error('recipient_name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Phone Number</label>
                    <input type="tel" wire:model="phone" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm focus:border-[#FF6B00] focus:outline-none">
                    @error('phone') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Full Address (House / Flat / Street)</label>
                <textarea rows="2" wire:model="address_line" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm focus:border-[#FF6B00] focus:outline-none"></textarea>
                @error('address_line') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Landmark (Optional)</label>
                    <input type="text" wire:model="landmark" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm focus:border-[#FF6B00] focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">City</label>
                    <input type="text" wire:model="city" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm focus:border-[#FF6B00] focus:outline-none">
                    @error('city') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Pincode</label>
                    <input type="text" wire:model="pincode" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm focus:border-[#FF6B00] focus:outline-none">
                </div>
            </div>

            <label class="inline-flex items-center gap-2 text-xs font-semibold text-[#0A2540]">
                <input type="checkbox" wire:model="is_default" class="rounded border-slate-300 text-[#FF6B00] focus:ring-[#FF6B00]">
                Set as default service address
            </label>

            <div class="flex flex-wrap items-center gap-3 pt-2">
                <button type="submit" class="rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-5 py-2.5 text-sm font-bold text-white transition">
                    {{ $editingId ? 'Update Address' : 'Save Address' }}
                </button>
                <button type="button" wire:click="cancelForm" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-50 transition">
                    Cancel
                </button>
            </div>
        </form>
    @endif

    @if($addresses->isEmpty())
        <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center shadow-sm">
            <h2 class="text-base font-extrabold text-[#0A2540]">No Saved Addresses Yet</h2>
            <p class="mt-1 text-xs sm:text-sm text-slate-600">Add your Home or Work address to book Mistris faster.</p>
        </div>
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach($addresses as $address)
                <article class="bg-white rounded-2xl border {{ $address->is_default ? 'border-[#FF6B00]' : 'border-slate-200' }} p-5 shadow-sm flex flex-col justify-between gap-4">
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="inline-flex items-center rounded-lg bg-[#0A2540]/5 px-2.5 py-1 text-xs font-extrabold text-[#0A2540]">
                                {{ $address->label }}
                            </span>
                            @if($address->is_default)
                                <span class="inline-flex items-center rounded-full bg-orange-50 px-2.5 py-0.5 text-[11px] font-bold text-[#FF6B00]">
                                    Default
                                </span>
                            @endif
                        </div>
                        <p class="mt-3 text-sm font-bold text-[#0A2540]">{{ $address->recipient_name }} &middot; {{ $address->phone }}</p>
                        <p class="mt-1 text-xs sm:text-sm text-slate-600 leading-relaxed">
                            {{ $address->address_line }}
                            @if($address->landmark) , Near {{ $address->landmark }} @endif
                            &mdash; {{ $address->city }}@if($address->pincode) - {{ $address->pincode }}@endif
                        </p>
                    </div>

                    <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center gap-3 text-xs font-bold">
                        @if(!$address->is_default)
                            <button type="button" wire:click="setDefault({{ $address->id }})" class="text-[#FF6B00] hover:underline">
                                Set Default
                            </button>
                        @endif
                        <button type="button" wire:click="edit({{ $address->id }})" class="text-[#0A2540] hover:underline">
                            Edit
                        </button>
                        <button type="button" wire:click="delete({{ $address->id }})" class="text-red-600 hover:underline">
                            Delete
                        </button>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</div>
