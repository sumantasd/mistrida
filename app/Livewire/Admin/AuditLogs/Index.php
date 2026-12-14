<?php

namespace App\Livewire\Admin\AuditLogs;

use App\Models\ActivityLog;
use App\Models\AuthAuditLog;
use App\Services\Admin\AuditLogQueryService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(as: 'tab')]
    public string $activeTab = 'activity';

    // Activity Log filters
    public string $activitySearch = '';
    public string $activityActorId = '';
    public string $activityModule = '';
    public string $activityAction = '';
    public string $activityFromDate = '';
    public string $activityToDate = '';

    // Auth Log filters
    public string $authSearch = '';
    public string $authUserId = '';
    public string $authEvent = '';
    public string $authStatus = '';
    public string $authIp = '';
    public string $authFromDate = '';
    public string $authToDate = '';

    /** @var array<string, mixed>|null */
    public ?array $selectedDetail = null;
    public ?string $selectedType = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('audit_logs.view'), 403);

        if (! in_array($this->activeTab, ['activity', 'auth'], true)) {
            $this->activeTab = 'activity';
        }
    }

    public function switchTab(string $tab): void
    {
        $this->activeTab = in_array($tab, ['activity', 'auth'], true) ? $tab : 'activity';
        $this->selectedDetail = null;
        $this->selectedType = null;
        $this->resetPage();
    }

    public function updated($property): void
    {
        if (str_starts_with($property, 'activity') || str_starts_with($property, 'auth')) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        if ($this->activeTab === 'activity') {
            $this->activitySearch = '';
            $this->activityActorId = '';
            $this->activityModule = '';
            $this->activityAction = '';
            $this->activityFromDate = '';
            $this->activityToDate = '';
        } else {
            $this->authSearch = '';
            $this->authUserId = '';
            $this->authEvent = '';
            $this->authStatus = '';
            $this->authIp = '';
            $this->authFromDate = '';
            $this->authToDate = '';
        }
        $this->resetPage();
    }

    public function inspectActivity(int $id, AuditLogQueryService $service): void
    {
        abort_unless(auth()->user()?->can('audit_logs.view'), 403);
        $log = ActivityLog::query()->with('actor:id,name')->findOrFail($id);
        $this->selectedType = 'activity';
        $this->selectedDetail = $service->formatActivityLog($log);
    }

    public function inspectAuth(int $id, AuditLogQueryService $service): void
    {
        abort_unless(auth()->user()?->can('audit_logs.view'), 403);
        $log = AuthAuditLog::query()->with('user:id,name')->findOrFail($id);
        $this->selectedType = 'auth';
        $this->selectedDetail = $service->formatAuthLog($log);
    }

    public function closeDetail(): void
    {
        $this->selectedDetail = null;
        $this->selectedType = null;
    }

    public function render(AuditLogQueryService $service): View
    {
        $activityLogs = $this->activeTab === 'activity'
            ? $service->paginateActivityLogs([
                'search' => $this->activitySearch,
                'actor_id' => $this->activityActorId,
                'module' => $this->activityModule,
                'action' => $this->activityAction,
                'from_date' => $this->activityFromDate,
                'to_date' => $this->activityToDate,
            ])
            : null;

        $authLogs = $this->activeTab === 'auth'
            ? $service->paginateAuthLogs([
                'search' => $this->authSearch,
                'user_id' => $this->authUserId,
                'event' => $this->authEvent,
                'status' => $this->authStatus,
                'ip_address' => $this->authIp,
                'from_date' => $this->authFromDate,
                'to_date' => $this->authToDate,
            ])
            : null;

        return view('livewire.admin.audit-logs.index', [
            'activityLogs' => $activityLogs,
            'authLogs' => $authLogs,
            'users' => $service->filterableUsers(),
            'modules' => $service->distinctActivityModules(),
            'actions' => $service->distinctActivityActions(),
            'authEvents' => $service->distinctAuthEvents(),
            'service' => $service,
        ]);
    }
}
