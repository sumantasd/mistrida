<?php

namespace App\Services\Admin;

use App\Enums\UserStatus;
use App\Http\Middleware\EnsureActiveAdminUser;
use App\Models\MistriProfile;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;

class MistriPerformanceService
{
    public function authorizeActor(User $actor): void
    {
        if (
            $actor->status !== UserStatus::Active
            || ! $actor->hasAnyRole(EnsureActiveAdminUser::ADMIN_ROLES)
            || ! ($actor->can('mistris.manage') || $actor->can('reports.view'))
        ) {
            throw new AuthorizationException('Unauthorized to view Mistri performance.');
        }
    }

    /**
     * @return array{bookings_available: bool, reviews_available: bool}
     */
    public function moduleAvailability(): array
    {
        return [
            'bookings_available' => Schema::hasTable('bookings'),
            'reviews_available' => Schema::hasTable('reviews'),
        ];
    }

    public function paginatePerformance(
        User $actor,
        string $search = '',
        string $sortBy = 'total_jobs_completed',
        string $sortDir = 'desc',
        int $perPage = 10,
    ): LengthAwarePaginator {
        $this->authorizeActor($actor);

        $allowedSorts = ['total_jobs_completed', 'avg_rating', 'completion_rate', 'total_reviews', 'id'];
        $column = in_array($sortBy, $allowedSorts, true) ? $sortBy : 'total_jobs_completed';
        $direction = strtolower($sortDir) === 'asc' ? 'asc' : 'desc';

        return MistriProfile::query()
            ->with(['user:id,name,phone,status'])
            ->when(trim($search) !== '', function ($q) use ($search): void {
                $t = trim($search);
                $q->where('provider_code', 'like', '%'.$t.'%')
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.$t.'%'));
            })
            ->orderBy($column, $direction)
            ->paginate($perPage);
    }
}
