<div class="space-y-6">
    @if ($flashMessage)
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">{{ $flashMessage }}</div>
    @endif
    @if ($errorMessage)
        <div class="rounded-lg bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">{{ $errorMessage }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold text-[#092D55]">{{ $ticket->subject }}</h2>
                        <p class="text-xs text-slate-500">
                            {{ $ticket->ticket_number }} &bull; {{ $ticket->user?->name }} ({{ strtoupper($ticket->user_type) }})
                            @if ($ticket->booking)
                                &bull; Booking {{ $ticket->booking->booking_number }}
                            @endif
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        @if ($ticket->is_escalated)
                            <span class="rounded-full bg-rose-100 text-rose-700 px-2.5 py-0.5 text-xs font-semibold">Escalated</span>
                        @endif
                        <span class="rounded-full bg-slate-100 text-slate-800 px-3 py-1 text-xs font-semibold capitalize">{{ str_replace('_', ' ', $ticket->status) }}</span>
                    </div>
                </div>
                <p class="text-xs text-slate-700 bg-[#F4F7FB] rounded-xl p-3">{{ $ticket->description }}</p>

                @if ($ticket->attachments->isNotEmpty())
                    <div class="flex flex-wrap gap-2 pt-1">
                        @foreach ($ticket->attachments as $att)
                            <a href="{{ route('admin.support.attachment', $att) }}" target="_blank" class="rounded-lg border border-slate-200 px-2.5 py-1 text-xs text-[#092D55] hover:bg-slate-50">
                                &#128206; {{ $att->original_name }}
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Conversation Thread --}}
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                <h3 class="text-sm font-bold text-[#092D55]">Conversation &amp; Internal Notes</h3>
                <div class="space-y-3 max-h-96 overflow-y-auto">
                    @foreach ($ticket->messages as $msg)
                        <div class="rounded-xl p-3 text-xs {{ $msg->is_internal ? 'bg-amber-50 border border-amber-200' : ($msg->sender_type === 'admin' ? 'bg-[#EEF5FF] border border-[#DCE8FC]' : 'bg-[#F4F7FB] border border-slate-200') }}">
                            <div class="flex justify-between font-semibold mb-1">
                                <span>{{ $msg->sender?->name ?? 'System' }} ({{ $msg->is_internal ? 'INTERNAL NOTE' : strtoupper($msg->sender_type) }})</span>
                                <span class="text-slate-500 font-normal">{{ $msg->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</span>
                            </div>
                            <p class="text-slate-800">{{ $msg->message }}</p>
                        </div>
                    @endforeach
                </div>

                @can('support.manage')
                    <form wire:submit="sendReply" class="border-t border-slate-100 pt-4 space-y-3">
                        <textarea wire:model="replyMessage" rows="3" placeholder="Write a reply or internal note..." class="w-full rounded-lg border-slate-300 text-xs"></textarea>
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <label class="inline-flex items-center gap-2 text-xs text-amber-800 font-medium">
                                <input type="checkbox" wire:model="isInternal" class="rounded border-slate-300 text-amber-600" />
                                <span>Internal Admin Note (Hidden from Customer/Mistri)</span>
                            </label>
                            <button type="submit" class="rounded-lg bg-[#FF7900] hover:bg-[#e56c00] text-white px-4 py-2 text-xs font-semibold cursor-pointer">
                                Send Message
                            </button>
                        </div>
                    </form>
                @endcan
            </div>
        </div>

        {{-- Right Sidebar Controls --}}
        <div class="space-y-5">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4 text-xs">
                <h3 class="text-sm font-bold text-[#092D55]">Ticket Controls</h3>

                @if (auth()->user()?->can('support.assign') || auth()->user()?->can('support.manage'))
                    <div class="space-y-2">
                        <label class="block font-medium text-slate-600">Assign Staff / Admin</label>
                        <div class="flex gap-2">
                            <select wire:model="assignedTo" class="flex-1 rounded-lg border-slate-300 text-xs">
                                <option value="">Unassigned</option>
                                @foreach ($staffUsers as $su)
                                    <option value="{{ $su->id }}">{{ $su->name }}</option>
                                @endforeach
                            </select>
                            <button type="button" wire:click="assign" class="rounded-lg bg-[#092D55] text-white px-3 py-1.5 font-semibold cursor-pointer">Assign</button>
                        </div>
                    </div>
                @endif

                @can('support.manage')
                    <div class="space-y-2 border-t border-slate-100 pt-3">
                        <label class="block font-medium text-slate-600">Priority</label>
                        <div class="flex gap-2">
                            <select wire:model="newPriority" class="flex-1 rounded-lg border-slate-300 text-xs">
                                @foreach (\App\Services\Admin\SupportManagementService::PRIORITIES as $p)
                                    <option value="{{ $p }}">{{ ucfirst($p) }}</option>
                                @endforeach
                            </select>
                            <button type="button" wire:click="updatePriority" class="rounded-lg bg-[#092D55] text-white px-3 py-1.5 font-semibold cursor-pointer">Save</button>
                        </div>
                    </div>

                    @if ($ticket->is_safety_complaint)
                        <div class="space-y-2 border-t border-slate-100 pt-3">
                            <div class="rounded-lg bg-rose-50 border border-rose-200 p-2.5 space-y-1">
                                <p class="font-bold text-rose-800">Safety Complaint: {{ $ticket->complaint_code }}</p>
                                <p class="text-slate-700">Complainant: <span class="font-semibold">{{ $ticket->user?->name }}</span> ({{ ucfirst($ticket->user_type) }})</p>
                                @if ($ticket->reportedUser)
                                    <p class="text-slate-700">Reported Party: <span class="font-semibold">{{ $ticket->reportedUser->name }}</span> ({{ ucfirst((string) $ticket->reported_user_type) }} &bull; {{ $ticket->reportedUser->status?->value }})</p>
                                @endif
                            </div>

                            <label class="block font-medium text-slate-600">Safety Complaint Status</label>
                            <select wire:model="newSafetyStatus" class="w-full rounded-lg border-slate-300 text-xs">
                                @foreach (\App\Services\Admin\SupportManagementService::SAFETY_STATUSES as $stKey => $stLabel)
                                    <option value="{{ $stKey }}">{{ $stLabel }}</option>
                                @endforeach
                            </select>
                            <input type="text" wire:model="resolutionNote" placeholder="Resolution remarks (visible to complainant)" class="w-full rounded-lg border-slate-300 text-xs" />
                            <button type="button" wire:click="updateSafetyStatus" class="w-full rounded-lg bg-emerald-600 text-white px-3 py-1.5 font-semibold cursor-pointer">Update Safety Status</button>

                            @if ($ticket->reportedUser)
                                <div class="border-t border-slate-100 pt-3 space-y-2">
                                    <label class="block font-medium text-rose-700">Account Action (Reported Party)</label>
                                    <select wire:model="enforcementAction" class="w-full rounded-lg border-slate-300 text-xs">
                                        <option value="warning">Issue Conduct Warning</option>
                                        <option value="suspend">Suspend Account &amp; Revoke Tokens</option>
                                    </select>
                                    <input type="text" wire:model="enforcementReason" placeholder="Reason for warning / suspension" class="w-full rounded-lg border-slate-300 text-xs" />
                                    <button type="button" wire:click="applySafetyEnforcement" class="w-full rounded-lg bg-rose-700 text-white px-3 py-1.5 font-semibold cursor-pointer">Record Action</button>
                                </div>
                            @endif
                        </div>
                    @else
                        <div class="space-y-2 border-t border-slate-100 pt-3">
                            <label class="block font-medium text-slate-600">Status</label>
                            <select wire:model="newStatus" class="w-full rounded-lg border-slate-300 text-xs">
                                @foreach (\App\Services\Admin\SupportManagementService::STATUSES as $st)
                                    <option value="{{ $st }}">{{ ucwords(str_replace('_', ' ', $st)) }}</option>
                                @endforeach
                            </select>
                            <input type="text" wire:model="resolutionNote" placeholder="Resolution / status note (optional)" class="w-full rounded-lg border-slate-300 text-xs" />
                            <button type="button" wire:click="updateStatus" class="w-full rounded-lg bg-emerald-600 text-white px-3 py-1.5 font-semibold cursor-pointer">Update Status</button>
                        </div>
                    @endif
                @endcan

                @if (auth()->user()?->can('support.escalate') || auth()->user()?->can('support.manage'))
                    <div class="space-y-2 border-t border-slate-100 pt-3">
                        <label class="block font-medium text-rose-700">Escalate Ticket</label>
                        <input type="text" wire:model="escalationReason" placeholder="Mandatory escalation reason" class="w-full rounded-lg border-slate-300 text-xs" />
                        <button type="button" wire:click="escalate" class="w-full rounded-lg bg-rose-600 text-white px-3 py-1.5 font-semibold cursor-pointer">Escalate</button>
                    </div>
                @endif
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-2 text-xs">
                <h3 class="text-sm font-bold text-[#092D55]">Status History</h3>
                @foreach ($ticket->statusHistories as $sh)
                    <div class="border-b border-slate-100 pb-1.5">
                        <div class="font-semibold">{{ $sh->from_status ?? 'new' }} &rarr; {{ $sh->to_status }}</div>
                        <div class="text-slate-500">{{ $sh->note }} &bull; {{ $sh->actor?->name ?? 'System' }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
