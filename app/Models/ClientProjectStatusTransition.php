<?php

namespace App\Models;

use Illuminate\Validation\ValidationException;

class ClientProjectStatusTransition extends BusinessModel
{
    public const ACTORS = ['internal', 'buyer', 'both'];

    protected static function booted(): void
    {
        static::saving(function (self $transition): void {
            if ($transition->from_status_id === $transition->to_status_id) {
                throw ValidationException::withMessages(['to_status_id' => __('workflow.invalid_transition')]);
            }
            if (! in_array($transition->allowed_actor, self::ACTORS, true)) {
                throw ValidationException::withMessages(['allowed_actor' => __('workflow.invalid_actor')]);
            }
            $duplicate = static::withTrashed()
                ->where('from_status_id', $transition->from_status_id)
                ->where('to_status_id', $transition->to_status_id)
                ->when($transition->exists, fn ($q) => $q->whereKeyNot($transition->getKey()))
                ->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['to_status_id' => __('workflow.transition_duplicate')]);
            }
        });
    }

    public function fromStatus()
    {
        return $this->belongsTo(ClientProjectStatus::class, 'from_status_id');
    }

    public function toStatus()
    {
        return $this->belongsTo(ClientProjectStatus::class, 'to_status_id');
    }
}
