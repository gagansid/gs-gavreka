<?php

namespace App\Http\Controllers;

use App\Models\ClientAttachment;
use App\Services\ClientAttachmentService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves private client project attachments from disk `client_private` with live Policy authorization.
 * Returns 404 for unauthenticated, unauthorized, revoked, internal-for-buyer, or missing files.
 */
class ClientAttachmentController extends Controller
{
    public function __construct(private ClientAttachmentService $attachments) {}

    public function show(Request $request, string $attachment): BinaryFileResponse
    {
        $record = ClientAttachment::query()->find($attachment);
        if (! $record instanceof ClientAttachment) {
            abort(404);
        }

        $buyerSurface = $request->routeIs('client.attachments.show');
        if (! $this->attachments->canAccess($record, $request->user(), $buyerSurface)) {
            abort(404);
        }

        $realFile = $this->attachments->resolveSafePath($record);
        if ($realFile === null) {
            abort(404);
        }

        // Serve untrusted PDFs as attachment (never inline on the authenticated origin); sandbox inline images.
        $disposition = (! $request->boolean('download') && $record->isImage())
            ? 'inline'
            : 'attachment';

        $safeAscii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $record->original_name) ?: 'file';
        $safeUtf8 = rawurlencode($record->original_name);

        $response = response()->file($realFile);
        $response->headers->set('Content-Type', $record->mime_type);
        $response->headers->set('Content-Disposition', $disposition.'; filename="'.$safeAscii.'"; filename*=UTF-8\'\''.$safeUtf8);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; sandbox");
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
