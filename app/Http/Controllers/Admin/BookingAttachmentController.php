<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BookingAttachment;
use App\Services\Booking\BookingService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BookingAttachmentController extends Controller
{
    public function show(Request $request, BookingAttachment $attachment, BookingService $service): StreamedResponse
    {
        return $service->streamAttachment(
            actor: $request->user(),
            attachmentId: $attachment->id,
            download: $request->boolean('download'),
        );
    }
}
