<?php

namespace App\Livewire\Partner;

use App\Models\SupportTicket;
use App\Services\Admin\SupportManagementService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;

class SafetyComplaints extends Component
{
    use WithFileUploads;

    public string $bookingId = '';
    public string $category = 'misbehaviour';
    public string $description = '';
    public string $idempotencyKey = '';
    /** @var array<int, mixed> */
    public array $attachments = [];

    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function mount(): void
    {
        abort_unless(auth()->check() && auth()->user()?->hasRole('mistri'), 403);
        $this->idempotencyKey = Str::uuid()->toString();
    }

    public function submitComplaint(SupportManagementService $service): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
        abort_unless(auth()->check() && auth()->user()?->hasRole('mistri'), 403);

        $this->validate([
            'bookingId' => ['required', 'integer', 'exists:bookings,id'],
            'category' => ['required', 'string', 'in:'.implode(',', array_keys(SupportManagementService::SAFETY_CATEGORIES))],
            'description' => ['required', 'string', 'min:10', 'max:3000'],
            'attachments.*' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,mp4,mov,webm', 'max:20480'],
        ]);

        try {
            $complaint = $service->createSafetyComplaint(auth()->user(), [
                'booking_id' => (int) $this->bookingId,
                'category' => $this->category,
                'description' => $this->description,
                'idempotency_key' => $this->idempotencyKey,
            ], array_filter($this->attachments));

            $this->reset(['bookingId', 'description', 'attachments']);
            $this->category = 'misbehaviour';
            $this->idempotencyKey = Str::uuid()->toString();
            $this->flashMessage = "Complaint {$complaint->complaint_code} submitted successfully.";
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();
        }
    }

    public function render(SupportManagementService $service): View
    {
        $user = auth()->user();
        $eligibleBookings = $service->eligibleBookingsForSafetyComplaint($user);
        $selectedBooking = $this->bookingId !== ''
            ? $eligibleBookings->firstWhere('id', (int) $this->bookingId)
            : null;

        $complaints = SupportTicket::query()
            ->where('user_id', $user->id)
            ->where('is_safety_complaint', true)
            ->with(['booking:id,booking_number', 'reportedUser:id,name', 'attachments'])
            ->latest('id')
            ->get();

        return view('livewire.shared.safety-complaints', [
            'roleLabel' => 'Customer',
            'eligibleBookings' => $eligibleBookings,
            'selectedBooking' => $selectedBooking,
            'otherPartyName' => $selectedBooking?->customer?->name,
            'complaints' => $complaints,
            'attachmentRouteName' => 'partner.safety-complaints.attachment',
        ])->layout('layouts.partner', ['title' => 'Safety & Complaints']);
    }
}
