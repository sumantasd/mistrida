<?php

namespace App\Livewire\Admin\Support;

use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Admin\SupportManagementService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Show extends Component
{
    public SupportTicket $ticket;

    public string $assignedTo = '';
    public string $newStatus = '';
    public string $newSafetyStatus = 'pending';
    public string $newPriority = '';
    public string $resolutionNote = '';
    public string $escalationReason = '';
    public string $enforcementAction = 'warning';
    public string $enforcementReason = '';
    public string $replyMessage = '';
    public bool $isInternal = false;

    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function mount(SupportTicket $ticket): void
    {
        abort_unless(auth()->user()?->can('support.view') || auth()->user()?->can('support.manage'), 403);
        $this->reloadTicket($ticket->id);
    }

    public function assign(SupportManagementService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('support.assign') || auth()->user()?->can('support.manage'), 403);

        $this->validate(['assignedTo' => ['required', 'integer', 'exists:users,id']]);
        $service->assignTicket($this->ticket, (int) $this->assignedTo, auth()->user());
        $this->reloadTicket($this->ticket->id);
        $this->flashMessage = 'Ticket assigned.';
    }

    public function updateStatus(SupportManagementService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('support.manage'), 403);

        try {
            $service->updateStatus($this->ticket, auth()->user(), $this->newStatus, $this->resolutionNote ?: null);
            $this->resolutionNote = '';
            $this->reloadTicket($this->ticket->id);
            $this->flashMessage = 'Ticket status updated.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function updateSafetyStatus(SupportManagementService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('support.manage'), 403);

        try {
            $service->updateSafetyStatus(
                $this->ticket,
                $this->newSafetyStatus,
                auth()->user(),
                $this->resolutionNote ?: null
            );
            $this->resolutionNote = '';
            $this->reloadTicket($this->ticket->id);
            $this->flashMessage = 'Safety complaint status updated and complainant notified.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function applySafetyEnforcement(SupportManagementService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('support.manage'), 403);

        try {
            $service->restrictReportedPartyAccount(
                $this->ticket,
                auth()->user(),
                $this->enforcementAction,
                $this->enforcementReason
            );
            $this->enforcementReason = '';
            $this->reloadTicket($this->ticket->id);
            $this->flashMessage = 'Administrative enforcement action recorded.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function updatePriority(SupportManagementService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('support.manage'), 403);

        $service->updatePriority($this->ticket, auth()->user(), $this->newPriority);
        $this->reloadTicket($this->ticket->id);
        $this->flashMessage = 'Ticket priority updated.';
    }

    public function escalate(SupportManagementService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('support.escalate') || auth()->user()?->can('support.manage'), 403);

        try {
            $service->escalateTicket($this->ticket, auth()->user(), $this->escalationReason);
            $this->escalationReason = '';
            $this->reloadTicket($this->ticket->id);
            $this->flashMessage = 'Ticket escalated.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function sendReply(SupportManagementService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('support.manage'), 403);

        $this->validate(['replyMessage' => ['required', 'string', 'min:1', 'max:3000']]);
        $service->replyByAdmin($this->ticket, auth()->user(), $this->replyMessage, $this->isInternal);
        $this->replyMessage = '';
        $this->isInternal = false;
        $this->reloadTicket($this->ticket->id);
        $this->flashMessage = 'Message added.';
    }

    protected function reloadTicket(int $ticketId): void
    {
        $this->ticket = SupportTicket::query()
            ->with([
                'user:id,name,phone',
                'reportedUser:id,name,phone,status',
                'booking:id,booking_number',
                'assignee:id,name',
                'escalatedBy:id,name',
                'resolvedBy:id,name',
                'messages.sender:id,name',
                'messages.attachments',
                'attachments',
                'statusHistories.actor:id,name',
            ])
            ->findOrFail($ticketId);

        $this->assignedTo = (string) ($this->ticket->assigned_to ?? '');
        $this->newStatus = $this->ticket->status;
        $this->newSafetyStatus = (string) ($this->ticket->safety_status ?? 'pending');
        $this->newPriority = $this->ticket->priority;
    }

    protected function resetMessages(): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
    }

    public function render(): View
    {
        return view('livewire.admin.support.show', [
            'staffUsers' => User::query()->whereHas('roles', fn ($q) => $q->whereIn('name', ['super_admin', 'admin', 'staff']))->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
