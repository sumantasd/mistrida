<?php

namespace App\Console\Commands;

use App\Services\Booking\BookingService;
use Illuminate\Console\Command;

class ExpirePendingBookingsCommand extends Command
{
    protected $signature = 'bookings:expire-pending';

    protected $description = 'Expire pending Mistri Da booking requests whose response window has elapsed';

    public function handle(BookingService $bookingService): int
    {
        $expiredCount = $bookingService->expirePendingBookings();
        $this->info("Expired {$expiredCount} pending booking(s).");

        return self::SUCCESS;
    }
}
