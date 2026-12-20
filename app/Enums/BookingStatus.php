<?php

namespace App\Enums;

enum BookingStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Confirmed = 'confirmed';
    case OnTheWay = 'on_the_way';
    case Arrived = 'arrived';
    case InProgress = 'in_progress';
    case AwaitingCustomerVerification = 'awaiting_customer_verification';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending Acceptance',
            self::Accepted => 'Accepted',
            self::Rejected => 'Rejected',
            self::Confirmed => 'Confirmed',
            self::OnTheWay => 'On the Way',
            self::Arrived => 'Arrived',
            self::InProgress => 'In Progress',
            self::AwaitingCustomerVerification => 'Awaiting Customer Verification',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
            self::Expired => 'Expired',
        };
    }

    public function customerLabel(): string
    {
        return match ($this) {
            self::Pending => 'Booking Submitted',
            self::Accepted, self::Confirmed => 'Booking Confirmed',
            self::Rejected => 'Rejected',
            self::OnTheWay => 'Mistri is on the way',
            self::Arrived => 'Mistri has arrived',
            self::InProgress => 'Work Started',
            self::AwaitingCustomerVerification => 'Awaiting Customer Verification',
            self::Completed => 'Work Completed',
            self::Cancelled => 'Cancelled',
            self::Expired => 'Expired',
        };
    }
}
