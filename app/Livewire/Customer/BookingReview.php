<?php

namespace App\Livewire\Customer;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Review;
use App\Services\Admin\ReviewManagementService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class BookingReview extends Component
{
    public Booking $booking;

    public int $rating = 0;

    public string $comment = '';

    public ?string $flashMessage = null;

    public ?string $errorMessage = null;

    public function mount(Booking $booking): void
    {
        abort_unless(auth()->check() && auth()->user()->hasRole('customer'), 403);
        abort_unless((int) $booking->customer_id === (int) auth()->id(), 403);

        $this->booking = $booking;
    }

    public function setRating(int $stars): void
    {
        $this->rating = max(1, min(5, $stars));
    }

    public function submitReview(ReviewManagementService $reviewService): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;

        $customer = auth()->user();
        if (! $customer || ! $customer->hasRole('customer') || (int) $this->booking->customer_id !== (int) $customer->id) {
            abort(403);
        }

        $this->comment = trim($this->comment);

        $this->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'rating.min' => 'Please select a star rating between 1 and 5.',
            'comment.required' => 'Please write your review.',
            'comment.min' => 'Your review must be at least 10 characters.',
            'comment.max' => 'Your review cannot exceed 1,000 characters.',
        ]);

        try {
            $reviewService->submitCustomerReview($this->booking->fresh(), $customer, [
                'rating' => $this->rating,
                'comment' => $this->comment,
                'require_comment' => true,
            ]);

            $this->flashMessage = 'Thank you for your feedback! Your review has been published.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first();
        }
    }

    public function render(): View
    {
        $freshBooking = $this->booking->fresh(['mistri.mistriProfile', 'service']);
        $existingReview = Review::query()
            ->where('booking_id', $freshBooking->id)
            ->first();

        return view('livewire.customer.booking-review', [
            'freshBooking' => $freshBooking,
            'existingReview' => $existingReview,
            'isCompleted' => $freshBooking->status === BookingStatus::Completed,
        ]);
    }
}
