<?php

namespace App\Services\Auth;

use App\Enums\AuthAuditStatus;
use App\Models\AuthAuditLog;

class AuthAuditService
{
    public function record(
        string $event,
        string $authMethod,
        AuthAuditStatus $status,
        ?string $identifier = null,
        ?int $userId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        array $meta = []
    ): AuthAuditLog {
        return AuthAuditLog::create([
            'user_id' => $userId,
            'event' => $event,
            'auth_method' => $authMethod,
            'identifier_masked' => $identifier !== null ? $this->maskIdentifier($identifier) : null,
            'status' => $status,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'meta' => $meta !== [] ? $meta : null,
        ]);
    }

    public function maskIdentifier(string $identifier): string
    {
        $trimmed = trim($identifier);

        if (str_contains($trimmed, '@')) {
            [$local, $domain] = explode('@', $trimmed, 2);
            $prefix = mb_substr($local, 0, 1);

            return $prefix.'***@'.$domain;
        }

        $len = mb_strlen($trimmed);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        return str_repeat('*', $len - 4).mb_substr($trimmed, -4);
    }
}
