<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportTicketAttachment;
use App\Services\Admin\SupportManagementService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupportAttachmentController extends Controller
{
    public function show(Request $request, SupportTicketAttachment $attachment, SupportManagementService $service): StreamedResponse
    {
        return $service->streamAttachment(
            actor: $request->user(),
            attachmentId: $attachment->id,
            download: $request->boolean('download'),
        );
    }
}
