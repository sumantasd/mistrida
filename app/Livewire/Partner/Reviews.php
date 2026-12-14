<?php

namespace App\Livewire\Partner;

use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use App\Models\Review;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.partner')]
class Reviews extends Component
{
    use ResolvesPartnerProfile;
    use WithPagination;

    public function render(): View
    {
        $user = $this->partnerUser();
        $profile = $this->partnerProfile();

        $reviews = Review::query()
            ->where('mistri_id', $user->id)
            ->where('status', 'approved')
            ->with(['customer:id,name', 'service:id,name', 'booking:id,booking_number'])
            ->latest('id')
            ->paginate(12);

        return view('livewire.partner.reviews', [
            'profile' => $profile,
            'reviews' => $reviews,
        ])->title('Customer Reviews | Mistri Da');
    }
}
