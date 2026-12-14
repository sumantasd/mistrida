<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case CashOnService = 'cash_on_service';
    case OnlineGateway = 'online_gateway';

    public function label(): string
    {
        return match ($this) {
            self::CashOnService => 'Pay on Service',
            self::OnlineGateway => 'Online Gateway (Disabled)',
        };
    }
}
