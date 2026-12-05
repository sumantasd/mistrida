<?php

namespace App\Enums;

enum OtpPurpose: string
{
    case Login = 'login';
    case Register = 'register';
    case LinkPhone = 'link_phone';
    case ChangePhone = 'change_phone';
    case VerifyEmail = 'verify_email';
}
