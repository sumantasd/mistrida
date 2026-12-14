<?php

namespace App\Livewire\Partner;

use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use App\Models\SupportTicket;
use App\Services\Admin\SupportManagementService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.partner')]
class Support extends Component
{
    use ResolvesPartnerProfile;
    use WithPagination;

    public string $subject = '';
    public string $category = 'booking_issue';
    public string $description = '';
    public ?string $flashMessage = null;

    public function submitTicket(SupportManagementService $supportService): void
    {
        $user = $this->partnerUser();

        $validated = $this->validate([
            'subject' => ['required', 'string', 'min:3', 'max:180'],
            'category' => ['required', 'in:'.implode(',', array_keys(SupportManagementService::CATEGORIES))],
            'description' => ['required', 'string', 'min:10', 'max:3000'],
        ]);

        $supportService->createTicket($user, $validated);

        $this->reset(['subject', 'description']);
        $this->category = 'booking_issue';
        $this->flashMessage = 'Support request submitted.';
    }

    public function render(): View
    {
        $user = $this->partnerUser();

        $tickets = SupportTicket::query()
            ->where('user_id', $user->id)
            ->with(['publicMessages.sender:id,name'])
            ->latest('id')
            ->paginate(10);

        return view('livewire.partner.support', [
            'tickets' => $tickets,
            'categories' => SupportManagementService::CATEGORIES,
        ])->title('Partner Support | Mistri Da');
    }
}
