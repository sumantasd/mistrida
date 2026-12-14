<?php

namespace App\Services\Admin;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PaymentStatus;
use App\Models\AuthAuditLog;
use App\Models\Booking;
use App\Models\CustomerProfile;
use App\Models\MistriProfile;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Auth\AuthAuditService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class AdminDashboardService
{
    private const TIMEZONE = 'Asia/Kolkata';

    public function __construct(
        private readonly AuthAuditService $auditService,
    ) {}

    /**
     * Gather real database KPIs, charts, and activity summaries for the Admin Dashboard.
     *
     * @return array<string, mixed>
     */
    public function getDashboardData(User $viewer, int $days = 7, string $search = ''): array
    {
        $days = in_array($days, [7, 30], true) ? $days : 7;
        $nowIst = CarbonImmutable::now(self::TIMEZONE);
        $rangeStartDb = $this->toDbTimestamp($nowIst->subDays($days - 1)->startOfDay());
        $todayStartDb = $this->toDbTimestamp($nowIst->startOfDay());
        $todayEndDb = $this->toDbTimestamp($nowIst->endOfDay());

        $canViewCustomers = $viewer->hasAnyRole(['super_admin', 'admin']) || $viewer->can('customers.manage');
        $canViewMistris = $viewer->hasAnyRole(['super_admin', 'admin']) || $viewer->can('mistris.manage') || $viewer->can('mistris.verify');
        $canViewBookings = $viewer->hasAnyRole(['super_admin', 'admin']) || $viewer->can('bookings.view');
        $canViewPayments = $viewer->hasAnyRole(['super_admin', 'admin']) || $viewer->can('payments.view');
        $canViewRefunds = $viewer->hasAnyRole(['super_admin', 'admin']) || $viewer->can('refunds.view');
        $canViewAuditLogs = $viewer->hasAnyRole(['super_admin', 'admin']) || $viewer->can('audit_logs.view');

        $totalCustomers = CustomerProfile::query()->count();
        $newCustomersInRange = CustomerProfile::query()
            ->where('created_at', '>=', $rangeStartDb)
            ->count();

        $mistriAggregates = MistriProfile::query()
            ->selectRaw('COUNT(*) as total_count')
            ->selectRaw('SUM(CASE WHEN verification_status = ? THEN 1 ELSE 0 END) as verified_count', [MistriVerificationStatus::Verified->value])
            ->selectRaw('SUM(CASE WHEN verification_status = ? THEN 1 ELSE 0 END) as pending_count', [MistriVerificationStatus::Pending->value])
            ->first();

        $totalMistris = (int) ($mistriAggregates?->total_count ?? 0);
        $verifiedMistris = (int) ($mistriAggregates?->verified_count ?? 0);
        $pendingVerifications = (int) ($mistriAggregates?->pending_count ?? 0);
        $newMistrisInRange = MistriProfile::query()
            ->where('created_at', '>=', $rangeStartDb)
            ->count();

        $bookingKpis = $canViewBookings
            ? $this->getBookingKpis($todayStartDb, $todayEndDb)
            : $this->emptyBookingKpis();

        $revenueKpis = $canViewPayments
            ? $this->getRevenueKpis($todayStartDb, $todayEndDb)
            : $this->emptyRevenueKpis();

        $pendingRefunds = $canViewRefunds
            ? Refund::query()->whereIn('status', ['requested', 'approved'])->count()
            : 0;

        $currency = (string) (SystemSetting::query()
            ->where('group', 'finance')
            ->where('key', 'currency')
            ->value('value') ?? 'INR');

        return [
            'kpis' => array_merge([
                'total_customers' => $totalCustomers,
                'new_customers_in_range' => $newCustomersInRange,
                'total_mistris' => $totalMistris,
                'new_mistris_in_range' => $newMistrisInRange,
                'verified_mistris' => $verifiedMistris,
                'pending_verifications' => $pendingVerifications,
                'pending_refunds' => $pendingRefunds,
                'currency' => $currency,
            ], $bookingKpis, $revenueKpis),
            'future_modules' => [
                ['label' => 'Premium Customers', 'status' => 'Coming Soon', 'phase' => 'Subscriptions'],
            ],
            'registration_trends' => $this->buildRegistrationTrends(days: $days),
            'booking_trends' => $canViewBookings ? $this->buildBookingTrends(days: $days) : [],
            'revenue_trends' => $canViewPayments ? $this->buildRevenueTrends(days: $days) : [],
            'booking_status_distribution' => $canViewBookings ? $this->getBookingStatusDistribution() : [],
            'recent_bookings' => $canViewBookings ? $this->getRecentBookings($search) : [],
            'recent_payments' => $canViewPayments ? $this->getRecentPayments($search) : [],
            'recent_customers' => $canViewCustomers ? $this->getRecentCustomers($search) : [],
            'recent_mistris' => $canViewMistris ? $this->getRecentMistris($search) : [],
            'pending_mistris' => $canViewMistris ? $this->getPendingMistris() : [],
            'top_mistris' => $canViewMistris ? $this->getTopMistris() : [],
            'recent_auth_activity' => $canViewAuditLogs ? $this->getRecentAuthActivity() : [],
            'permissions' => [
                'can_view_customers' => $canViewCustomers,
                'can_view_mistris' => $canViewMistris,
                'can_view_bookings' => $canViewBookings,
                'can_view_payments' => $canViewPayments,
                'can_view_refunds' => $canViewRefunds,
                'can_view_audit_logs' => $canViewAuditLogs,
            ],
            'days' => $days,
            'timezone' => self::TIMEZONE,
            'generated_at' => $nowIst->format('d M Y, h:i A'),
        ];
    }

    private function toDbTimestamp(CarbonImmutable $istDateTime): string
    {
        return $istDateTime
            ->setTimezone(config('app.timezone', self::TIMEZONE))
            ->format('Y-m-d H:i:s');
    }

    /**
     * @return array<string, int>
     */
    private function getBookingKpis(string $todayStartDb, string $todayEndDb): array
    {
        $agg = Booking::query()
            ->selectRaw('COUNT(*) as total_bookings')
            ->selectRaw('SUM(CASE WHEN created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) as todays_bookings', [$todayStartDb, $todayEndDb])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending_bookings', [BookingStatus::Pending->value])
            ->selectRaw('SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) as accepted_confirmed_bookings', [BookingStatus::Accepted->value, BookingStatus::Confirmed->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as ongoing_bookings', [BookingStatus::InProgress->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed_bookings', [BookingStatus::Completed->value])
            ->selectRaw('SUM(CASE WHEN status IN (?, ?, ?) THEN 1 ELSE 0 END) as cancelled_rejected_expired_bookings', [
                BookingStatus::Cancelled->value,
                BookingStatus::Rejected->value,
                BookingStatus::Expired->value,
            ])
            ->first();

        return [
            'total_bookings' => (int) ($agg?->total_bookings ?? 0),
            'todays_bookings' => (int) ($agg?->todays_bookings ?? 0),
            'pending_bookings' => (int) ($agg?->pending_bookings ?? 0),
            'accepted_confirmed_bookings' => (int) ($agg?->accepted_confirmed_bookings ?? 0),
            'ongoing_bookings' => (int) ($agg?->ongoing_bookings ?? 0),
            'completed_bookings' => (int) ($agg?->completed_bookings ?? 0),
            'cancelled_rejected_expired_bookings' => (int) ($agg?->cancelled_rejected_expired_bookings ?? 0),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function emptyBookingKpis(): array
    {
        return [
            'total_bookings' => 0,
            'todays_bookings' => 0,
            'pending_bookings' => 0,
            'accepted_confirmed_bookings' => 0,
            'ongoing_bookings' => 0,
            'completed_bookings' => 0,
            'cancelled_rejected_expired_bookings' => 0,
        ];
    }

    /**
     * Compute revenue strictly from successfully paid / partially refunded / refunded payments.
     *
     * @return array<string, float|int>
     */
    private function getRevenueKpis(string $todayStartDb, string $todayEndDb): array
    {
        $paid = PaymentStatus::Paid->value;
        $partial = PaymentStatus::PartiallyRefunded->value;
        $refunded = PaymentStatus::Refunded->value;
        $pending = PaymentStatus::Pending->value;
        $initiated = PaymentStatus::Initiated->value;

        $agg = Payment::query()
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN (?, ?, ?) THEN amount ELSE 0 END), 0) as gross_revenue", [$paid, $partial, $refunded])
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN (?, ?, ?) THEN refunded_amount ELSE 0 END), 0) as total_refunded", [$paid, $partial, $refunded])
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN (?, ?, ?) AND COALESCE(paid_at, created_at) BETWEEN ? AND ? THEN amount ELSE 0 END), 0) as todays_gross_revenue", [$paid, $partial, $refunded, $todayStartDb, $todayEndDb])
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN (?, ?, ?) AND COALESCE(paid_at, created_at) BETWEEN ? AND ? THEN refunded_amount ELSE 0 END), 0) as todays_refunded", [$paid, $partial, $refunded, $todayStartDb, $todayEndDb])
            ->selectRaw("SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) as pending_payments_count", [$pending, $initiated])
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN (?, ?) THEN amount ELSE 0 END), 0) as pending_payments_amount", [$pending, $initiated])
            ->first();

        $grossRevenue = round((float) ($agg?->gross_revenue ?? 0), 2);
        $totalRefunded = round((float) ($agg?->total_refunded ?? 0), 2);
        $netRevenue = round(max(0, $grossRevenue - $totalRefunded), 2);

        $todaysGross = round((float) ($agg?->todays_gross_revenue ?? 0), 2);
        $todaysRefunded = round((float) ($agg?->todays_refunded ?? 0), 2);
        $todaysNet = round(max(0, $todaysGross - $todaysRefunded), 2);

        return [
            'gross_revenue' => $grossRevenue,
            'total_refunded' => $totalRefunded,
            'net_revenue' => $netRevenue,
            'todays_gross_revenue' => $todaysGross,
            'todays_net_revenue' => $todaysNet,
            'pending_payments_count' => (int) ($agg?->pending_payments_count ?? 0),
            'pending_payments_amount' => round((float) ($agg?->pending_payments_amount ?? 0), 2),
        ];
    }

    /**
     * @return array<string, float|int>
     */
    private function emptyRevenueKpis(): array
    {
        return [
            'gross_revenue' => 0.0,
            'total_refunded' => 0.0,
            'net_revenue' => 0.0,
            'todays_gross_revenue' => 0.0,
            'todays_net_revenue' => 0.0,
            'pending_payments_count' => 0,
            'pending_payments_amount' => 0.0,
        ];
    }

    /**
     * @return list<array{date: string, label: string, customers: int, mistris: int}>
     */
    private function buildRegistrationTrends(int $days = 7): array
    {
        $end = CarbonImmutable::now(self::TIMEZONE)->endOfDay();
        $start = $end->subDays($days - 1)->startOfDay();

        $customerDates = CustomerProfile::query()
            ->whereBetween('created_at', [$this->toDbTimestamp($start), $this->toDbTimestamp($end)])
            ->pluck('created_at')
            ->countBy(fn ($dt) => CarbonImmutable::parse($dt)->timezone(self::TIMEZONE)->format('Y-m-d'));

        $mistriDates = MistriProfile::query()
            ->whereBetween('created_at', [$this->toDbTimestamp($start), $this->toDbTimestamp($end)])
            ->pluck('created_at')
            ->countBy(fn ($dt) => CarbonImmutable::parse($dt)->timezone(self::TIMEZONE)->format('Y-m-d'));

        $trend = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $start->addDays($i);
            $key = $day->format('Y-m-d');
            $trend[] = [
                'date' => $key,
                'label' => $day->format('d M'),
                'customers' => (int) ($customerDates[$key] ?? 0),
                'mistris' => (int) ($mistriDates[$key] ?? 0),
            ];
        }

        return $trend;
    }

    /**
     * @return list<array{date: string, label: string, total: int, completed: int}>
     */
    private function buildBookingTrends(int $days = 7): array
    {
        $end = CarbonImmutable::now(self::TIMEZONE)->endOfDay();
        $start = $end->subDays($days - 1)->startOfDay();

        $rows = Booking::query()
            ->whereBetween('created_at', [$this->toDbTimestamp($start), $this->toDbTimestamp($end)])
            ->get(['status', 'created_at']);

        $groupedTotal = [];
        $groupedCompleted = [];
        foreach ($rows as $booking) {
            $dayKey = CarbonImmutable::parse($booking->created_at)->timezone(self::TIMEZONE)->format('Y-m-d');
            $groupedTotal[$dayKey] = ($groupedTotal[$dayKey] ?? 0) + 1;
            if ($booking->status === BookingStatus::Completed) {
                $groupedCompleted[$dayKey] = ($groupedCompleted[$dayKey] ?? 0) + 1;
            }
        }

        $trend = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $start->addDays($i);
            $key = $day->format('Y-m-d');
            $trend[] = [
                'date' => $key,
                'label' => $day->format('d M'),
                'total' => (int) ($groupedTotal[$key] ?? 0),
                'completed' => (int) ($groupedCompleted[$key] ?? 0),
            ];
        }

        return $trend;
    }

    /**
     * @return list<array{date: string, label: string, gross: float, net: float}>
     */
    private function buildRevenueTrends(int $days = 7): array
    {
        $end = CarbonImmutable::now(self::TIMEZONE)->endOfDay();
        $start = $end->subDays($days - 1)->startOfDay();

        $paidStatuses = [
            PaymentStatus::Paid->value,
            PaymentStatus::PartiallyRefunded->value,
            PaymentStatus::Refunded->value,
        ];

        $rows = Payment::query()
            ->whereIn('status', $paidStatuses)
            ->whereRaw('COALESCE(paid_at, created_at) BETWEEN ? AND ?', [$this->toDbTimestamp($start), $this->toDbTimestamp($end)])
            ->get(['amount', 'refunded_amount', 'paid_at', 'created_at']);

        $grossByDay = [];
        $netByDay = [];
        foreach ($rows as $payment) {
            $ts = $payment->paid_at ?? $payment->created_at;
            $dayKey = CarbonImmutable::parse($ts)->timezone(self::TIMEZONE)->format('Y-m-d');
            $gross = (float) $payment->amount;
            $net = max(0, $gross - (float) $payment->refunded_amount);
            $grossByDay[$dayKey] = ($grossByDay[$dayKey] ?? 0.0) + $gross;
            $netByDay[$dayKey] = ($netByDay[$dayKey] ?? 0.0) + $net;
        }

        $trend = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $start->addDays($i);
            $key = $day->format('Y-m-d');
            $trend[] = [
                'date' => $key,
                'label' => $day->format('d M'),
                'gross' => round((float) ($grossByDay[$key] ?? 0.0), 2),
                'net' => round((float) ($netByDay[$key] ?? 0.0), 2),
            ];
        }

        return $trend;
    }

    /**
     * @return list<array{status: string, label: string, count: int, color: string}>
     */
    private function getBookingStatusDistribution(): array
    {
        $counts = Booking::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $palette = [
            BookingStatus::Pending->value => '#F59E0B',
            BookingStatus::Accepted->value => '#3B82F6',
            BookingStatus::Confirmed->value => '#0EA5E9',
            BookingStatus::InProgress->value => '#FF7900',
            BookingStatus::Completed->value => '#16A34A',
            BookingStatus::Cancelled->value => '#64748B',
            BookingStatus::Rejected->value => '#EF4444',
            BookingStatus::Expired->value => '#94A3B8',
        ];

        $result = [];
        foreach (BookingStatus::cases() as $case) {
            $result[] = [
                'status' => $case->value,
                'label' => $case->label(),
                'count' => (int) ($counts[$case->value] ?? 0),
                'color' => $palette[$case->value] ?? '#092D55',
            ];
        }

        return $result;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getRecentBookings(string $search = ''): array
    {
        $trimmed = trim($search);

        return Booking::query()
            ->with(['customer:id,name', 'mistri:id,name'])
            ->when($trimmed !== '', fn ($q) => $q->where('booking_number', 'like', '%'.$trimmed.'%')
                ->orWhere('service_name_snapshot', 'like', '%'.$trimmed.'%')
                ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', '%'.$trimmed.'%')))
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (Booking $booking) => [
                'id' => $booking->id,
                'booking_number' => $booking->booking_number,
                'customer_name' => $booking->customer?->name ?? 'Unknown',
                'mistri_name' => $booking->mistri?->name ?? 'Unassigned',
                'service_name' => $booking->service_name_snapshot,
                'estimated_total' => number_format((float) $booking->estimated_total_snapshot, 2),
                'status' => $booking->status->value,
                'status_label' => $booking->status->label(),
                'created_at' => $booking->created_at?->timezone(self::TIMEZONE)->format('d M Y, h:i A'),
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getRecentPayments(string $search = ''): array
    {
        $trimmed = trim($search);

        return Payment::query()
            ->with(['booking:id,booking_number', 'customer:id,name'])
            ->when($trimmed !== '', fn ($q) => $q->where('payment_number', 'like', '%'.$trimmed.'%')
                ->orWhereHas('booking', fn ($bq) => $bq->where('booking_number', 'like', '%'.$trimmed.'%')))
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (Payment $payment) => [
                'id' => $payment->id,
                'payment_number' => $payment->payment_number,
                'booking_number' => $payment->booking?->booking_number ?? '—',
                'customer_name' => $payment->customer?->name ?? 'Unknown',
                'method_label' => $payment->payment_method->label(),
                'amount' => number_format((float) $payment->amount, 2),
                'refunded_amount' => number_format((float) $payment->refunded_amount, 2),
                'status' => $payment->status->value,
                'status_label' => $payment->status->label(),
                'created_at' => $payment->created_at?->timezone(self::TIMEZONE)->format('d M Y, h:i A'),
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getRecentCustomers(string $search = ''): array
    {
        $trimmed = trim($search);

        return CustomerProfile::query()
            ->with(['user:id,name,phone,status,created_at'])
            ->when($trimmed !== '', fn ($q) => $q->whereHas('user', fn ($u) => $u->where('name', 'like', '%'.$trimmed.'%')))
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (CustomerProfile $profile) => [
                'id' => $profile->id,
                'user_id' => $profile->user_id,
                'name' => $profile->user?->name ?? 'Unknown',
                'phone_masked' => $this->maskPhone($profile->user?->phone),
                'status' => $profile->user?->status?->value ?? 'unknown',
                'registered_at' => $profile->created_at?->timezone(self::TIMEZONE)->format('d M Y, h:i A'),
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getRecentMistris(string $search = ''): array
    {
        $trimmed = trim($search);

        return MistriProfile::query()
            ->with(['user:id,name,phone,status,created_at'])
            ->when($trimmed !== '', fn ($q) => $q->where('provider_code', 'like', '%'.$trimmed.'%')
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.$trimmed.'%')))
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (MistriProfile $profile) => [
                'id' => $profile->id,
                'user_id' => $profile->user_id,
                'provider_code' => $profile->provider_code,
                'name' => $profile->user?->name ?? 'Unknown',
                'phone_masked' => $this->maskPhone($profile->user?->phone),
                'verification_status' => $profile->verification_status?->value ?? 'pending',
                'experience_years' => $profile->experience_years,
                'registered_at' => $profile->created_at?->timezone(self::TIMEZONE)->format('d M Y, h:i A'),
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getTopMistris(): array
    {
        return MistriProfile::query()
            ->with(['user:id,name,status'])
            ->orderByDesc('total_jobs_completed')
            ->orderByDesc('avg_rating')
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (MistriProfile $profile) => [
                'id' => $profile->id,
                'user_id' => $profile->user_id,
                'provider_code' => $profile->provider_code,
                'name' => $profile->user?->name ?? 'Unknown',
                'service_area_summary' => $profile->service_area_summary ?: 'Service Area Pending',
                'avg_rating' => number_format((float) ($profile->avg_rating ?? 0), 1),
                'total_jobs_completed' => (int) ($profile->total_jobs_completed ?? 0),
                'verification_status' => $profile->verification_status?->value ?? 'pending',
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getPendingMistris(): array
    {
        return MistriProfile::query()
            ->where('verification_status', MistriVerificationStatus::Pending->value)
            ->with(['user:id,name,phone,status'])
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (MistriProfile $profile) => [
                'id' => $profile->id,
                'user_id' => $profile->user_id,
                'provider_code' => $profile->provider_code,
                'name' => $profile->user?->name ?? 'Unknown',
                'phone_masked' => $this->maskPhone($profile->user?->phone),
                'service_area_summary' => $profile->service_area_summary,
                'submitted_at' => $profile->created_at?->timezone(self::TIMEZONE)->format('d M Y, h:i A'),
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getRecentAuthActivity(): array
    {
        /** @var Collection<int, AuthAuditLog> $logs */
        $logs = AuthAuditLog::query()
            ->select(['id', 'user_id', 'event', 'auth_method', 'identifier_masked', 'status', 'created_at'])
            ->latest('id')
            ->limit(8)
            ->get();

        return $logs->map(fn (AuthAuditLog $log) => [
            'id' => $log->id,
            'event' => $log->event,
            'auth_method' => $log->auth_method,
            'identifier_masked' => $log->identifier_masked ?? '—',
            'status' => $log->status?->value ?? 'unknown',
            'created_at' => $log->created_at?->timezone(self::TIMEZONE)->format('d M Y, h:i A'),
        ])->all();
    }

    private function maskPhone(?string $phone): string
    {
        if ($phone === null || $phone === '') {
            return '—';
        }

        return $this->auditService->maskIdentifier($phone);
    }
}
