<?php

namespace App\Services\Admin;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Models\Booking;
use App\Models\BookingAddon;
use App\Models\CustomerSubscription;
use App\Models\MarketingCampaign;
use App\Models\MistriEarning;
use App\Models\MistriPayout;
use App\Models\Offer;
use App\Models\OfferRedemption;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\SubscriptionPlan;
use App\Models\SupportTicket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsAnalyticsService
{
    public const TIMEZONE = 'Asia/Kolkata';

    public const COLLECTED_PAYMENT_STATUSES = [
        PaymentStatus::Paid->value,
        PaymentStatus::PartiallyRefunded->value,
        PaymentStatus::Refunded->value,
    ];

    public const EXPORT_TYPES = [
        'bookings',
        'revenue',
        'customers',
        'mistris',
        'services',
        'payments',
        'subscriptions',
        'offers',
        'support_reviews',
    ];

    public function __construct(
        protected ActivityLogger $activityLogger,
    ) {}

    /**
     * Resolve Asia/Kolkata date boundaries into UTC CarbonImmutable instants.
     *
     * @param  array<string, mixed>  $filters
     * @return array{preset: string, from_ist: CarbonImmutable, to_ist: CarbonImmutable, from_utc: CarbonImmutable, to_utc: CarbonImmutable}
     */
    public function resolveDateRange(array $filters): array
    {
        $nowIst = CarbonImmutable::now(self::TIMEZONE);
        $preset = (string) ($filters['preset'] ?? '');

        if ($preset !== '' && $preset !== 'custom') {
            [$fromIst, $toIst] = match ($preset) {
                'today' => [$nowIst->startOfDay(), $nowIst->endOfDay()],
                '7d' => [$nowIst->subDays(6)->startOfDay(), $nowIst->endOfDay()],
                '90d' => [$nowIst->subDays(89)->startOfDay(), $nowIst->endOfDay()],
                'this_month' => [$nowIst->startOfMonth(), $nowIst->endOfDay()],
                default => [$nowIst->subDays(29)->startOfDay(), $nowIst->endOfDay()],
            };
        } else {
            $rawFrom = trim((string) ($filters['date_from'] ?? ''));
            $rawTo = trim((string) ($filters['date_to'] ?? ''));
            $fromIst = $rawFrom !== ''
                ? CarbonImmutable::parse($rawFrom, self::TIMEZONE)->startOfDay()
                : $nowIst->subDays(29)->startOfDay();
            $toIst = $rawTo !== ''
                ? CarbonImmutable::parse($rawTo, self::TIMEZONE)->endOfDay()
                : $nowIst->endOfDay();

            if ($toIst->lt($fromIst)) {
                $toIst = $fromIst->endOfDay();
            }
            $preset = ($rawFrom !== '' || $rawTo !== '') ? 'custom' : '30d';
        }

        return [
            'preset' => $preset,
            'from_ist' => $fromIst,
            'to_ist' => $toIst,
            'from_utc' => $fromIst->utc(),
            'to_utc' => $toIst->utc(),
        ];
    }

    /**
     * 1. Overview / Analytics Dashboard
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getOverviewReport(array $filters = []): array
    {
        $range = $this->resolveDateRange($filters);
        [$fromUtc, $toUtc] = [$range['from_utc'], $range['to_utc']];

        $bookingCounts = Booking::query()
            ->whereBetween('created_at', [$fromUtc, $toUtc])
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $totalBookings = array_sum($bookingCounts);
        $completedBookings = (int) ($bookingCounts[BookingStatus::Completed->value] ?? 0);
        $cancelledBookings = (int) ($bookingCounts[BookingStatus::Cancelled->value] ?? 0);
        $pendingBookings = (int) ($bookingCounts[BookingStatus::Pending->value] ?? 0);

        $revenueSummary = $this->computeRevenueTotals($fromUtc, $toUtc);

        $totalCustomers = User::query()->role('customer')->count();
        $newCustomers = User::query()->role('customer')->whereBetween('created_at', [$fromUtc, $toUtc])->count();
        $verifiedMistris = User::query()
            ->role('mistri')
            ->where('status', UserStatus::Active->value)
            ->whereHas('mistriProfile', fn ($q) => $q->where('verification_status', MistriVerificationStatus::Verified->value))
            ->count();

        $activePremium = CustomerSubscription::query()
            ->where('status', 'active')
            ->where('billing_interval_snapshot', '!=', 'free')
            ->count();

        $popularServices = Booking::query()
            ->whereBetween('bookings.created_at', [$fromUtc, $toUtc])
            ->join('services', 'bookings.service_id', '=', 'services.id')
            ->select('services.id', 'services.name', DB::raw('COUNT(*) as booking_count'))
            ->groupBy('services.id', 'services.name')
            ->orderByDesc('booking_count')
            ->limit(5)
            ->get()
            ->toArray();

        $popularCategories = Booking::query()
            ->whereBetween('bookings.created_at', [$fromUtc, $toUtc])
            ->join('services', 'bookings.service_id', '=', 'services.id')
            ->join('service_categories', 'services.category_id', '=', 'service_categories.id')
            ->select('service_categories.id', 'service_categories.name', DB::raw('COUNT(*) as booking_count'))
            ->groupBy('service_categories.id', 'service_categories.name')
            ->orderByDesc('booking_count')
            ->limit(5)
            ->get()
            ->toArray();

        $pendingWorkload = [
            'pending_bookings' => Booking::query()->where('status', BookingStatus::Pending->value)->count(),
            'pending_kyc' => User::query()->role('mistri')->whereHas('mistriProfile', fn ($q) => $q->where('verification_status', MistriVerificationStatus::Pending->value))->count(),
            'pending_refunds' => Refund::query()->where('status', 'pending')->count(),
            'open_tickets' => SupportTicket::query()->whereIn('status', ['open', 'in_progress', 'waiting_for_admin'])->count(),
            'pending_reviews' => Review::query()->where('status', 'pending')->count(),
        ];

        return [
            'range' => [
                'from' => $range['from_ist']->toDateString(),
                'to' => $range['to_ist']->toDateString(),
                'timezone' => self::TIMEZONE,
            ],
            'total_bookings' => $totalBookings,
            'status_distribution' => $bookingCounts,
            'completion_rate' => $totalBookings > 0 ? round(($completedBookings / $totalBookings) * 100, 2) : 0.0,
            'cancellation_rate' => $totalBookings > 0 ? round(($cancelledBookings / $totalBookings) * 100, 2) : 0.0,
            'pending_bookings' => $pendingBookings,
            'gross_revenue' => $revenueSummary['gross_collections'],
            'refunds_total' => $revenueSummary['refunds_total'],
            'net_revenue' => $revenueSummary['net_collections'],
            'total_customers' => $totalCustomers,
            'new_customers' => $newCustomers,
            'verified_active_mistris' => $verifiedMistris,
            'active_premium_subscriptions' => $activePremium,
            'popular_services' => $popularServices,
            'popular_categories' => $popularCategories,
            'pending_workload' => $pendingWorkload,
        ];
    }

    /**
     * 2. Booking Reports
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getBookingReport(array $filters = [], int $perPage = 15): array
    {
        $range = $this->resolveDateRange($filters);
        $base = Booking::query()->whereBetween('bookings.created_at', [$range['from_utc'], $range['to_utc']]);

        if (! empty($filters['status'])) {
            $base->where('bookings.status', (string) $filters['status']);
        }
        if (! empty($filters['service_id'])) {
            $base->where('bookings.service_id', (int) $filters['service_id']);
        }
        if (! empty($filters['category_id'])) {
            $catId = (int) $filters['category_id'];
            $base->whereHas('service', fn ($q) => $q->where('category_id', $catId));
        }
        if (! empty($filters['mistri_id'])) {
            $base->where('bookings.mistri_id', (int) $filters['mistri_id']);
        }

        $statusCounts = (clone $base)
            ->select('bookings.status', DB::raw('COUNT(*) as total'))
            ->groupBy('bookings.status')
            ->pluck('total', 'status')
            ->all();

        $total = array_sum($statusCounts);
        $completed = (int) ($statusCounts[BookingStatus::Completed->value] ?? 0);
        $confirmedOrStarted = (int) ($statusCounts[BookingStatus::Confirmed->value] ?? 0)
            + (int) ($statusCounts[BookingStatus::InProgress->value] ?? 0)
            + $completed;

        $trendRows = (clone $base)
            ->select(['id', 'created_at', 'status', 'estimated_total_snapshot'])
            ->get()
            ->groupBy(fn (Booking $b) => $b->created_at->timezone(self::TIMEZONE)->toDateString())
            ->map(fn (Collection $day, string $date) => [
                'date' => $date,
                'total' => $day->count(),
                'completed' => $day->where('status', BookingStatus::Completed)->count(),
                'booking_value' => round((float) $day->sum('estimated_total_snapshot'), 2),
            ])
            ->sortKeys()
            ->values()
            ->all();

        $selectedMistriBreakdown = (clone $base)
            ->join('users', 'bookings.mistri_id', '=', 'users.id')
            ->select('users.id as mistri_id', 'users.name as mistri_name', DB::raw('COUNT(*) as total_requests'))
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('total_requests')
            ->limit(10)
            ->get()
            ->toArray();

        $rows = (clone $base)
            ->with(['customer:id,name,phone', 'mistri:id,name', 'service:id,name'])
            ->latest('bookings.id')
            ->paginate($perPage);

        return [
            'summary' => [
                'total' => $total,
                'completed' => $completed,
                'cancelled' => (int) ($statusCounts[BookingStatus::Cancelled->value] ?? 0),
                'rejected' => (int) ($statusCounts[BookingStatus::Rejected->value] ?? 0),
                'expired' => (int) ($statusCounts[BookingStatus::Expired->value] ?? 0),
                'pending' => (int) ($statusCounts[BookingStatus::Pending->value] ?? 0),
                'conversion_rate' => $total > 0 ? round(($confirmedOrStarted / $total) * 100, 2) : 0.0,
                'completion_rate' => $total > 0 ? round(($completed / $total) * 100, 2) : 0.0,
            ],
            'trends' => $trendRows,
            'mistri_selection' => $selectedMistriBreakdown,
            'rows' => $rows,
        ];
    }

    /**
     * 3. Revenue Reports
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getRevenueReport(array $filters = []): array
    {
        $range = $this->resolveDateRange($filters);
        [$fromUtc, $toUtc] = [$range['from_utc'], $range['to_utc']];
        $rawGranularity = (string) ($filters['granularity'] ?? 'daily');
        $granularity = in_array($rawGranularity, ['daily', 'weekly', 'monthly', 'yearly'], true)
            ? $rawGranularity
            : 'daily';

        $totals = $this->computeRevenueTotals($fromUtc, $toUtc);

        $paidPayments = Payment::query()
            ->whereIn('status', self::COLLECTED_PAYMENT_STATUSES)
            ->whereBetween(DB::raw('COALESCE(paid_at, created_at)'), [$fromUtc, $toUtc])
            ->get(['id', 'payment_purpose', 'payment_method', 'gateway_key', 'amount', 'refunded_amount', 'paid_at', 'created_at']);

        $byMethod = $paidPayments
            ->groupBy(fn (Payment $p) => $p->payment_method->value)
            ->map(fn (Collection $grp, string $method) => [
                'method' => $method,
                'count' => $grp->count(),
                'gross' => round((float) $grp->sum('amount'), 2),
                'refunded' => round((float) $grp->sum('refunded_amount'), 2),
                'net' => round((float) $grp->sum('amount') - (float) $grp->sum('refunded_amount'), 2),
            ])
            ->values()
            ->all();

        $byGateway = $paidPayments
            ->where('payment_method', PaymentMethod::OnlineGateway)
            ->groupBy(fn (Payment $p) => $p->gateway_key ?: 'unknown')
            ->map(fn (Collection $grp, string $gw) => [
                'gateway' => $gw,
                'count' => $grp->count(),
                'gross' => round((float) $grp->sum('amount'), 2),
                'refunded' => round((float) $grp->sum('refunded_amount'), 2),
                'net' => round((float) $grp->sum('amount') - (float) $grp->sum('refunded_amount'), 2),
            ])
            ->values()
            ->all();

        $trends = $paidPayments
            ->groupBy(function (Payment $p) use ($granularity): string {
                $dt = ($p->paid_at ?? $p->created_at)->timezone(self::TIMEZONE);

                return match ($granularity) {
                    'weekly' => $dt->startOfWeek()->format('Y-m-d'),
                    'monthly' => $dt->format('Y-m'),
                    'yearly' => $dt->format('Y'),
                    default => $dt->format('Y-m-d'),
                };
            })
            ->map(fn (Collection $grp, string $bucket) => [
                'bucket' => $bucket,
                'gross' => round((float) $grp->sum('amount'), 2),
                'refunded' => round((float) $grp->sum('refunded_amount'), 2),
                'net' => round((float) $grp->sum('amount') - (float) $grp->sum('refunded_amount'), 2),
            ])
            ->sortKeys()
            ->values()
            ->all();

        $earningsSummary = MistriEarning::query()
            ->whereBetween('created_at', [$fromUtc, $toUtc])
            ->selectRaw('COALESCE(SUM(gross_amount),0) as gross, COALESCE(SUM(commission_amount),0) as commission, COALESCE(SUM(net_amount),0) as mistri_net')
            ->first();

        $payoutTotal = (float) MistriPayout::query()
            ->where('status', 'paid')
            ->whereBetween(DB::raw('COALESCE(processed_at, created_at)'), [$fromUtc, $toUtc])
            ->sum('amount');

        $bookingValueTotal = (float) Booking::query()
            ->whereBetween('created_at', [$fromUtc, $toUtc])
            ->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::Rejected->value, BookingStatus::Expired->value])
            ->sum('estimated_total_snapshot');

        return [
            'summary' => array_merge($totals, [
                'booking_value_total' => round($bookingValueTotal, 2),
                'commission_total' => round((float) ($earningsSummary->commission ?? 0), 2),
                'mistri_earnings_net' => round((float) ($earningsSummary->mistri_net ?? 0), 2),
                'payouts_paid' => round($payoutTotal, 2),
            ]),
            'by_method' => $byMethod,
            'by_gateway' => $byGateway,
            'trends' => $trends,
        ];
    }

    /**
     * 4. Customer Reports
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getCustomerReport(array $filters = [], int $perPage = 15): array
    {
        $range = $this->resolveDateRange($filters);
        [$fromUtc, $toUtc] = [$range['from_utc'], $range['to_utc']];

        $totalCustomers = User::query()->role('customer')->count();
        $activeCustomers = User::query()->role('customer')->where('status', UserStatus::Active->value)->count();
        $inactiveCustomers = $totalCustomers - $activeCustomers;
        $newRegistrations = User::query()->role('customer')->whereBetween('created_at', [$fromUtc, $toUtc])->count();

        $premiumCustomerIds = CustomerSubscription::query()
            ->where('status', 'active')
            ->where('billing_interval_snapshot', '!=', 'free')
            ->pluck('customer_id')
            ->unique()
            ->all();

        $repeatCustomers = Booking::query()
            ->whereBetween('created_at', [$fromUtc, $toUtc])
            ->select('customer_id', DB::raw('COUNT(*) as cnt'))
            ->groupBy('customer_id')
            ->having('cnt', '>=', 2)
            ->get()
            ->count();

        $registrationTrends = User::query()
            ->role('customer')
            ->whereBetween('created_at', [$fromUtc, $toUtc])
            ->get(['id', 'created_at'])
            ->groupBy(fn (User $u) => $u->created_at->timezone(self::TIMEZONE)->toDateString())
            ->map(fn (Collection $grp, string $date) => ['date' => $date, 'count' => $grp->count()])
            ->sortKeys()
            ->values()
            ->all();

        $rows = User::query()
            ->role('customer')
            ->select(['users.id', 'users.name', 'users.phone', 'users.status', 'users.created_at'])
            ->latest('users.id')
            ->paginate($perPage);

        $custIds = $rows->getCollection()->pluck('id')->all();

        $custBookings = Booking::query()
            ->whereIn('customer_id', $custIds ?: [0])
            ->whereBetween('created_at', [$fromUtc, $toUtc])
            ->select('customer_id', DB::raw('COUNT(*) as total'))
            ->groupBy('customer_id')
            ->pluck('total', 'customer_id');

        $custSpend = Payment::query()
            ->whereIn('customer_id', $custIds ?: [0])
            ->whereIn('status', self::COLLECTED_PAYMENT_STATUSES)
            ->whereBetween(DB::raw('COALESCE(paid_at, created_at)'), [$fromUtc, $toUtc])
            ->selectRaw('customer_id, COALESCE(SUM(amount),0) as total')
            ->groupBy('customer_id')
            ->pluck('total', 'customer_id');

        $rows->getCollection()->each(function (User $u) use ($custBookings, $custSpend): void {
            $u->setAttribute('bookings_count', (int) ($custBookings[$u->id] ?? 0));
            $u->setAttribute('spent_total', round((float) ($custSpend[$u->id] ?? 0), 2));
        });

        return [
            'summary' => [
                'total_customers' => $totalCustomers,
                'active_customers' => $activeCustomers,
                'inactive_customers' => $inactiveCustomers,
                'new_registrations' => $newRegistrations,
                'premium_customers' => count($premiumCustomerIds),
                'free_customers' => max(0, $totalCustomers - count($premiumCustomerIds)),
                'repeat_customers' => $repeatCustomers,
            ],
            'registration_trends' => $registrationTrends,
            'rows' => $rows,
        ];
    }

    /**
     * 5. Mistri Performance Reports
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getMistriPerformanceReport(array $filters = [], int $perPage = 15): array
    {
        $range = $this->resolveDateRange($filters);
        [$fromUtc, $toUtc] = [$range['from_utc'], $range['to_utc']];

        $mistris = User::query()
            ->role('mistri')
            ->with(['mistriProfile:id,user_id,provider_code,verification_status,avg_rating,total_reviews'])
            ->when(! empty($filters['verification_status']), fn ($q) => $q->whereHas('mistriProfile', fn ($p) => $p->where('verification_status', (string) $filters['verification_status'])))
            ->select(['id', 'name', 'phone', 'status'])
            ->paginate($perPage);

        $mistriIds = $mistris->getCollection()->pluck('id')->all();

        $bookingStats = Booking::query()
            ->whereIn('mistri_id', $mistriIds ?: [0])
            ->whereBetween('created_at', [$fromUtc, $toUtc])
            ->selectRaw("
                mistri_id,
                COUNT(*) as total_bookings,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_bookings,
                SUM(CASE WHEN status IN ('accepted','confirmed','in_progress','completed') THEN 1 ELSE 0 END) as accepted_bookings,
                SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected_bookings
            ")
            ->groupBy('mistri_id')
            ->get()
            ->keyBy('mistri_id');

        $earnings = MistriEarning::query()
            ->whereIn('mistri_id', $mistriIds ?: [0])
            ->whereBetween('created_at', [$fromUtc, $toUtc])
            ->selectRaw('mistri_id, COALESCE(SUM(net_amount),0) as net_earned')
            ->groupBy('mistri_id')
            ->pluck('net_earned', 'mistri_id');

        $payouts = MistriPayout::query()
            ->whereIn('mistri_id', $mistriIds ?: [0])
            ->where('status', 'paid')
            ->whereBetween(DB::raw('COALESCE(processed_at, created_at)'), [$fromUtc, $toUtc])
            ->selectRaw('mistri_id, COALESCE(SUM(amount),0) as paid_out')
            ->groupBy('mistri_id')
            ->pluck('paid_out', 'mistri_id');

        $mistris->getCollection()->transform(function (User $u) use ($bookingStats, $earnings, $payouts): array {
            $stat = $bookingStats->get($u->id);
            $total = (int) ($stat->total_bookings ?? 0);
            $accepted = (int) ($stat->accepted_bookings ?? 0);
            $rejected = (int) ($stat->rejected_bookings ?? 0);

            return [
                'id' => $u->id,
                'name' => $u->name,
                'provider_code' => $u->mistriProfile?->provider_code ?? '—',
                'verification_status' => $u->mistriProfile?->verification_status?->value ?? 'unknown',
                'account_status' => $u->status->value,
                'total_bookings' => $total,
                'completed_bookings' => (int) ($stat->completed_bookings ?? 0),
                'acceptance_rate' => $total > 0 ? round(($accepted / $total) * 100, 2) : 0.0,
                'rejection_rate' => $total > 0 ? round(($rejected / $total) * 100, 2) : 0.0,
                'avg_rating' => (float) ($u->mistriProfile?->avg_rating ?? 0),
                'approved_reviews' => (int) ($u->mistriProfile?->total_reviews ?? 0),
                'net_earnings' => round((float) ($earnings[$u->id] ?? 0), 2),
                'payouts_paid' => round((float) ($payouts[$u->id] ?? 0), 2),
            ];
        });

        return [
            'summary' => [
                'total_mistris' => User::query()->role('mistri')->count(),
                'verified_mistris' => User::query()->role('mistri')->whereHas('mistriProfile', fn ($q) => $q->where('verification_status', MistriVerificationStatus::Verified->value))->count(),
            ],
            'rows' => $mistris,
        ];
    }

    /**
     * 6. Service & Category Reports
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getServiceCategoryReport(array $filters = []): array
    {
        $range = $this->resolveDateRange($filters);
        [$fromUtc, $toUtc] = [$range['from_utc'], $range['to_utc']];

        $services = Service::query()
            ->with('category:id,name')
            ->select(['id', 'category_id', 'name', 'base_price', 'is_active'])
            ->get()
            ->map(function (Service $s) use ($fromUtc, $toUtc): array {
                $bookingCount = Booking::query()
                    ->where('service_id', $s->id)
                    ->whereBetween('created_at', [$fromUtc, $toUtc])
                    ->count();

                $collectedRevenue = (float) Payment::query()
                    ->whereIn('payments.status', self::COLLECTED_PAYMENT_STATUSES)
                    ->whereBetween(DB::raw('COALESCE(payments.paid_at, payments.created_at)'), [$fromUtc, $toUtc])
                    ->join('bookings', 'payments.booking_id', '=', 'bookings.id')
                    ->where('bookings.service_id', $s->id)
                    ->sum('payments.amount');

                return [
                    'id' => $s->id,
                    'name' => $s->name,
                    'category_name' => $s->category?->name ?? '—',
                    'is_active' => (bool) $s->is_active,
                    'booking_count' => $bookingCount,
                    'collected_revenue' => round($collectedRevenue, 2),
                ];
            })
            ->sortByDesc('booking_count')
            ->values()
            ->all();

        $categories = ServiceCategory::query()
            ->select(['id', 'name', 'is_active'])
            ->get()
            ->map(function (ServiceCategory $cat) use ($fromUtc, $toUtc): array {
                $bookingCount = Booking::query()
                    ->whereBetween('bookings.created_at', [$fromUtc, $toUtc])
                    ->join('services', 'bookings.service_id', '=', 'services.id')
                    ->where('services.category_id', $cat->id)
                    ->count();

                $collectedRevenue = (float) Payment::query()
                    ->whereIn('payments.status', self::COLLECTED_PAYMENT_STATUSES)
                    ->whereBetween(DB::raw('COALESCE(payments.paid_at, payments.created_at)'), [$fromUtc, $toUtc])
                    ->join('bookings', 'payments.booking_id', '=', 'bookings.id')
                    ->join('services', 'bookings.service_id', '=', 'services.id')
                    ->where('services.category_id', $cat->id)
                    ->sum('payments.amount');

                return [
                    'id' => $cat->id,
                    'name' => $cat->name,
                    'is_active' => (bool) $cat->is_active,
                    'booking_count' => $bookingCount,
                    'collected_revenue' => round($collectedRevenue, 2),
                ];
            })
            ->sortByDesc('booking_count')
            ->values()
            ->all();

        $addons = BookingAddon::query()
            ->whereHas('booking', fn ($q) => $q->whereBetween('created_at', [$fromUtc, $toUtc]))
            ->select('addon_name_snapshot', DB::raw('COUNT(*) as usage_count'), DB::raw('COALESCE(SUM(addon_price_snapshot),0) as addon_value'))
            ->groupBy('addon_name_snapshot')
            ->orderByDesc('usage_count')
            ->limit(15)
            ->get()
            ->toArray();

        return [
            'summary' => [
                'active_services' => Service::query()->where('is_active', true)->count(),
                'inactive_services' => Service::query()->where('is_active', false)->count(),
            ],
            'services' => $services,
            'categories' => $categories,
            'addons' => $addons,
        ];
    }

    /**
     * 7. Payment & Transaction Reports (Never exposes credentials/secrets)
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getPaymentReport(array $filters = [], int $perPage = 15): array
    {
        $range = $this->resolveDateRange($filters);
        $base = Payment::query()->whereBetween('created_at', [$range['from_utc'], $range['to_utc']]);

        if (! empty($filters['status'])) {
            $base->where('status', (string) $filters['status']);
        }
        if (! empty($filters['gateway_key'])) {
            $base->where('gateway_key', (string) $filters['gateway_key']);
        }

        $statusCounts = (clone $base)
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $rows = (clone $base)
            ->with(['customer:id,name', 'booking:id,booking_number'])
            ->select([
                'id', 'payment_number', 'payment_purpose', 'booking_id', 'customer_subscription_id',
                'customer_id', 'payment_method', 'status', 'amount', 'refunded_amount',
                'currency', 'gateway_key', 'gateway_order_id', 'gateway_payment_id', 'reference_number', 'paid_at', 'created_at',
            ])
            ->latest('id')
            ->paginate($perPage);

        return [
            'status_counts' => $statusCounts,
            'rows' => $rows,
        ];
    }

    /**
     * 8. Subscription Reports
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getSubscriptionReport(array $filters = []): array
    {
        $range = $this->resolveDateRange($filters);
        [$fromUtc, $toUtc] = [$range['from_utc'], $range['to_utc']];

        $statusCounts = CustomerSubscription::query()
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $activePremium = CustomerSubscription::query()
            ->where('status', 'active')
            ->where('billing_interval_snapshot', '!=', 'free')
            ->count();

        $totalCustomers = User::query()->role('customer')->count();

        $plans = SubscriptionPlan::query()
            ->orderBy('display_order')
            ->get(['id', 'name', 'billing_interval', 'price'])
            ->map(function (SubscriptionPlan $plan) use ($fromUtc, $toUtc): array {
                $subCount = CustomerSubscription::query()
                    ->where('plan_id', $plan->id)
                    ->whereBetween('created_at', [$fromUtc, $toUtc])
                    ->count();

                $collected = (float) Payment::query()
                    ->where('payment_purpose', 'subscription')
                    ->whereIn('status', self::COLLECTED_PAYMENT_STATUSES)
                    ->whereBetween(DB::raw('COALESCE(paid_at, created_at)'), [$fromUtc, $toUtc])
                    ->whereHas('customerSubscription', fn ($q) => $q->where('plan_id', $plan->id))
                    ->sum('amount');

                return [
                    'id' => $plan->id,
                    'name' => $plan->name,
                    'billing_interval' => $plan->billing_interval,
                    'price' => (float) $plan->price,
                    'subscriptions_in_range' => $subCount,
                    'collected_revenue' => round($collected, 2),
                ];
            })
            ->all();

        $renewalsInRange = CustomerSubscription::query()
            ->whereNotNull('renewed_from_id')
            ->where('status', 'active')
            ->whereBetween('created_at', [$fromUtc, $toUtc])
            ->count();

        $expiredInRange = CustomerSubscription::query()
            ->where('status', 'expired')
            ->whereBetween(DB::raw('COALESCE(expired_at, updated_at)'), [$fromUtc, $toUtc])
            ->count();

        return [
            'summary' => [
                'status_counts' => $statusCounts,
                'active_premium' => $activePremium,
                'free_customers' => max(0, $totalCustomers - $activePremium),
                'renewals_in_range' => $renewalsInRange,
                'expired_in_range' => $expiredInRange,
                'subscription_collections' => round((float) Payment::query()
                    ->where('payment_purpose', 'subscription')
                    ->whereIn('status', self::COLLECTED_PAYMENT_STATUSES)
                    ->whereBetween(DB::raw('COALESCE(paid_at, created_at)'), [$fromUtc, $toUtc])
                    ->sum('amount'), 2),
            ],
            'plans' => $plans,
        ];
    }

    /**
     * 9. Offers & Coupon Reports (No invented impressions/clicks)
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getOffersCouponReport(array $filters = []): array
    {
        $range = $this->resolveDateRange($filters);
        [$fromUtc, $toUtc] = [$range['from_utc'], $range['to_utc']];

        $offers = Offer::query()
            ->orderByDesc('id')
            ->get(['id', 'title', 'code', 'offer_type', 'discount_value', 'is_active', 'is_premium_only'])
            ->map(function (Offer $offer) use ($fromUtc, $toUtc): array {
                $redemptions = OfferRedemption::query()
                    ->where('offer_id', $offer->id)
                    ->where('status', 'applied')
                    ->whereBetween('created_at', [$fromUtc, $toUtc]);

                return [
                    'id' => $offer->id,
                    'title' => $offer->title,
                    'code' => $offer->code,
                    'is_active' => (bool) $offer->is_active,
                    'is_premium_only' => (bool) $offer->is_premium_only,
                    'redemption_count' => (clone $redemptions)->count(),
                    'total_discount' => round((float) (clone $redemptions)->sum('discount_amount'), 2),
                    'booking_total_after_discount' => round((float) (clone $redemptions)->sum('final_amount'), 2),
                ];
            })
            ->all();

        $campaigns = MarketingCampaign::query()
            ->whereBetween('created_at', [$fromUtc, $toUtc])
            ->get(['id', 'name', 'status', 'target_audience', 'notifications_sent_count', 'last_dispatched_at'])
            ->map(fn (MarketingCampaign $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'status' => $c->status,
                'target_audience' => $c->target_audience,
                'notifications_sent_count' => (int) $c->notifications_sent_count,
                'dispatched_at' => $c->last_dispatched_at?->timezone(self::TIMEZONE)->toDateTimeString(),
            ])
            ->all();

        return [
            'offers' => $offers,
            'campaigns' => $campaigns,
        ];
    }

    /**
     * 10. Support & Review Reports
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getSupportReviewReport(array $filters = []): array
    {
        $range = $this->resolveDateRange($filters);
        [$fromUtc, $toUtc] = [$range['from_utc'], $range['to_utc']];

        $ticketsBase = SupportTicket::query()->whereBetween('created_at', [$fromUtc, $toUtc]);
        $ticketByStatus = (clone $ticketsBase)->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status')->all();
        $ticketByCategory = (clone $ticketsBase)->select('category', DB::raw('COUNT(*) as total'))->groupBy('category')->pluck('total', 'category')->all();
        $ticketByPriority = (clone $ticketsBase)->select('priority', DB::raw('COUNT(*) as total'))->groupBy('priority')->pluck('total', 'priority')->all();

        $resolvedTickets = (clone $ticketsBase)->whereNotNull('resolved_at')->get(['created_at', 'resolved_at']);
        $avgResolutionMinutes = $resolvedTickets->isNotEmpty()
            ? round($resolvedTickets->avg(fn (SupportTicket $t) => $t->created_at->diffInMinutes($t->resolved_at)), 1)
            : null;

        $reviewsBase = Review::query()->whereBetween('created_at', [$fromUtc, $toUtc]);
        $reviewByStatus = (clone $reviewsBase)->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status')->all();
        $reviewRatings = (clone $reviewsBase)->where('status', 'approved')->select('rating', DB::raw('COUNT(*) as total'))->groupBy('rating')->pluck('total', 'rating')->all();

        return [
            'support' => [
                'total_tickets' => array_sum($ticketByStatus),
                'by_status' => $ticketByStatus,
                'by_category' => $ticketByCategory,
                'by_priority' => $ticketByPriority,
                'resolved_count' => $resolvedTickets->count(),
                'avg_resolution_minutes' => $avgResolutionMinutes,
            ],
            'reviews' => [
                'total_reviews' => array_sum($reviewByStatus),
                'by_status' => $reviewByStatus,
                'approved_rating_distribution' => $reviewRatings,
            ],
        ];
    }

    /**
     * 11. Export Center — Memory-safe streaming CSV with formula-injection protection.
     *
     * @param  array<string, mixed>  $filters
     */
    public function streamCsvExport(string $type, array $filters, User $actor): StreamedResponse
    {
        if (! in_array($type, self::EXPORT_TYPES, true)) {
            $type = 'bookings';
        }

        $range = $this->resolveDateRange($filters);
        $filename = "mistri_da_{$type}_report_".now(self::TIMEZONE)->format('Ymd_His').'.csv';

        $this->activityLogger->log('report.exported', "Exported {$type} CSV report", $actor, newValues: ['type' => $type, 'from' => $range['from_ist']->toDateString(), 'to' => $range['to_ist']->toDateString()]);

        return response()->streamDownload(function () use ($type, $filters, $range): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            $writeRow = function (array $row) use ($out): void {
                fputcsv($out, array_map($this->sanitizeCsvCell(...), $row));
            };

            match ($type) {
                'bookings' => $this->writeBookingsCsv($writeRow, $filters, $range),
                'revenue' => $this->writeRevenueCsv($writeRow, $filters),
                'customers' => $this->writeCustomersCsv($writeRow, $filters),
                'mistris' => $this->writeMistrisCsv($writeRow, $filters),
                'services' => $this->writeServicesCsv($writeRow, $filters),
                'payments' => $this->writePaymentsCsv($writeRow, $filters, $range),
                'subscriptions' => $this->writeSubscriptionsCsv($writeRow, $filters),
                'offers' => $this->writeOffersCsv($writeRow, $filters),
                'support_reviews' => $this->writeSupportReviewsCsv($writeRow, $filters),
            };

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    public function sanitizeCsvCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str) === 1) {
            return "'".$str;
        }

        return $str;
    }

    /**
     * @return array{gross_collections: float, refunds_total: float, net_collections: float}
     */
    protected function computeRevenueTotals(CarbonImmutable $fromUtc, CarbonImmutable $toUtc): array
    {
        $gross = (float) Payment::query()
            ->whereIn('status', self::COLLECTED_PAYMENT_STATUSES)
            ->whereBetween(DB::raw('COALESCE(paid_at, created_at)'), [$fromUtc, $toUtc])
            ->sum('amount');

        $refunds = (float) Refund::query()
            ->where('status', 'completed')
            ->whereBetween(DB::raw('COALESCE(processed_at, created_at)'), [$fromUtc, $toUtc])
            ->sum('amount');

        return [
            'gross_collections' => round($gross, 2),
            'refunds_total' => round($refunds, 2),
            'net_collections' => round(max(0, $gross - $refunds), 2),
        ];
    }

    /**
     * @param  callable(list<mixed>): void  $writeRow
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $range
     */
    protected function writeBookingsCsv(callable $writeRow, array $filters, array $range): void
    {
        $writeRow(['Booking #', 'Customer', 'Mistri', 'Service', 'Status', 'Priority Booking', 'Estimated Total (INR)', 'Created At (IST)']);
        Booking::query()
            ->whereBetween('created_at', [$range['from_utc'], $range['to_utc']])
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', (string) $filters['status']))
            ->with(['customer:id,name', 'mistri:id,name', 'service:id,name'])
            ->orderBy('id')
            ->chunkById(200, function (Collection $chunk) use ($writeRow): void {
                foreach ($chunk as $b) {
                    $writeRow([
                        $b->booking_number,
                        $b->customer?->name ?? '—',
                        $b->mistri?->name ?? '—',
                        $b->service?->name ?? '—',
                        $b->status->value,
                        $b->is_priority_booking ? 'Yes' : 'No',
                        number_format((float) $b->estimated_total_snapshot, 2, '.', ''),
                        $b->created_at?->timezone(self::TIMEZONE)->format('Y-m-d H:i:s'),
                    ]);
                }
            });
    }

    /**
     * @param  callable(list<mixed>): void  $writeRow
     * @param  array<string, mixed>  $filters
     */
    protected function writeRevenueCsv(callable $writeRow, array $filters): void
    {
        $report = $this->getRevenueReport($filters);
        $writeRow(['Bucket', 'Gross Collections (INR)', 'Refunded (INR)', 'Net Collections (INR)']);
        foreach ($report['trends'] as $row) {
            $writeRow([$row['bucket'], $row['gross'], $row['refunded'], $row['net']]);
        }
    }

    /**
     * @param  callable(list<mixed>): void  $writeRow
     * @param  array<string, mixed>  $filters
     */
    protected function writeCustomersCsv(callable $writeRow, array $filters): void
    {
        $report = $this->getCustomerReport($filters, 500);
        $writeRow(['Customer ID', 'Name', 'Status', 'Bookings in Range', 'Total Paid (INR)']);
        foreach ($report['rows'] as $row) {
            $writeRow([$row->id, $row->name, $row->status->value, $row->bookings_count, round((float) ($row->spent_total ?? 0), 2)]);
        }
    }

    /**
     * @param  callable(list<mixed>): void  $writeRow
     * @param  array<string, mixed>  $filters
     */
    protected function writeMistrisCsv(callable $writeRow, array $filters): void
    {
        $report = $this->getMistriPerformanceReport($filters, 500);
        $writeRow(['Mistri', 'Code', 'Verification', 'Total Bookings', 'Completed', 'Acceptance %', 'Avg Rating', 'Net Earnings (INR)']);
        foreach ($report['rows'] as $row) {
            $writeRow([$row['name'], $row['provider_code'], $row['verification_status'], $row['total_bookings'], $row['completed_bookings'], $row['acceptance_rate'], $row['avg_rating'], $row['net_earnings']]);
        }
    }

    /**
     * @param  callable(list<mixed>): void  $writeRow
     * @param  array<string, mixed>  $filters
     */
    protected function writeServicesCsv(callable $writeRow, array $filters): void
    {
        $report = $this->getServiceCategoryReport($filters);
        $writeRow(['Service', 'Category', 'Active', 'Bookings', 'Collected Revenue (INR)']);
        foreach ($report['services'] as $row) {
            $writeRow([$row['name'], $row['category_name'], $row['is_active'] ? 'Yes' : 'No', $row['booking_count'], $row['collected_revenue']]);
        }
    }

    /**
     * @param  callable(list<mixed>): void  $writeRow
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $range
     */
    protected function writePaymentsCsv(callable $writeRow, array $filters, array $range): void
    {
        $writeRow(['Payment #', 'Purpose', 'Customer', 'Method', 'Gateway', 'Status', 'Amount (INR)', 'Refunded (INR)', 'Gateway Order ID', 'Created At (IST)']);
        Payment::query()
            ->whereBetween('created_at', [$range['from_utc'], $range['to_utc']])
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', (string) $filters['status']))
            ->with('customer:id,name')
            ->orderBy('id')
            ->chunkById(200, function (Collection $chunk) use ($writeRow): void {
                foreach ($chunk as $p) {
                    $writeRow([
                        $p->payment_number,
                        $p->payment_purpose ?? 'booking',
                        $p->customer?->name ?? '—',
                        $p->payment_method->value,
                        $p->gateway_key ?? '—',
                        $p->status->value,
                        number_format((float) $p->amount, 2, '.', ''),
                        number_format((float) $p->refunded_amount, 2, '.', ''),
                        $p->gateway_order_id ?? '—',
                        $p->created_at?->timezone(self::TIMEZONE)->format('Y-m-d H:i:s'),
                    ]);
                }
            });
    }

    /**
     * @param  callable(list<mixed>): void  $writeRow
     * @param  array<string, mixed>  $filters
     */
    protected function writeSubscriptionsCsv(callable $writeRow, array $filters): void
    {
        $report = $this->getSubscriptionReport($filters);
        $writeRow(['Plan', 'Interval', 'Price (INR)', 'Subscriptions in Range', 'Collected Revenue (INR)']);
        foreach ($report['plans'] as $row) {
            $writeRow([$row['name'], $row['billing_interval'], $row['price'], $row['subscriptions_in_range'], $row['collected_revenue']]);
        }
    }

    /**
     * @param  callable(list<mixed>): void  $writeRow
     * @param  array<string, mixed>  $filters
     */
    protected function writeOffersCsv(callable $writeRow, array $filters): void
    {
        $report = $this->getOffersCouponReport($filters);
        $writeRow(['Offer Title', 'Code', 'Premium Only', 'Redemptions', 'Discount Total (INR)', 'Booking Total After Discount (INR)']);
        foreach ($report['offers'] as $row) {
            $writeRow([$row['title'], $row['code'], $row['is_premium_only'] ? 'Yes' : 'No', $row['redemption_count'], $row['total_discount'], $row['booking_total_after_discount']]);
        }
    }

    /**
     * @param  callable(list<mixed>): void  $writeRow
     * @param  array<string, mixed>  $filters
     */
    protected function writeSupportReviewsCsv(callable $writeRow, array $filters): void
    {
        $report = $this->getSupportReviewReport($filters);
        $writeRow(['Metric', 'Value']);
        $writeRow(['Total Support Tickets', $report['support']['total_tickets']]);
        $writeRow(['Resolved Tickets', $report['support']['resolved_count']]);
        $writeRow(['Avg Resolution Minutes', $report['support']['avg_resolution_minutes'] ?? 'Unavailable']);
        $writeRow(['Total Reviews', $report['reviews']['total_reviews']]);
    }
}
