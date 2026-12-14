<?php

namespace App\Livewire\Admin;

use App\Models\Booking;
use App\Models\Offer;
use App\Models\Service;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class TopbarWidgets extends Component
{
    public string $query = '';
    public bool $notifOpen = false;

    public function toggleNotifications(): void
    {
        $this->notifOpen = ! $this->notifOpen;
    }

    public function markAsRead(string $notificationId): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        DB::table('notifications')
            ->where('id', $notificationId)
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function markAllAsRead(): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    /**
     * @return array<int, array{group: string, label: string, sub: string, url: string}>
     */
    protected function buildSearchResults(): array
    {
        $q = trim($this->query);
        if (mb_strlen($q) < 2) {
            return [];
        }

        $user = auth()->user();
        if (! $user) {
            return [];
        }

        $isAdmin = $user->hasAnyRole(['super_admin', 'admin']);
        $results = [];

        if ($isAdmin || $user->can('bookings.view')) {
            $bookings = Booking::query()
                ->where('booking_number', 'like', "%{$q}%")
                ->latest('id')
                ->limit(4)
                ->get(['id', 'booking_number', 'service_name_snapshot']);

            foreach ($bookings as $b) {
                $results[] = [
                    'group' => 'Booking',
                    'label' => $b->booking_number,
                    'sub' => (string) $b->service_name_snapshot,
                    'url' => route('admin.bookings.show', $b->id),
                ];
            }
        }

        if ($isAdmin || $user->can('customers.manage')) {
            $customers = User::query()
                ->role('customer')
                ->where(fn ($sub) => $sub->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%"))
                ->limit(3)
                ->get(['id', 'name', 'phone']);

            foreach ($customers as $c) {
                $results[] = [
                    'group' => 'Customer',
                    'label' => $c->name,
                    'sub' => (string) $c->phone,
                    'url' => route('admin.customers.show', $c->id),
                ];
            }
        }

        if ($isAdmin || $user->can('mistris.manage')) {
            $mistris = User::query()
                ->role('mistri')
                ->where(fn ($sub) => $sub->where('name', 'like', "%{$q}%")
                    ->orWhereHas('mistriProfile', fn ($p) => $p->where('provider_code', 'like', "%{$q}%")))
                ->with('mistriProfile:id,user_id,provider_code')
                ->limit(3)
                ->get(['id', 'name']);

            foreach ($mistris as $m) {
                $results[] = [
                    'group' => 'Mistri',
                    'label' => $m->name,
                    'sub' => (string) ($m->mistriProfile?->provider_code ?? 'Mistri'),
                    'url' => route('admin.mistris.show', $m->id),
                ];
            }
        }

        if ($isAdmin || $user->can('services.manage')) {
            $services = Service::query()
                ->where('name', 'like', "%{$q}%")
                ->limit(3)
                ->get(['id', 'name']);

            foreach ($services as $s) {
                $results[] = [
                    'group' => 'Service',
                    'label' => $s->name,
                    'sub' => 'Service Catalog',
                    'url' => route('admin.services.index'),
                ];
            }
        }

        if ($isAdmin || $user->can('support.view') || $user->can('support.manage')) {
            $tickets = SupportTicket::query()
                ->where(fn ($sub) => $sub->where('ticket_number', 'like', "%{$q}%")->orWhere('subject', 'like', "%{$q}%"))
                ->latest('id')
                ->limit(3)
                ->get(['id', 'ticket_number', 'subject']);

            foreach ($tickets as $t) {
                $results[] = [
                    'group' => 'Support',
                    'label' => $t->ticket_number,
                    'sub' => $t->subject,
                    'url' => route('admin.support.show', $t->id),
                ];
            }
        }

        if ($isAdmin || $user->can('offers.view') || $user->can('offers.manage')) {
            $offers = Offer::query()
                ->where(fn ($sub) => $sub->where('code', 'like', "%{$q}%")->orWhere('title', 'like', "%{$q}%"))
                ->limit(3)
                ->get(['id', 'code', 'title']);

            foreach ($offers as $o) {
                $results[] = [
                    'group' => 'Offer',
                    'label' => $o->code,
                    'sub' => $o->title,
                    'url' => route('admin.offers.index'),
                ];
            }
        }

        return $results;
    }

    public function render(): View
    {
        $user = auth()->user();
        $unreadCount = 0;
        $notifications = collect();

        if ($user) {
            $unreadCount = DB::table('notifications')
                ->where('notifiable_type', User::class)
                ->where('notifiable_id', $user->id)
                ->whereNull('read_at')
                ->count();

            $notifications = DB::table('notifications')
                ->where('notifiable_type', User::class)
                ->where('notifiable_id', $user->id)
                ->orderByDesc('created_at')
                ->limit(8)
                ->get()
                ->map(function ($row): array {
                    $data = json_decode((string) $row->data, true) ?: [];
                    $url = route('admin.dashboard');
                    if (! empty($data['inquiry_number'])) {
                        $url = route('admin.website.index', ['tab' => 'inquiries']);
                    } elseif (str_contains((string) $row->type, 'BackupFailed')) {
                        $url = route('admin.maintenance.index', ['tab' => 'history']);
                    }

                    return [
                        'id' => $row->id,
                        'title' => (string) ($data['title'] ?? 'Admin Notification'),
                        'message' => (string) ($data['message'] ?? ''),
                        'is_read' => $row->read_at !== null,
                        'url' => $url,
                    ];
                });
        }

        return view('livewire.admin.topbar-widgets', [
            'searchResults' => $this->buildSearchResults(),
            'unreadCount' => $unreadCount,
            'notifications' => $notifications,
        ]);
    }
}
