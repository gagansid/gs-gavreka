<?php

namespace App\Models;

use Illuminate\Validation\ValidationException;

class PublicationStatusTransition extends BusinessModel
{
    /** Target status codes that make content public or queue it to become public. */
    public const PUBLISHING_TARGETS = ['published', 'scheduled'];

    public const PUBLISH_PERMISSION = 'publication.publish';

    protected static function booted(): void
    {
        static::saving(function (self $transition) {
            if (! self::permissionAllowed($transition->to_status_id, $transition->permission)) {
                throw ValidationException::withMessages(['permission' => __('workflow.publish_permission_required')]);
            }
        });
    }

    public static function permissionAllowed(?string $toStatusId, ?string $permission): bool
    {
        $code = $toStatusId ? PublicationStatus::withTrashed()->whereKey($toStatusId)->value('code') : null;

        return ! in_array($code, self::PUBLISHING_TARGETS, true) || $permission === self::PUBLISH_PERMISSION;
    }

    public function fromStatus()
    {
        return $this->belongsTo(PublicationStatus::class, 'from_status_id');
    }

    public function toStatus()
    {
        return $this->belongsTo(PublicationStatus::class, 'to_status_id');
    }
}
