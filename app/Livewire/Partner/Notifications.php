<?php

namespace App\Livewire\Partner;

use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.partner')]
class Notifications extends Component
{
    use ResolvesPartnerProfile;
    use WithPagination;

    public function markAsRead(string $notificationId): void
    {
        $user = $this->partnerUser();
        $note = $user->notifications()->whereKey($notificationId)->first();
        if ($note && $note->read_at === null) {
            $note->markAsRead();
        }
    }

    public function openNotification(string $notificationId): void
    {
        $user = $this->partnerUser();
        $note = $user->notifications()->whereKey($notificationId)->first();
        if (! $note) {
            return;
        }

        if ($note->read_at === null) {
            $note->markAsRead();
        }

        $actionUrl = (string) ($note->data['action_url'] ?? ($note->data['meta']['deep_link'] ?? route('partner.bookings')));
        $this->redirect($actionUrl);
    }

    public function markAllAsRead(): void
    {
        $this->partnerUser()->unreadNotifications()->update(['read_at' => now()]);
    }

    public function render(): View
    {
        $user = $this->partnerUser();
        $notifications = $user->notifications()->latest()->paginate(15);

        return view('livewire.partner.notifications', [
            'notifications' => $notifications,
            'unreadCount' => $user->unreadNotifications()->count(),
        ])->title('Partner Notifications | Mistri Da');
    }
}
