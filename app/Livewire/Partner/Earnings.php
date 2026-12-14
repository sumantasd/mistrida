<?php

namespace App\Livewire\Partner;

use App\Livewire\Partner\Concerns\ResolvesPartnerProfile;
use App\Models\MistriEarning;
use App\Services\Finance\FinanceService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.partner')]
class Earnings extends Component
{
    use ResolvesPartnerProfile;
    use WithPagination;

    public function render(FinanceService $financeService): View
    {
        $user = $this->partnerUser();
        $balance = $financeService->getMistriBalanceSummary($user->id);
        $settings = $financeService->getFinanceSettings();

        $earnings = MistriEarning::query()
            ->where('mistri_id', $user->id)
            ->with(['booking:id,booking_number,service_name_snapshot,scheduled_date,status', 'payment:id,payment_number,payment_method,status,paid_at'])
            ->latest('id')
            ->paginate(15);

        return view('livewire.partner.earnings', [
            'balance' => $balance,
            'settings' => $settings,
            'earnings' => $earnings,
        ])->title('Partner Earnings | Mistri Da');
    }
}
