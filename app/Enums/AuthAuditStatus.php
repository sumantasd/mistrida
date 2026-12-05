<?php

namespace App\Enums;

enum AuthAuditStatus: string
{
    case Success = 'success';
    case Failed = 'failed';
    case Blocked = 'blocked';
}
