<?php

namespace App\Services;

use App\Models\ClientAttachment;
use App\Models\ClientPaymentSubmission;
use App\Models\ClientProgressComment;
use App\Models\ClientProgressUpdate;
use App\Models\ClientProject;
use App\Models\User;
use App\Support\UploadLimits;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stores and authorizes private client project attachments on disk `client_private`.
 * Enforces strict extension + finfo MIME + magic header checks and rejects SVG/executables.
 */
class ClientAttachmentService
{
    public const DISK = 'client_private';

    /** @var array<string, list<string>> */
    public const BUYER_ALLOWED_MIMES = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
        'application/pdf' => ['pdf'],
    ];

    /** @var array<string, list<string>> */
    public const INTERNAL_EXTRA_MIMES = [
        'application/zip' => ['zip'],
        'application/x-zip-compressed' => ['zip'],
    ];

    /** @var list<string> */
    public const INLINE_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf',
    ];

    /** @var list<string> */
    private const FORBIDDEN_EXTENSIONS = [
        'svg', 'svgz', 'php', 'phtml', 'phar', 'js', 'mjs', 'cjs',
        'html', 'htm', 'xhtml', 'xml', 'exe', 'sh', 'bat', 'cmd',
        'com', 'msi', 'dll', 'scr', 'jar', 'py', 'rb', 'pl', 'cgi',
        'asp', 'aspx', 'jsp',
    ];

    public function store(
        UploadedFile $file,
        ClientProject $project,
        Model $attachable,
        User $uploader,
        bool $isInternal = false,
    ): ClientAttachment {
        abort_unless($uploader->is_active && ! $uploader->trashed(), 403);

        $isBuyer = $uploader->can('client_portal.access') && ! $uploader->can('dashboard.access');

        if ($isBuyer) {
            if ($attachable instanceof ClientProgressComment && $attachable->is_internal) {
                abort(403);
            }
            $isInternal = false;
            abort_unless(Gate::forUser($uploader)->allows('accessAsBuyer', $project), 403);
            $allowedMimes = self::BUYER_ALLOWED_MIMES;
        } else {
            abort_unless($uploader->can('dashboard.access') && ! $project->trashed(), 403);
            if ($isInternal) {
                abort_unless(Gate::forUser($uploader)->allows('postInternalNote', $project), 403);
            } else {
                $allowed = Gate::forUser($uploader)->allows('createProgress', $project)
                    || Gate::forUser($uploader)->allows('updateProgress', $project)
                    || Gate::forUser($uploader)->allows('commentProgress', $project)
                    || ($attachable instanceof ClientPaymentSubmission && ($uploader->can('client_payments.create') || $uploader->can('client_payments.update') || $uploader->can('client_payments.verify')));
                abort_unless($allowed, 403);
            }
            $allowedMimes = array_merge(self::BUYER_ALLOWED_MIMES, self::INTERNAL_EXTRA_MIMES);
        }

        $attachableProjectId = match (true) {
            $attachable instanceof ClientProject => $attachable->id,
            $attachable instanceof ClientPaymentSubmission => (string) ($attachable->term?->client_project_id ?? ''),
            default => (string) ($attachable->getAttribute('client_project_id') ?? ''),
        };
        abort_unless($attachableProjectId === $project->id, 403);

        if (! $file->isValid()) {
            throw ValidationException::withMessages(['attachments' => __('client.attachment_upload_invalid')]);
        }

        $realPath = $file->getRealPath();
        if (! is_string($realPath) || $realPath === '' || ! is_file($realPath) || ! is_readable($realPath)) {
            throw ValidationException::withMessages(['attachments' => __('client.attachment_upload_invalid')]);
        }

        $sizeBytes = (int) filesize($realPath);
        $maxKb = UploadLimits::effectiveKb();
        if ($sizeBytes <= 0 || $sizeBytes > $maxKb * 1024) {
            throw ValidationException::withMessages([
                'attachments' => __('client.attachment_size_exceeded', ['max' => $maxKb]),
            ]);
        }

        $originalName = $this->sanitizeOriginalName((string) $file->getClientOriginalName());
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($ext === '' || in_array($ext, self::FORBIDDEN_EXTENSIONS, true)) {
            throw ValidationException::withMessages(['attachments' => __('client.attachment_type_forbidden')]);
        }

        $head = (string) file_get_contents($realPath, false, null, 0, 512);
        if (preg_match('/<svg\b|<!doctype\s+svg|<\?(?:php|=)/i', $head)) {
            throw ValidationException::withMessages(['attachments' => __('client.attachment_type_forbidden')]);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = strtolower(trim((string) ($finfo->file($realPath) ?: '')));

        if (! isset($allowedMimes[$detectedMime]) || ! in_array($ext, $allowedMimes[$detectedMime], true)) {
            throw ValidationException::withMessages(['attachments' => __('client.attachment_type_forbidden')]);
        }

        $this->verifyBinarySignature($realPath, $head, $detectedMime);

        $normalizedMime = $detectedMime === 'application/x-zip-compressed' ? 'application/zip' : $detectedMime;
        $canonicalExt = match ($normalizedMime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            'application/zip' => 'zip',
            default => throw ValidationException::withMessages(['attachments' => __('client.attachment_type_forbidden')]),
        };

        $sha256 = (string) hash_file('sha256', $realPath);
        $path = $project->id.'/'.Str::uuid7()->toString().'.'.$canonicalExt;

        $stream = fopen($realPath, 'rb');
        if ($stream === false) {
            throw ValidationException::withMessages(['attachments' => __('client.attachment_upload_invalid')]);
        }

        try {
            $written = Storage::disk(self::DISK)->put($path, $stream);
        } finally {
            fclose($stream);
        }

        if (! $written) {
            throw ValidationException::withMessages(['attachments' => __('client.attachment_upload_invalid')]);
        }

        try {
            return DB::transaction(fn (): ClientAttachment => ClientAttachment::create([
                'client_project_id' => $project->id,
                'attachable_type' => $attachable->getMorphClass(),
                'attachable_id' => $attachable->getKey(),
                'disk' => self::DISK,
                'path' => $path,
                'original_name' => $originalName,
                'mime_type' => $normalizedMime,
                'size_bytes' => $sizeBytes,
                'sha256' => $sha256,
                'is_internal' => $isInternal,
                'uploaded_by' => $uploader->id,
            ]));
        } catch (\Throwable $e) {
            Storage::disk(self::DISK)->delete($path);
            throw $e;
        }
    }

    public function canAccess(ClientAttachment $attachment, ?User $user, bool $buyerSurface): bool
    {
        if (! $user instanceof User || ! $user->is_active || $user->trashed() || $attachment->trashed()) {
            return false;
        }

        $project = $attachment->project()->withTrashed()->first();
        if (! $project instanceof ClientProject) {
            return false;
        }

        if ($buyerSurface) {
            if (! $user->can('client_portal.access') || $user->can('dashboard.access')) {
                return false;
            }

            if ($attachment->is_internal) {
                return false;
            }

            if (! Gate::forUser($user)->allows('accessAsBuyer', $project)) {
                return false;
            }

            if ($attachment->attachable_type === ClientProgressComment::class) {
                $comment = ClientProgressComment::query()->find($attachment->attachable_id);
                if (! $comment || $comment->is_internal) {
                    return false;
                }
            } elseif ($attachment->attachable_type === ClientProgressUpdate::class) {
                if (! ClientProgressUpdate::query()->whereKey($attachment->attachable_id)->exists()) {
                    return false;
                }
            } elseif ($attachment->attachable_type === ClientPaymentSubmission::class) {
                if (! ClientPaymentSubmission::query()->whereKey($attachment->attachable_id)->exists()) {
                    return false;
                }
            }

            return true;
        }

        if (! $user->can('dashboard.access')) {
            return false;
        }

        // K4: Payment proof attachments are gated via ClientPaymentTermPolicy (supports Finance roles without client_projects.view).
        if ($attachment->attachable_type === ClientPaymentSubmission::class) {
            if (! $user->can('client_payments.view')) {
                return false;
            }
            $submission = ClientPaymentSubmission::withTrashed()->with('term')->find($attachment->attachable_id);
            if ($submission?->term && Gate::forUser($user)->allows('view', $submission->term)) {
                return true;
            }

            return Gate::forUser($user)->allows('view', $project);
        }

        if (! Gate::forUser($user)->allows('view', $project)) {
            return false;
        }

        if ($attachment->is_internal && ! $user->can('client_progress.internal_note')) {
            return false;
        }

        return true;
    }

    /**
     * Resolves a verified, traversal-safe absolute file path inside `client_private`.
     */
    public function resolveSafePath(ClientAttachment $attachment): ?string
    {
        if ($attachment->disk !== self::DISK || ! filled($attachment->path)) {
            return null;
        }

        $path = str_replace('\\', '/', $attachment->path);
        if (
            str_contains($path, '..')
            || str_starts_with($path, '/')
            || ! str_starts_with($path, $attachment->client_project_id.'/')
            || ! preg_match('/^[0-9a-f-]+\/[0-9a-f-]+\.(jpg|png|webp|pdf|zip)$/i', $path)
        ) {
            return null;
        }

        $diskRoot = realpath(Storage::disk(self::DISK)->path(''));
        if (! is_string($diskRoot) || $diskRoot === '') {
            return null;
        }

        $candidate = $diskRoot.DIRECTORY_SEPARATOR.$path;
        if (is_link($candidate) || ! is_file($candidate)) {
            return null;
        }

        $resolved = realpath($candidate);
        if (! is_string($resolved) || ! str_starts_with($resolved, $diskRoot.DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $resolved;
    }

    /** @return list<string> */
    public static function acceptedMimes(bool $internal): array
    {
        return array_keys($internal ? array_merge(self::BUYER_ALLOWED_MIMES, self::INTERNAL_EXTRA_MIMES) : self::BUYER_ALLOWED_MIMES);
    }

    private function verifyBinarySignature(string $realPath, string $head, string $mime): void
    {
        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $info = @getimagesize($realPath);
            $expectedType = match ($mime) {
                'image/jpeg' => IMAGETYPE_JPEG,
                'image/png' => IMAGETYPE_PNG,
                'image/webp' => IMAGETYPE_WEBP,
            };

            if ($info === false || ($info[0] ?? 0) <= 0 || ($info[1] ?? 0) <= 0 || ($info[2] ?? 0) !== $expectedType) {
                throw ValidationException::withMessages(['attachments' => __('client.attachment_type_forbidden')]);
            }

            return;
        }

        if ($mime === 'application/pdf') {
            if (! str_starts_with(ltrim($head), '%PDF-')) {
                throw ValidationException::withMessages(['attachments' => __('client.attachment_type_forbidden')]);
            }

            return;
        }

        if (in_array($mime, ['application/zip', 'application/x-zip-compressed'], true)) {
            $magic = substr($head, 0, 4);
            if (! in_array($magic, ["PK\x03\x04", "PK\x05\x06", "PK\x07\x08"], true)) {
                throw ValidationException::withMessages(['attachments' => __('client.attachment_type_forbidden')]);
            }
        }
    }

    private function sanitizeOriginalName(string $name): string
    {
        $base = basename(str_replace(['\\', "\0"], ['/', ''], $name));
        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', '', trim($base)) ?: 'attachment';

        return mb_substr($clean, 0, 255);
    }
}
