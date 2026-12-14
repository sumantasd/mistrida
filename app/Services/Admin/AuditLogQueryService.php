<?php

namespace App\Services\Admin;

use App\Models\ActivityLog;
use App\Models\AuthAuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class AuditLogQueryService
{
    private const TIMEZONE = 'Asia/Kolkata';

    /** @var list<string> */
    private const SENSITIVE_FRAGMENTS = [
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
        'authorization',
        'signature',
    ];

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateActivityLogs(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = ActivityLog::query()
            ->with(['actor:id,name'])
            ->latest('id');

        if (($search = trim((string) ($filters['search'] ?? ''))) !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('summary', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%")
                    ->orWhere('subject_type', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhereHas('actor', fn ($aq) => $aq->where('name', 'like', "%{$search}%"));
            });
        }

        if (! empty($filters['actor_id'])) {
            $query->where('actor_id', (int) $filters['actor_id']);
        }

        if (($action = trim((string) ($filters['action'] ?? ''))) !== '') {
            $query->where('action', $action);
        }

        if (($module = trim((string) ($filters['module'] ?? ''))) !== '') {
            $query->where(function ($q) use ($module) {
                $q->where('action', 'like', "{$module}.%")
                    ->orWhere('subject_type', 'like', "%{$module}%");
            });
        }

        if (! empty($filters['from_date'])) {
            $from = CarbonImmutable::parse((string) $filters['from_date'], self::TIMEZONE)->startOfDay()->utc();
            $query->where('created_at', '>=', $from);
        }

        if (! empty($filters['to_date'])) {
            $to = CarbonImmutable::parse((string) $filters['to_date'], self::TIMEZONE)->endOfDay()->utc();
            $query->where('created_at', '<=', $to);
        }

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateAuthLogs(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = AuthAuditLog::query()
            ->with(['user:id,name'])
            ->latest('id');

        if (($search = trim((string) ($filters['search'] ?? ''))) !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('event', 'like', "%{$search}%")
                    ->orWhere('identifier_masked', 'like', "%{$search}%")
                    ->orWhere('auth_method', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%"));
            });
        }

        if (! empty($filters['user_id'])) {
            $query->where('user_id', (int) $filters['user_id']);
        }

        if (($event = trim((string) ($filters['event'] ?? ''))) !== '') {
            $query->where('event', $event);
        }

        if (($status = trim((string) ($filters['status'] ?? ''))) !== '') {
            $query->where('status', $status);
        }

        if (($ip = trim((string) ($filters['ip_address'] ?? ''))) !== '') {
            $query->where('ip_address', 'like', "%{$ip}%");
        }

        if (! empty($filters['from_date'])) {
            $from = CarbonImmutable::parse((string) $filters['from_date'], self::TIMEZONE)->startOfDay()->utc();
            $query->where('created_at', '>=', $from);
        }

        if (! empty($filters['to_date'])) {
            $to = CarbonImmutable::parse((string) $filters['to_date'], self::TIMEZONE)->endOfDay()->utc();
            $query->where('created_at', '<=', $to);
        }

        return $query->paginate($perPage);
    }

    /**
     * Format an ActivityLog safely for UI/API responses.
     *
     * @return array<string, mixed>
     */
    public function formatActivityLog(ActivityLog $log): array
    {
        return [
            'id' => $log->id,
            'actor_id' => $log->actor_id,
            'actor_name' => $log->actor?->name ?? 'System',
            'action' => $log->action,
            'module' => $this->resolveModuleLabel($log),
            'subject_type' => $log->subject_type ? class_basename($log->subject_type) : null,
            'subject_id' => $log->subject_id,
            'summary' => $log->summary,
            'old_values' => $this->sanitizeMetadata($log->old_values),
            'new_values' => $this->sanitizeMetadata($log->new_values),
            'ip_address' => $log->ip_address,
            'user_agent' => $log->user_agent,
            'created_at' => $log->created_at?->timezone(self::TIMEZONE)->format('d M Y, h:i:s A'),
            'created_at_iso' => $log->created_at?->toIso8601String(),
        ];
    }

    /**
     * Format an AuthAuditLog safely for UI/API responses.
     *
     * @return array<string, mixed>
     */
    public function formatAuthLog(AuthAuditLog $log): array
    {
        return [
            'id' => $log->id,
            'user_id' => $log->user_id,
            'user_name' => $log->user?->name ?? 'Unauthenticated / Unknown',
            'event' => $log->event,
            'auth_method' => $log->auth_method,
            'identifier_masked' => $log->identifier_masked ?? '—',
            'status' => $log->status?->value ?? 'unknown',
            'ip_address' => $log->ip_address,
            'user_agent' => $log->user_agent,
            'meta' => $this->sanitizeMetadata($log->meta),
            'created_at' => $log->created_at?->timezone(self::TIMEZONE)->format('d M Y, h:i:s A'),
            'created_at_iso' => $log->created_at?->toIso8601String(),
        ];
    }

    /**
     * Defense-in-depth recursive metadata sanitizer.
     *
     * @param  array<string, mixed>|null  $data
     * @return array<string, mixed>
     */
    public function sanitizeMetadata(?array $data): array
    {
        if (! is_array($data) || $data === []) {
            return [];
        }

        $sanitized = [];
        foreach ($data as $key => $value) {
            $lowerKey = strtolower((string) $key);
            $isSensitive = false;
            foreach (self::SENSITIVE_FRAGMENTS as $fragment) {
                if (str_contains($lowerKey, $fragment)) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($isSensitive) {
                $sanitized[$key] = '***REDACTED***';
                continue;
            }

            $sanitized[$key] = is_array($value) ? $this->sanitizeMetadata($value) : $value;
        }

        return $sanitized;
    }

    /**
     * @return list<string>
     */
    public function distinctActivityActions(): array
    {
        return ActivityLog::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action')
            ->all();
    }

    /**
     * @return list<string>
     */
    public function distinctActivityModules(): array
    {
        return ActivityLog::query()
            ->select('action')
            ->distinct()
            ->pluck('action')
            ->map(fn (string $action) => str_contains($action, '.') ? explode('.', $action, 2)[0] : $action)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public function distinctAuthEvents(): array
    {
        return AuthAuditLog::query()
            ->select('event')
            ->distinct()
            ->orderBy('event')
            ->pluck('event')
            ->all();
    }

    /**
     * @return Collection<int, User>
     */
    public function filterableUsers(): Collection
    {
        return User::query()
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name']);
    }

    protected function resolveModuleLabel(ActivityLog $log): string
    {
        if (str_contains($log->action, '.')) {
            return ucfirst(explode('.', $log->action, 2)[0]);
        }

        return $log->subject_type ? class_basename($log->subject_type) : 'System';
    }
}
