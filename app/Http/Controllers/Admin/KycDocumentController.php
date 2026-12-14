<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MistriDocument;
use App\Models\User;
use App\Services\Admin\KycManagementService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class KycDocumentController extends Controller
{
    public function show(Request $request, MistriDocument $document, KycManagementService $service): StreamedResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return $service->streamDocument(
            actor: $actor,
            documentId: $document->id,
            download: $request->boolean('download'),
            preview: $request->boolean('preview'),
        );
    }
}
