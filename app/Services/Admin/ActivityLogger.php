<?php

namespace App\Services\Admin;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ActivityLogger
{
    /**
     * Explicit allowlist of non-sensitive attribute keys permitted in activity diffs.
     *
     * @var list<string>
     */
    public const SAFE_VALUE_KEYS = [
        'name',
        'status',
        'roles',
        'permissions',
        'verification_status',
        'is_active',
        'is_available',
        'is_enabled',
        'experience_years',
        'service_area_summary',
        'provider_code',
        'email_masked',
        'phone_masked',
        'setting_group',
        'setting_key',
        'reason',
        'notes',
    ];

    /**
     * Key fragments that must never be persisted even if passed inside nested arrays.
     *
     * @var list<string>
     */
    private const FORBIDDEN_KEY_FRAGMENTS = [
        'password',
        'token',
        'secret',
        'otp',
        'key',
        'credential',
        'hash',
        'pin',
        'cvv',
        'firebase_uid',
    ];

    /**
     * Record an immutable administrative activity log entry.
     *
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     * @param  list<string>  $allowedKeys
     */
    public function log(
        string $action,
        string $summary,
        ?User $actor = null,
        ?Model $subject = null,
        array $oldValues = [],
        array $newValues = [],
        ?string $ipAddress = null,
        ?string $userAgent = null,
        array $allowedKeys = [],
    ): ActivityLog {
        $resolvedActor = $actor ?? Auth::guard('web')->user();
        $actorId = $resolvedActor instanceof User ? $resolvedActor->id : null;

        $effectiveAllowlist = $allowedKeys !== []
            ? array_values(array_intersect(self::SAFE_VALUE_KEYS, $allowedKeys))
            : self::SAFE_VALUE_KEYS;

        $sanitizedOld = $this->sanitizeValues($oldValues, $effectiveAllowlist);
        $sanitizedNew = $this->sanitizeValues($newValues, $effectiveAllowlist);

        $request = app()->bound('request') ? request() : null;
        $resolvedIp = $ipAddress ?? $request?->ip();
        $resolvedAgent = $userAgent ?? $request?->userAgent();

        return ActivityLog::create([
            'actor_id' => $actorId,
            'action' => Str::limit(trim($action), 80, ''),
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'summary' => Str::limit(trim($summary), 255, ''),
            'old_values' => $sanitizedOld !== [] ? $sanitizedOld : null,
            'new_values' => $sanitizedNew !== [] ? $sanitizedNew : null,
            'ip_address' => $resolvedIp !== null ? Str::limit($resolvedIp, 45, '') : null,
            'user_agent' => $resolvedAgent !== null ? Str::limit($resolvedAgent, 500, '') : null,
            'created_at' => now(),
        ]);
    }

    /**
     * Filter an arbitrary array down to explicitly allowlisted, non-sensitive keys.
     *
     * @param  array<string, mixed>  $values
     * @param  list<string>  $allowlist
     * @return array<string, mixed>
     */
    private function sanitizeValues(array $values, array $allowlist): array
    {
        if ($values === [] || $allowlist === []) {
            return [];
        }

        $filtered = [];

        foreach ($values as $key => $value) {
            if (! is_string($key) || ! in_array($key, $allowlist, true)) {
                continue;
            }

            if ($this->isForbiddenKey($key)) {
                continue;
            }

            $filtered[$key] = $this->sanitizeValue($value);
        }

        return $filtered;
    }

    private function isForbiddenKey(string $key): bool
    {
        $lower = mb_strtolower($key);

        foreach (self::FORBIDDEN_KEY_FRAGMENTS as $fragment) {
            if (str_contains($lower, $fragment)) {
                return true;
            }
        }

        return false;
    }

    private function sanitizeValue(mixed $value): mixed
    {
        if (is_null($value) || is_bool($value) || is_int($value) || is_float($value)) {
            return $value;
        }

        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        if (is_string($value)) {
            return Str::limit($value, 255, '');
        }

        if (is_array($value)) {
            $clean = [];
            foreach ($value as $k => $v) {
                if (is_string($k) && $this->isForbiddenKey($k)) {
                    continue;
                }
                $clean[$k] = $this->sanitizeValue($v);
            }

            return $clean;
        }

        return null;
    }
}
