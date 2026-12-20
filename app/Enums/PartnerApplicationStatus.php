<?php

namespace App\Enums;

enum PartnerApplicationStatus: string
{
    case Draft = 'draft';
    case ProfileIncomplete = 'profile_incomplete';
    case PendingReview = 'pending_review';
    case UnderReview = 'under_review';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::ProfileIncomplete => 'Profile Incomplete',
            self::PendingReview => 'Pending Review',
            self::UnderReview => 'Under Review',
            self::Approved => 'Approved',
            self::Rejected => 'Rejected',
            self::Suspended => 'Suspended',
        };
    }

    public function isIncomplete(): bool
    {
        return in_array($this, [self::Draft, self::ProfileIncomplete], true);
    }

    public function isApproved(): bool
    {
        return $this === self::Approved;
    }
}
