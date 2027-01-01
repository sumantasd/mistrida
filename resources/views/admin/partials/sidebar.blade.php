@php
    $user = auth()->user();
    $isSuperAdmin = $user && $user->hasRole('super_admin');
    $isAdminOrHigher = $user && $user->hasAnyRole(['super_admin', 'admin']);

    $menuItems = [
        [
            'label' => 'Dashboard',
            'route' => 'admin.dashboard',
            'active' => request()->routeIs('admin.dashboard'),
            'available' => true,
            'visible' => true,
            'icon' => 'M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5.5v-6h-5v6H4a1 1 0 01-1-1v-9.5z',
        ],
        [
            'label' => 'Users',
            'available' => true,
            'active' => request()->routeIs('admin.customers.*'),
            'visible' => $isAdminOrHigher || ($user && $user->can('customers.manage')),
            'icon' => 'M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0z',
            'children' => [
                ['label' => 'All Customers', 'url' => route('admin.customers.index'), 'active' => request()->routeIs('admin.customers.index') && ! request()->has('status') && ! request()->boolean('create'), 'available' => true, 'visible' => true],
                ['label' => 'Add Customer', 'url' => route('admin.customers.index', ['create' => 1]), 'active' => request()->routeIs('admin.customers.index') && request()->boolean('create'), 'available' => true, 'visible' => true],
                ['label' => 'Active Customers', 'url' => route('admin.customers.index', ['status' => 'active']), 'active' => request()->routeIs('admin.customers.index') && request()->query('status') === 'active', 'available' => true, 'visible' => true],
                ['label' => 'Inactive Customers', 'url' => route('admin.customers.index', ['status' => 'inactive']), 'active' => request()->routeIs('admin.customers.index') && request()->query('status') === 'inactive', 'available' => true, 'visible' => true],
                ['label' => 'Suspended Customers', 'url' => route('admin.customers.index', ['status' => 'suspended']), 'active' => request()->routeIs('admin.customers.index') && request()->query('status') === 'suspended', 'available' => true, 'visible' => true],
            ],
        ],
        [
            'label' => 'Mistris (Service Providers)',
            'available' => true,
            'active' => request()->routeIs('admin.mistris.*') || request()->routeIs('admin.kyc.*'),
            'visible' => $isAdminOrHigher || ($user && ($user->can('mistris.manage') || $user->can('mistris.verify'))),
            'icon' => 'M11.42 15.17L17.25 21A2.652 2.652 0 0021 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766M11.42 15.17l-4.655 5.653a2.548 2.548 0 11-3.586-3.586l6.837-5.63',
            'children' => [
                ['label' => 'All Mistris', 'url' => route('admin.mistris.index'), 'active' => request()->routeIs('admin.mistris.index') && ! request()->has('verification') && ! request()->has('status'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('mistris.manage'))],
                ['label' => 'Applications', 'url' => route('admin.mistris.index', ['verification' => 'pending', 'view' => 'applications']), 'active' => request()->routeIs('admin.mistris.index') && request()->query('view') === 'applications', 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('mistris.manage'))],
                ['label' => 'Verified Mistris', 'url' => route('admin.mistris.index', ['verification' => 'verified']), 'active' => request()->routeIs('admin.mistris.index') && request()->query('verification') === 'verified', 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('mistris.manage'))],
                ['label' => 'Pending Verification', 'url' => route('admin.mistris.index', ['verification' => 'pending']), 'active' => request()->routeIs('admin.mistris.index') && request()->query('verification') === 'pending' && request()->query('view') !== 'applications', 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('mistris.manage'))],
                ['label' => 'Rejected Applications', 'url' => route('admin.mistris.index', ['verification' => 'rejected']), 'active' => request()->routeIs('admin.mistris.index') && request()->query('verification') === 'rejected', 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('mistris.manage'))],
                ['label' => 'Suspended Mistris', 'url' => route('admin.mistris.index', ['status' => 'suspended']), 'active' => request()->routeIs('admin.mistris.index') && request()->query('status') === 'suspended', 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('mistris.manage'))],
                ['label' => 'Archived Mistris', 'url' => route('admin.mistris.archived'), 'active' => request()->routeIs('admin.mistris.archived*'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('mistris.manage'))],
                ['label' => 'KYC Verification', 'url' => route('admin.kyc.index'), 'active' => request()->routeIs('admin.kyc.*'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('mistris.verify'))],
                ['label' => 'Categories', 'url' => route('admin.mistris.categories'), 'active' => request()->routeIs('admin.mistris.categories'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('mistris.manage'))],
                ['label' => 'Skills', 'url' => route('admin.mistris.skills'), 'active' => request()->routeIs('admin.mistris.skills'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('mistris.manage'))],
                ['label' => 'Availability', 'url' => route('admin.mistris.availability'), 'active' => request()->routeIs('admin.mistris.availability'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('mistris.manage'))],
                ['label' => 'Service Areas', 'url' => route('admin.mistris.service-areas'), 'active' => request()->routeIs('admin.mistris.service-areas'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('mistris.manage'))],
                ['label' => 'Performance', 'url' => route('admin.mistris.performance'), 'active' => request()->routeIs('admin.mistris.performance'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && ($user->can('mistris.manage') || $user->can('reports.view')))],
            ],
        ],
        [
            'label' => 'Services',
            'available' => true,
            'active' => request()->routeIs('admin.services.*'),
            'visible' => $isAdminOrHigher || ($user && ($user->can('services.manage') || $user->can('service_categories.manage') || $user->can('service_pricing.manage'))),
            'icon' => 'M9.568 3H5.25A2.25 2.25 0 003 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 005.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 009.568 3z',
            'children' => [
                ['label' => 'All Categories', 'url' => route('admin.services.categories'), 'active' => request()->routeIs('admin.services.categories') && ! request()->boolean('create'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('service_categories.manage'))],
                ['label' => 'Add Category', 'url' => route('admin.services.categories', ['create' => 1]), 'active' => request()->routeIs('admin.services.categories') && request()->boolean('create'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('service_categories.manage'))],
                ['label' => 'Subcategories', 'url' => route('admin.services.subcategories'), 'active' => request()->routeIs('admin.services.subcategories'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('service_categories.manage'))],
                ['label' => 'All Services', 'url' => route('admin.services.index'), 'active' => request()->routeIs('admin.services.index') && ! request()->boolean('create'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('services.manage'))],
                ['label' => 'Add Service', 'url' => route('admin.services.index', ['create' => 1]), 'active' => request()->routeIs('admin.services.index') && request()->boolean('create'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('services.manage'))],
                ['label' => 'Service Pricing', 'url' => route('admin.services.pricing'), 'active' => request()->routeIs('admin.services.pricing'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('service_pricing.manage'))],
                ['label' => 'Service Add-ons', 'url' => route('admin.services.addons'), 'active' => request()->routeIs('admin.services.addons'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('services.manage'))],
                ['label' => 'Service FAQs', 'url' => route('admin.services.faqs'), 'active' => request()->routeIs('admin.services.faqs'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('services.manage'))],
            ],
        ],
        [
            'label' => 'Bookings',
            'available' => true,
            'active' => request()->routeIs('admin.bookings.*'),
            'visible' => $isAdminOrHigher || ($user && $user->can('bookings.view')),
            'icon' => 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5',
            'children' => [
                ['label' => 'All Bookings', 'url' => route('admin.bookings.index'), 'active' => request()->routeIs('admin.bookings.index') && ! request()->has('status'), 'available' => true, 'visible' => true],
                ['label' => 'New Requests', 'url' => route('admin.bookings.index', ['status' => 'pending', 'view' => 'new']), 'active' => request()->routeIs('admin.bookings.index') && request()->query('view') === 'new', 'available' => true, 'visible' => true],
                ['label' => 'Pending Acceptance', 'url' => route('admin.bookings.index', ['status' => 'pending']), 'active' => request()->routeIs('admin.bookings.index') && request()->query('status') === 'pending' && request()->query('view') !== 'new', 'available' => true, 'visible' => true],
                ['label' => 'Accepted', 'url' => route('admin.bookings.index', ['status' => 'accepted']), 'active' => request()->routeIs('admin.bookings.index') && request()->query('status') === 'accepted', 'available' => true, 'visible' => true],
                ['label' => 'Confirmed', 'url' => route('admin.bookings.index', ['status' => 'confirmed']), 'active' => request()->routeIs('admin.bookings.index') && request()->query('status') === 'confirmed', 'available' => true, 'visible' => true],
                ['label' => 'Ongoing', 'url' => route('admin.bookings.index', ['status' => 'in_progress']), 'active' => request()->routeIs('admin.bookings.index') && request()->query('status') === 'in_progress', 'available' => true, 'visible' => true],
                ['label' => 'Completed', 'url' => route('admin.bookings.index', ['status' => 'completed']), 'active' => request()->routeIs('admin.bookings.index') && request()->query('status') === 'completed', 'available' => true, 'visible' => true],
                ['label' => 'Cancelled', 'url' => route('admin.bookings.index', ['status' => 'cancelled']), 'active' => request()->routeIs('admin.bookings.index') && request()->query('status') === 'cancelled', 'available' => true, 'visible' => true],
                ['label' => 'Rejected', 'url' => route('admin.bookings.index', ['status' => 'rejected']), 'active' => request()->routeIs('admin.bookings.index') && request()->query('status') === 'rejected', 'available' => true, 'visible' => true],
                ['label' => 'Expired', 'url' => route('admin.bookings.index', ['status' => 'expired']), 'active' => request()->routeIs('admin.bookings.index') && request()->query('status') === 'expired', 'available' => true, 'visible' => true],
                ['label' => 'Assignment & History', 'url' => route('admin.bookings.assignments'), 'active' => request()->routeIs('admin.bookings.assignments'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('bookings.history.view'))],
            ],
        ],
        [
            'label' => 'Payments & Finance',
            'available' => true,
            'active' => request()->routeIs('admin.finance.*'),
            'visible' => $isAdminOrHigher || ($user && $user->can('payments.view')),
            'icon' => 'M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z',
            'children' => [
                ['label' => 'All Transactions', 'url' => route('admin.finance.transactions'), 'active' => request()->routeIs('admin.finance.transactions'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('payments.view'))],
                ['label' => 'Booking Payments', 'url' => route('admin.finance.payments.index'), 'active' => request()->routeIs('admin.finance.payments.*'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('payments.view'))],
                ['label' => 'Cash on Service', 'url' => route('admin.finance.cash-on-service'), 'active' => request()->routeIs('admin.finance.cash-on-service'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('payments.view'))],
                ['label' => 'Payment Gateway Management', 'url' => route('admin.finance.gateway'), 'active' => request()->routeIs('admin.finance.gateway'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && ($user->can('payments.gateway.view') || $user->can('gateway.manage')))],
                ['label' => 'Mistri Earnings', 'url' => route('admin.finance.earnings'), 'active' => request()->routeIs('admin.finance.earnings'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('earnings.view'))],
                ['label' => 'Commission Management', 'url' => route('admin.finance.commissions'), 'active' => request()->routeIs('admin.finance.commissions'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('commission.view'))],
                ['label' => 'Partner Wallets', 'url' => route('admin.finance.wallets.index'), 'active' => request()->routeIs('admin.finance.wallets.*'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && ($user->can('payments.view') || $user->can('payments.manage')))],
                ['label' => 'Mistri Payouts', 'url' => route('admin.finance.payouts'), 'active' => request()->routeIs('admin.finance.payouts'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('payouts.view'))],
                ['label' => 'Refund Management', 'url' => route('admin.finance.refunds'), 'active' => request()->routeIs('admin.finance.refunds'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('refunds.view'))],
                ['label' => 'Payment Reports', 'url' => route('admin.finance.reports'), 'active' => request()->routeIs('admin.finance.reports'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('financial_reports.view'))],
                ['label' => 'Financial Settings', 'url' => route('admin.finance.settings'), 'active' => request()->routeIs('admin.finance.settings'), 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('financial_settings.manage'))],
            ],
        ],
        [
            'label' => 'Subscriptions',
            'available' => true,
            'active' => request()->routeIs('admin.subscriptions.*'),
            'visible' => $isAdminOrHigher || ($user && ($user->can('subscriptions.view') || $user->can('subscriptions.manage'))),
            'icon' => 'M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z',
            'children' => [
                ['label' => 'All Subscriptions', 'url' => route('admin.subscriptions.index', ['tab' => 'all']), 'active' => request()->routeIs('admin.subscriptions.index') && request()->query('tab', 'all') === 'all', 'available' => true, 'visible' => true],
                ['label' => 'Subscription Plans', 'url' => route('admin.subscriptions.index', ['tab' => 'plans']), 'active' => request()->routeIs('admin.subscriptions.index') && request()->query('tab') === 'plans', 'available' => true, 'visible' => true],
                ['label' => 'Active Subscriptions', 'url' => route('admin.subscriptions.index', ['tab' => 'active']), 'active' => request()->routeIs('admin.subscriptions.index') && request()->query('tab') === 'active', 'available' => true, 'visible' => true],
                ['label' => 'Expiring Soon', 'url' => route('admin.subscriptions.index', ['tab' => 'expiring']), 'active' => request()->routeIs('admin.subscriptions.index') && request()->query('tab') === 'expiring', 'available' => true, 'visible' => true],
                ['label' => 'Expired Subscriptions', 'url' => route('admin.subscriptions.index', ['tab' => 'expired']), 'active' => request()->routeIs('admin.subscriptions.index') && request()->query('tab') === 'expired', 'available' => true, 'visible' => true],
                ['label' => 'Subscription Payments', 'url' => route('admin.subscriptions.index', ['tab' => 'payments']), 'active' => request()->routeIs('admin.subscriptions.index') && request()->query('tab') === 'payments', 'available' => true, 'visible' => true],
                ['label' => 'Subscription Settings', 'url' => route('admin.subscriptions.index', ['tab' => 'settings']), 'active' => request()->routeIs('admin.subscriptions.index') && request()->query('tab') === 'settings', 'available' => true, 'visible' => true],
            ],
        ],
        [
            'label' => 'Offers & Marketing',
            'available' => true,
            'active' => request()->routeIs('admin.offers.*'),
            'visible' => $isAdminOrHigher || ($user && ($user->can('offers.view') || $user->can('offers.manage'))),
            'icon' => 'M10.34 15.84c-.688-.06-1.386-.09-2.09-.09H7.5a4.5 4.5 0 110-9h.75c.704 0 1.402-.03 2.09-.09m0 9.18c.253.962.584 1.892.985 2.783.247.55.06 1.21-.463 1.511l-.657.38c-.551.318-1.26.117-1.527-.461a20.845 20.845 0 01-1.44-4.282m3.102.069a18.03 18.03 0 01-.59-4.59c0-1.586.205-3.124.59-4.59',
            'children' => [
                ['label' => 'All Offers', 'url' => route('admin.offers.index', ['tab' => 'offers']), 'active' => request()->routeIs('admin.offers.index') && request()->query('tab', 'offers') === 'offers', 'available' => true, 'visible' => true],
                ['label' => 'Create Offer', 'url' => route('admin.offers.index', ['tab' => 'create']), 'active' => request()->routeIs('admin.offers.index') && request()->query('tab') === 'create', 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('offers.manage'))],
                ['label' => 'Coupons & Redemptions', 'url' => route('admin.offers.index', ['tab' => 'redemptions']), 'active' => request()->routeIs('admin.offers.index') && request()->query('tab') === 'redemptions', 'available' => true, 'visible' => true],
                ['label' => 'Marketing Campaigns', 'url' => route('admin.offers.index', ['tab' => 'campaigns']), 'active' => request()->routeIs('admin.offers.index') && request()->query('tab') === 'campaigns', 'available' => true, 'visible' => true],
                ['label' => 'Promotional Banners', 'url' => route('admin.offers.index', ['tab' => 'banners']), 'active' => request()->routeIs('admin.offers.index') && request()->query('tab') === 'banners', 'available' => true, 'visible' => true],
                ['label' => 'Marketing Analytics', 'url' => route('admin.offers.index', ['tab' => 'analytics']), 'active' => request()->routeIs('admin.offers.index') && request()->query('tab') === 'analytics', 'available' => true, 'visible' => true],
            ],
        ],
        [
            'label' => 'Reviews & Ratings',
            'available' => true,
            'active' => request()->routeIs('admin.reviews.*'),
            'visible' => $isAdminOrHigher || ($user && ($user->can('reviews.view') || $user->can('reviews.manage'))),
            'icon' => 'M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.563.563 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.563.563 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5z',
            'children' => [
                ['label' => 'All Reviews', 'url' => route('admin.reviews.index', ['tab' => 'all']), 'active' => request()->routeIs('admin.reviews.index') && request()->query('tab', 'all') === 'all', 'available' => true, 'visible' => true],
                ['label' => 'Pending Reviews', 'url' => route('admin.reviews.index', ['tab' => 'pending']), 'active' => request()->routeIs('admin.reviews.index') && request()->query('tab') === 'pending', 'available' => true, 'visible' => true],
                ['label' => 'Flagged Reviews', 'url' => route('admin.reviews.index', ['tab' => 'flagged']), 'active' => request()->routeIs('admin.reviews.index') && request()->query('tab') === 'flagged', 'available' => true, 'visible' => true],
                ['label' => 'Rating Analytics', 'url' => route('admin.reviews.index', ['tab' => 'analytics']), 'active' => request()->routeIs('admin.reviews.index') && request()->query('tab') === 'analytics', 'available' => true, 'visible' => true],
                ['label' => 'Moderation History', 'url' => route('admin.reviews.index', ['tab' => 'history']), 'active' => request()->routeIs('admin.reviews.index') && request()->query('tab') === 'history', 'available' => true, 'visible' => true],
            ],
        ],
        [
            'label' => 'Customer Support',
            'available' => true,
            'active' => request()->routeIs('admin.support.*'),
            'visible' => $isAdminOrHigher || ($user && ($user->can('support.view') || $user->can('support.manage'))),
            'icon' => 'M8.625 12a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H8.25m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H12m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0h-.375M21 12c0 4.556-4.03 8.25-9 8.25a9.764 9.764 0 01-2.555-.337A5.972 5.972 0 015.41 20.97a5.969 5.969 0 01-.474-.065 4.48 4.48 0 00.978-2.025c.09-.457-.133-.901-.467-1.226C3.93 16.178 3 14.189 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25z',
            'children' => [
                ['label' => 'All Tickets', 'url' => route('admin.support.index', ['tab' => 'all']), 'active' => request()->routeIs('admin.support.index') && request()->query('tab', 'all') === 'all', 'available' => true, 'visible' => true],
                ['label' => 'Open Tickets', 'url' => route('admin.support.index', ['tab' => 'open']), 'active' => request()->routeIs('admin.support.index') && request()->query('tab') === 'open', 'available' => true, 'visible' => true],
                ['label' => 'Assigned to Me', 'url' => route('admin.support.index', ['tab' => 'assigned_to_me']), 'active' => request()->routeIs('admin.support.index') && request()->query('tab') === 'assigned_to_me', 'available' => true, 'visible' => true],
                ['label' => 'Escalated Tickets', 'url' => route('admin.support.index', ['tab' => 'escalated']), 'active' => request()->routeIs('admin.support.index') && request()->query('tab') === 'escalated', 'available' => true, 'visible' => true],
                ['label' => 'Resolved Tickets', 'url' => route('admin.support.index', ['tab' => 'resolved']), 'active' => request()->routeIs('admin.support.index') && request()->query('tab') === 'resolved', 'available' => true, 'visible' => true],
                ['label' => 'Support Categories', 'url' => route('admin.support.index', ['tab' => 'categories']), 'active' => request()->routeIs('admin.support.index') && request()->query('tab') === 'categories', 'available' => true, 'visible' => true],
                ['label' => 'Support Analytics', 'url' => route('admin.support.index', ['tab' => 'analytics']), 'active' => request()->routeIs('admin.support.index') && request()->query('tab') === 'analytics', 'available' => true, 'visible' => true],
            ],
        ],
        [
            'label' => 'Notifications',
            'available' => true,
            'active' => request()->routeIs('admin.notifications.*'),
            'visible' => $isAdminOrHigher || ($user && $user->can('notifications.view')),
            'icon' => 'M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0',
            'children' => [
                ['label' => 'All Notifications', 'url' => route('admin.notifications.index', ['tab' => 'all']), 'active' => request()->routeIs('admin.notifications.index') && request()->query('tab', 'all') === 'all', 'available' => true, 'visible' => true],
                ['label' => 'Send Notification', 'url' => route('admin.notifications.index', ['tab' => 'send']), 'active' => request()->routeIs('admin.notifications.index') && request()->query('tab') === 'send', 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('notifications.send'))],
                ['label' => 'Notification Templates', 'url' => route('admin.notifications.index', ['tab' => 'templates']), 'active' => request()->routeIs('admin.notifications.index') && request()->query('tab') === 'templates', 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('notifications.templates.manage'))],
                ['label' => 'Delivery Logs', 'url' => route('admin.notifications.index', ['tab' => 'logs']), 'active' => request()->routeIs('admin.notifications.index') && request()->query('tab') === 'logs', 'available' => true, 'visible' => true],
                ['label' => 'Notification Settings', 'url' => route('admin.notifications.index', ['tab' => 'settings']), 'active' => request()->routeIs('admin.notifications.index') && request()->query('tab') === 'settings', 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('notifications.settings.manage'))],
            ],
        ],
        [
            'label' => 'Staff & Admins',
            'route' => 'admin.staff.index',
            'active' => request()->routeIs('admin.staff.*'),
            'available' => true,
            'visible' => $isSuperAdmin || ($user && $user->can('users.manage')),
            'icon' => 'M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0z',
        ],
        [
            'label' => 'Roles & Permissions',
            'route' => 'admin.roles.index',
            'active' => request()->routeIs('admin.roles.*'),
            'available' => true,
            'visible' => $isSuperAdmin || ($user && $user->can('roles.manage')),
            'icon' => 'M15.75 5.25a3 3 0 013 3m3 0a6 6 0 01-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1121.75 8.25z',
        ],
        [
            'label' => 'Reports & Analytics',
            'available' => true,
            'active' => request()->routeIs('admin.reports.*'),
            'visible' => $isAdminOrHigher || ($user && $user->can('reports.view')),
            'icon' => 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z',
            'children' => [
                ['label' => 'Overview', 'url' => route('admin.reports.index', ['tab' => 'overview']), 'active' => request()->routeIs('admin.reports.index') && request()->query('tab', 'overview') === 'overview', 'available' => true, 'visible' => true],
                ['label' => 'Booking Reports', 'url' => route('admin.reports.index', ['tab' => 'bookings']), 'active' => request()->routeIs('admin.reports.index') && request()->query('tab') === 'bookings', 'available' => true, 'visible' => true],
                ['label' => 'Revenue Reports', 'url' => route('admin.reports.index', ['tab' => 'revenue']), 'active' => request()->routeIs('admin.reports.index') && request()->query('tab') === 'revenue', 'available' => true, 'visible' => true],
                ['label' => 'Customer Reports', 'url' => route('admin.reports.index', ['tab' => 'customers']), 'active' => request()->routeIs('admin.reports.index') && request()->query('tab') === 'customers', 'available' => true, 'visible' => true],
                ['label' => 'Mistri Performance', 'url' => route('admin.reports.index', ['tab' => 'mistris']), 'active' => request()->routeIs('admin.reports.index') && request()->query('tab') === 'mistris', 'available' => true, 'visible' => true],
                ['label' => 'Service & Category', 'url' => route('admin.reports.index', ['tab' => 'services']), 'active' => request()->routeIs('admin.reports.index') && request()->query('tab') === 'services', 'available' => true, 'visible' => true],
                ['label' => 'Payment Reports', 'url' => route('admin.reports.index', ['tab' => 'payments']), 'active' => request()->routeIs('admin.reports.index') && request()->query('tab') === 'payments', 'available' => true, 'visible' => true],
                ['label' => 'Subscription Reports', 'url' => route('admin.reports.index', ['tab' => 'subscriptions']), 'active' => request()->routeIs('admin.reports.index') && request()->query('tab') === 'subscriptions', 'available' => true, 'visible' => true],
                ['label' => 'Offers & Coupons', 'url' => route('admin.reports.index', ['tab' => 'offers']), 'active' => request()->routeIs('admin.reports.index') && request()->query('tab') === 'offers', 'available' => true, 'visible' => true],
                ['label' => 'Support & Reviews', 'url' => route('admin.reports.index', ['tab' => 'support_reviews']), 'active' => request()->routeIs('admin.reports.index') && request()->query('tab') === 'support_reviews', 'available' => true, 'visible' => true],
                ['label' => 'Export Center', 'url' => route('admin.reports.index', ['tab' => 'export']), 'active' => request()->routeIs('admin.reports.index') && request()->query('tab') === 'export', 'available' => true, 'visible' => $isAdminOrHigher || ($user && $user->can('reports.export'))],
            ],
        ],
        [
            'label' => 'Website & CMS',
            'available' => true,
            'active' => request()->routeIs('admin.website.*'),
            'visible' => $isAdminOrHigher || ($user && ($user->can('website.view') || $user->can('website.manage'))),
            'icon' => 'M12 21a9.004 9.004 0 008.716-6.747M12 21a9.004 9.004 0 01-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3',
            'children' => [
                ['label' => 'Website Dashboard', 'url' => route('admin.website.index', ['tab' => 'dashboard']), 'active' => request()->routeIs('admin.website.index') && request()->query('tab', 'dashboard') === 'dashboard', 'available' => true, 'visible' => true],
                ['label' => 'Homepage Builder', 'url' => route('admin.website.index', ['tab' => 'homepage']), 'active' => request()->routeIs('admin.website.index') && request()->query('tab') === 'homepage', 'available' => true, 'visible' => true],
                ['label' => 'Pages Management', 'url' => route('admin.website.index', ['tab' => 'pages']), 'active' => request()->routeIs('admin.website.index') && request()->query('tab') === 'pages', 'available' => true, 'visible' => true],
                ['label' => 'Header & Navigation', 'url' => route('admin.website.index', ['tab' => 'navigation']), 'active' => request()->routeIs('admin.website.index') && request()->query('tab') === 'navigation', 'available' => true, 'visible' => true],
                ['label' => 'Footer Management', 'url' => route('admin.website.index', ['tab' => 'footer']), 'active' => request()->routeIs('admin.website.index') && request()->query('tab') === 'footer', 'available' => true, 'visible' => true],
                ['label' => 'Banners & Sliders', 'url' => route('admin.website.index', ['tab' => 'banners']), 'active' => request()->routeIs('admin.website.index') && request()->query('tab') === 'banners', 'available' => true, 'visible' => true],
                ['label' => 'Media Library', 'url' => route('admin.website.index', ['tab' => 'media']), 'active' => request()->routeIs('admin.website.index') && request()->query('tab') === 'media', 'available' => true, 'visible' => true],
                ['label' => 'Testimonials & Reviews', 'url' => route('admin.website.index', ['tab' => 'testimonials']), 'active' => request()->routeIs('admin.website.index') && request()->query('tab') === 'testimonials', 'available' => true, 'visible' => true],
                ['label' => 'SEO Management', 'url' => route('admin.website.index', ['tab' => 'seo']), 'active' => request()->routeIs('admin.website.index') && request()->query('tab') === 'seo', 'available' => true, 'visible' => true],
                ['label' => 'Contact & Inquiries', 'url' => route('admin.website.index', ['tab' => 'inquiries']), 'active' => request()->routeIs('admin.website.index') && request()->query('tab') === 'inquiries', 'available' => true, 'visible' => true],
                ['label' => 'Website Settings', 'url' => route('admin.website.index', ['tab' => 'settings']), 'active' => request()->routeIs('admin.website.index') && request()->query('tab') === 'settings', 'available' => true, 'visible' => true],
            ],
        ],
        [
            'label' => 'Location Management',
            'available' => true,
            'active' => request()->routeIs('admin.locations.*'),
            'visible' => $isAdminOrHigher || ($user && $user->can('locations.manage')),
            'icon' => 'M15 10.5a3 3 0 11-6 0 3 3 0 016 0z M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z',
            'children' => [
                ['label' => 'All Cities', 'url' => route('admin.locations.cities'), 'active' => request()->routeIs('admin.locations.cities') && ! request()->boolean('create'), 'available' => true, 'visible' => true],
                ['label' => 'Add City', 'url' => route('admin.locations.cities', ['create' => 1]), 'active' => request()->routeIs('admin.locations.cities') && request()->boolean('create'), 'available' => true, 'visible' => true],
                ['label' => 'All Service Areas', 'url' => route('admin.locations.service-areas'), 'active' => request()->routeIs('admin.locations.service-areas') && ! request()->boolean('create'), 'available' => true, 'visible' => true],
                ['label' => 'Add Service Area', 'url' => route('admin.locations.service-areas', ['create' => 1]), 'active' => request()->routeIs('admin.locations.service-areas') && request()->boolean('create'), 'available' => true, 'visible' => true],
            ],
        ],
        [
            'label' => 'System Settings',
            'available' => true,
            'active' => request()->routeIs('admin.settings.*'),
            'visible' => $isSuperAdmin || ($user && $user->can('auth.settings.manage')),
            'icon' => 'M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z M15 12a3 3 0 11-6 0 3 3 0 016 0z',
            'children' => [
                ['label' => 'General Settings', 'url' => route('admin.settings.index', ['tab' => 'general']), 'active' => request()->routeIs('admin.settings.index') && request()->query('tab', 'general') === 'general', 'available' => true, 'visible' => $isSuperAdmin || ($user && $user->can('auth.settings.manage'))],
                ['label' => 'Booking Settings', 'url' => route('admin.settings.index', ['tab' => 'booking']), 'active' => request()->routeIs('admin.settings.index') && request()->query('tab') === 'booking', 'available' => true, 'visible' => $isSuperAdmin || ($user && $user->can('auth.settings.manage'))],
                ['label' => 'Authentication & OTP', 'url' => route('admin.settings.index', ['tab' => 'auth_otp']), 'active' => request()->routeIs('admin.settings.index') && request()->query('tab') === 'auth_otp', 'available' => true, 'visible' => $isSuperAdmin || ($user && $user->can('auth.settings.manage'))],
                ['label' => 'Integrations', 'url' => route('admin.settings.index', ['tab' => 'integrations']), 'active' => request()->routeIs('admin.settings.index') && request()->query('tab') === 'integrations', 'available' => true, 'visible' => $isSuperAdmin || ($user && $user->can('auth.settings.manage'))],
            ],
        ],
        [
            'label' => 'Security & Audit',
            'available' => true,
            'active' => request()->routeIs('admin.audit-logs.*'),
            'visible' => $isSuperAdmin || ($user && $user->can('audit_logs.view')),
            'icon' => 'M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z',
            'children' => [
                ['label' => 'Admin Activity Logs', 'url' => route('admin.audit-logs.index', ['tab' => 'activity']), 'active' => request()->routeIs('admin.audit-logs.index') && request()->query('tab', 'activity') === 'activity', 'available' => true, 'visible' => $isSuperAdmin || ($user && $user->can('audit_logs.view'))],
                ['label' => 'Authentication & Security Logs', 'url' => route('admin.audit-logs.index', ['tab' => 'auth']), 'active' => request()->routeIs('admin.audit-logs.index') && request()->query('tab') === 'auth', 'available' => true, 'visible' => $isSuperAdmin || ($user && $user->can('audit_logs.view'))],
            ],
        ],
        [
            'label' => 'Maintenance & Backup',
            'available' => true,
            'active' => request()->routeIs('admin.maintenance.*'),
            'visible' => $isSuperAdmin || ($user && ($user->can('maintenance.view') || $user->can('backups.view') || $user->can('system.health.view'))),
            'icon' => 'M4.5 12a7.5 7.5 0 0015 0m-15 0a7.5 7.5 0 1115 0m-15 0H3m16.5 0H21m-1.5 0H12m-8.457 3.077l1.41-.513m14.095-5.13l1.41-.513M5.106 17.785l1.15-.964m11.49-9.642l1.149-.964M7.501 19.795l.75-1.3m7.5-12.99l.75-1.3',
            'children' => [
                ['label' => 'Maintenance Dashboard', 'url' => route('admin.maintenance.index', ['tab' => 'dashboard']), 'active' => request()->routeIs('admin.maintenance.index') && request()->query('tab', 'dashboard') === 'dashboard', 'available' => true, 'visible' => true],
                ['label' => 'Database Backups', 'url' => route('admin.maintenance.index', ['tab' => 'database']), 'active' => request()->routeIs('admin.maintenance.index') && request()->query('tab') === 'database', 'available' => true, 'visible' => $isSuperAdmin || ($user && $user->can('backups.view'))],
                ['label' => 'File Backups', 'url' => route('admin.maintenance.index', ['tab' => 'files']), 'active' => request()->routeIs('admin.maintenance.index') && request()->query('tab') === 'files', 'available' => true, 'visible' => $isSuperAdmin || ($user && $user->can('backups.view'))],
                ['label' => 'Backup Schedule', 'url' => route('admin.maintenance.index', ['tab' => 'schedule']), 'active' => request()->routeIs('admin.maintenance.index') && request()->query('tab') === 'schedule', 'available' => true, 'visible' => $isSuperAdmin || ($user && $user->can('maintenance.manage'))],
                ['label' => 'Backup History & Logs', 'url' => route('admin.maintenance.index', ['tab' => 'history']), 'active' => request()->routeIs('admin.maintenance.index') && request()->query('tab') === 'history', 'available' => true, 'visible' => $isSuperAdmin || ($user && $user->can('backups.view'))],
                ['label' => 'System Health', 'url' => route('admin.maintenance.index', ['tab' => 'health']), 'active' => request()->routeIs('admin.maintenance.index') && request()->query('tab') === 'health', 'available' => true, 'visible' => $isSuperAdmin || ($user && ($user->can('system.health.view') || $user->can('maintenance.view')))],
                ['label' => 'Maintenance Mode', 'url' => route('admin.maintenance.index', ['tab' => 'maintenance']), 'active' => request()->routeIs('admin.maintenance.index') && request()->query('tab') === 'maintenance', 'available' => true, 'visible' => $isSuperAdmin || ($user && $user->can('maintenance.manage'))],
                ['label' => 'Storage Management', 'url' => route('admin.maintenance.index', ['tab' => 'storage']), 'active' => request()->routeIs('admin.maintenance.index') && request()->query('tab') === 'storage', 'available' => true, 'visible' => $isSuperAdmin || ($user && $user->can('maintenance.manage'))],
                ['label' => 'Security & Integrity', 'url' => route('admin.maintenance.index', ['tab' => 'integrity']), 'active' => request()->routeIs('admin.maintenance.index') && request()->query('tab') === 'integrity', 'available' => true, 'visible' => $isSuperAdmin || ($user && $user->can('backups.view'))],
            ],
        ],
    ];
