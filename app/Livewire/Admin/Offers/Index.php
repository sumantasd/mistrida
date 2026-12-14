<?php

namespace App\Livewire\Admin\Offers;

use App\Models\MarketingCampaign;
use App\Models\Offer;
use App\Models\OfferRedemption;
use App\Models\PromotionalBanner;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Services\Admin\OffersMarketingService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(as: 'tab')]
    public string $activeTab = 'offers';

    // Offer filters
    public string $search = '';
    public string $typeFilter = '';
    public string $statusFilter = '';
    public string $validityFilter = '';

    // Offer form
    public ?int $editingOfferId = null;
    public string $title = '';
    public string $code = '';
    public string $description = '';
    public string $offerType = 'percentage';
    public string $discountValue = '';
    public string $minBookingAmount = '0';
    public string $maxDiscountAmount = '';
    public string $startsAt = '';
    public string $expiresAt = '';
    public string $usageLimit = '';
    public string $perCustomerLimit = '1';
    public bool $isActive = true;

    // Campaign form
    public string $campName = '';
    public string $campDesc = '';
    public string $campOfferId = '';
    public string $campAudience = 'all_customers';
    public string $campStatus = 'draft';

    // Banner form
    public string $bannerTitle = '';
    public string $bannerImagePath = '';
    public string $bannerTargetUrl = '';
    public string $bannerPosition = 'home_top';
    public int $bannerSortOrder = 0;

    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('offers.view') || auth()->user()?->can('offers.manage'), 403);

        if (! in_array($this->activeTab, ['offers', 'create', 'redemptions', 'campaigns', 'banners', 'analytics'], true)) {
            $this->activeTab = 'offers';
        }
    }

    public function switchTab(string $tab): void
    {
        $this->activeTab = in_array($tab, ['offers', 'create', 'redemptions', 'campaigns', 'banners', 'analytics'], true) ? $tab : 'offers';
        $this->resetMessages();
        $this->resetPage();
    }

    public function updated($property): void
    {
        if (in_array($property, ['search', 'typeFilter', 'statusFilter', 'validityFilter'], true)) {
            $this->resetPage();
        }
    }

    public function editOffer(int $offerId): void
    {
        $offer = Offer::query()->findOrFail($offerId);
        $this->editingOfferId = $offer->id;
        $this->title = $offer->title;
        $this->code = $offer->code;
        $this->description = (string) ($offer->description ?? '');
        $this->offerType = $offer->offer_type;
        $this->discountValue = (string) $offer->discount_value;
        $this->minBookingAmount = (string) $offer->min_booking_amount;
        $this->maxDiscountAmount = $offer->max_discount_amount !== null ? (string) $offer->max_discount_amount : '';
        $this->usageLimit = $offer->usage_limit !== null ? (string) $offer->usage_limit : '';
        $this->perCustomerLimit = $offer->per_customer_limit !== null ? (string) $offer->per_customer_limit : '';
        $this->isActive = $offer->is_active;
        $this->activeTab = 'create';
    }

    public function saveOffer(OffersMarketingService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('offers.manage'), 403);

        $this->validate([
            'title' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:50'],
            'offerType' => ['required', 'in:percentage,fixed'],
            'discountValue' => ['required', 'numeric', 'min:0.01'],
        ]);

        try {
            $offer = $this->editingOfferId ? Offer::query()->findOrFail($this->editingOfferId) : null;
            $saved = $service->saveOffer([
                'title' => $this->title,
                'code' => $this->code,
                'description' => $this->description,
                'offer_type' => $this->offerType,
                'discount_value' => $this->discountValue,
                'min_booking_amount' => $this->minBookingAmount,
                'max_discount_amount' => $this->maxDiscountAmount,
                'starts_at' => $this->startsAt ?: null,
                'expires_at' => $this->expiresAt ?: null,
                'usage_limit' => $this->usageLimit ?: null,
                'per_customer_limit' => $this->perCustomerLimit ?: null,
                'is_active' => $this->isActive,
            ], auth()->user(), $offer);

            $this->reset(['editingOfferId', 'title', 'code', 'description', 'discountValue', 'maxDiscountAmount', 'startsAt', 'expiresAt', 'usageLimit']);
            $this->activeTab = 'offers';
            $this->flashMessage = "Offer '{$saved->code}' saved.";
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function toggleOffer(int $offerId, OffersMarketingService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('offers.manage'), 403);
        $offer = Offer::query()->findOrFail($offerId);
        $updated = $service->toggleOfferStatus($offer, auth()->user());
        $this->flashMessage = "Offer '{$updated->code}' is now ".($updated->is_active ? 'active' : 'inactive').'.';
    }

    public function saveCampaign(OffersMarketingService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('campaigns.manage') || auth()->user()?->can('offers.manage'), 403);

        $this->validate(['campName' => ['required', 'string', 'max:150']]);
        $camp = $service->saveCampaign([
            'name' => $this->campName,
            'description' => $this->campDesc,
            'offer_id' => $this->campOfferId ?: null,
            'target_audience' => $this->campAudience,
            'status' => $this->campStatus,
        ], auth()->user());

        $this->reset(['campName', 'campDesc', 'campOfferId']);
        $this->flashMessage = "Campaign '{$camp->name}' created.";
    }

    public function dispatchCampaign(int $campaignId, OffersMarketingService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('campaigns.manage') || auth()->user()?->can('offers.manage'), 403);

        try {
            $camp = MarketingCampaign::query()->findOrFail($campaignId);
            $count = $service->dispatchCampaignNotifications($camp, auth()->user());
            $this->flashMessage = "Campaign dispatched to {$count} customer(s).";
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function saveBanner(OffersMarketingService $service): void
    {
        $this->resetMessages();
        abort_unless(auth()->user()?->can('banners.manage') || auth()->user()?->can('offers.manage'), 403);

        $this->validate([
            'bannerTitle' => ['required', 'string', 'max:150'],
            'bannerImagePath' => ['required', 'string', 'max:500'],
        ]);

        $banner = $service->saveBanner([
            'title' => $this->bannerTitle,
            'image_path' => $this->bannerImagePath,
            'target_url' => $this->bannerTargetUrl,
            'display_position' => $this->bannerPosition,
            'sort_order' => $this->bannerSortOrder,
        ], auth()->user());

        $this->reset(['bannerTitle', 'bannerImagePath', 'bannerTargetUrl']);
        $this->flashMessage = "Banner '{$banner->title}' saved.";
    }

    protected function resetMessages(): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
    }

    public function render(OffersMarketingService $service): View
    {
        return view('livewire.admin.offers.index', [
            'offers' => $this->activeTab === 'offers'
                ? $service->paginateOffers([
                    'search' => $this->search,
                    'offer_type' => $this->typeFilter,
                    'status' => $this->statusFilter,
                    'validity' => $this->validityFilter,
                ])
                : null,
            'allOffersList' => Offer::query()->orderBy('code')->get(['id', 'title', 'code']),
            'redemptions' => $this->activeTab === 'redemptions'
                ? OfferRedemption::query()->with(['offer:id,title,code', 'customer:id,name', 'booking:id,booking_number'])->latest('id')->paginate(15)
                : null,
            'campaigns' => $this->activeTab === 'campaigns'
                ? MarketingCampaign::query()->with(['offer:id,title,code'])->latest('id')->paginate(15)
                : null,
            'banners' => $this->activeTab === 'banners'
                ? PromotionalBanner::query()->orderBy('sort_order')->latest('id')->paginate(15)
                : null,
            'analytics' => $service->getAnalytics(),
        ]);
    }
}