@endphp

<aside id="admin-sidebar"
       class="fixed inset-y-0 left-0 z-50 lg:z-40 w-64 bg-[#061D36] text-slate-100 flex flex-col transform -translate-x-full lg:translate-x-0 transition-transform duration-200 ease-in-out border-r border-[#041528] shadow-[4px_0_24px_-12px_rgba(6,29,54,0.45)]">
    {{-- Brand Header --}}
    <div class="h-16 px-4 flex items-center justify-between border-b border-white/10 shrink-0">
        <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.5">
            <img src="{{ asset('images/mistri-da-icon.png') }}"
                 alt="Mistri Da"
                 class="h-10 w-10 object-contain shrink-0">
            <div class="leading-tight">
                <span class="block text-base font-bold tracking-tight text-white">
                    Mistri<span class="text-[#FF7900]">Da</span>
                </span>
                <span class="block text-[11px] text-slate-300">Admin Panel</span>
            </div>
        </a>
        <button type="button"
                onclick="window.toggleAdminSidebar(false)"
                class="lg:hidden rounded-md p-1.5 text-slate-300 hover:text-white hover:bg-white/10"
                aria-label="Close sidebar">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
        </button>
    </div>

    {{-- 19-Item Navigation --}}
    <nav class="flex-1 overflow-y-auto px-3 py-3 space-y-0.5" aria-label="Admin Navigation">
        @foreach ($menuItems as $item)
            @if ($item['visible'])
                @if (! empty($item['children']))
                    <div x-data="{ open: {{ $item['active'] ? 'true' : 'false' }} }" class="space-y-0.5">
                        <button type="button"
                                @click="open = !open"
                                class="w-full flex items-center justify-between rounded-lg px-3 py-2 text-[13px] font-medium transition-colors cursor-pointer {{ $item['active'] ? 'bg-[#FF7900] text-white shadow-xs' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                            <span class="flex items-center gap-2.5 min-w-0">
                                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" />
                                </svg>
                                <span class="truncate">{{ $item['label'] }}</span>
                            </span>
                            <svg :class="open ? 'rotate-180' : ''" class="h-3.5 w-3.5 shrink-0 transition-transform duration-150" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
                            </svg>
                        </button>

                        <div x-show="open" x-cloak class="pl-6 pr-1 py-1 space-y-0.5">
                            @foreach ($item['children'] as $child)
                                @if ($child['visible'])
                                    @if ($child['available'])
                                        <a href="{{ $child['url'] }}"
                                           class="block rounded-md px-2.5 py-2 lg:py-1.5 text-xs transition-colors {{ $child['active'] ? 'bg-white/15 text-[#FF7900] font-semibold' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                            {{ $child['label'] }}
                                        </a>
                                    @else
                                        <span class="flex items-center justify-between rounded-md px-2.5 py-1 text-[11px] text-slate-400/75 cursor-not-allowed">
                                            <span>{{ $child['label'] }}</span>
                                            <span class="text-[9px] uppercase tracking-wider text-slate-400">Soon</span>
                                        </span>
                                    @endif
                                @endif
                            @endforeach
                        </div>
                    </div>
                @elseif ($item['available'])
                    <a href="{{ route($item['route']) }}"
                       class="flex items-center justify-between rounded-lg px-3 py-2 text-[13px] font-medium transition-colors {{ $item['active'] ? 'bg-[#FF7900] text-white shadow-xs' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                        <span class="flex items-center gap-2.5 min-w-0">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" />
                            </svg>
                            <span class="truncate">{{ $item['label'] }}</span>
                        </span>
                    </a>
                @else
                    <span aria-disabled="true"
                          title="Coming Soon"
                          class="flex items-center justify-between rounded-lg px-3 py-1.5 text-[13px] font-medium text-slate-300/75 hover:bg-white/5 cursor-not-allowed select-none">
                        <span class="flex items-center gap-2.5 min-w-0">
                            <svg class="h-4 w-4 shrink-0 text-slate-400/80" fill="none" viewBox="0 0 24 24" stroke-width="1.65" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" />
                            </svg>
                            <span class="truncate">{{ $item['label'] }}</span>
                        </span>
                        <svg class="h-3.5 w-3.5 shrink-0 text-slate-400/70" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
                        </svg>
                    </span>
                @endif
            @endif
        @endforeach
    </nav>
</aside>
