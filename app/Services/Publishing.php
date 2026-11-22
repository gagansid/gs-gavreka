<?php

namespace App\Services;

use App\Models\PublicationStatus;
use App\Models\PublicationStatusTransition;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class Publishing
{
    /** A due schedule processed within this window keeps its planned time as the publication time. */
    public const SCHEDULE_TOLERANCE_MINUTES = 60;

    /** System runs (scheduler, no user) publishing a due schedule use the scheduled time, not the run time. */
    private static function publicationTime(Model $m, ?string $from): CarbonInterface
    {
        $scheduledAt = $m->getOriginal('scheduled_at');
        if (! Auth::user() && $scheduledAt && PublicationStatus::whereKey($from)->value('code') === 'scheduled'
            && $scheduledAt->lte(now()) && $scheduledAt->gte(now()->subMinutes(self::SCHEDULE_TOLERANCE_MINUTES))) {
            return $scheduledAt;
        }

        return now()->toImmutable();
    }

    public static function validate(Model $m): void
    {
        $fail = fn ($key, $message) => throw ValidationException::withMessages([$key => $message]);
        if (! in_array($m->locale, array_keys(config('gavreka.locales')), true)) {
            $fail('locale', __('workflow.unsupported_locale'));
        }
        $restoring = $m->resettingForRestore || $m->exists && $m->isDirty('deleted_at') && $m->deleted_at === null && $m->getRawOriginal('deleted_at') !== null;
        if (! $restoring && $m->exists && Auth::user() && in_array(PublicationStatus::find($m->getRawOriginal('publication_status_id'))?->code, ['published', 'scheduled'], true) && ! Auth::user()->can('publication.publish') && $m->isDirty(['title', 'slug', 'excerpt', 'body', 'publication_status_id', 'seo_title', 'seo_description'])) {
            abort(403);
        }
        $target = PublicationStatus::find($m->publication_status_id);
        if (! $target) {
            $fail('publication_status_id', __('workflow.missing_status'));
        }
        $changed = ! $m->exists || $m->isDirty('publication_status_id');
        if ($changed && ! $target->is_active) {
            $fail('publication_status_id', __('workflow.inactive_status'));
        }
        $draft = PublicationStatus::where('code', 'draft')->firstOrFail();
        $from = $m->exists ? $m->getRawOriginal('publication_status_id') : $draft->id;
        if (! ($restoring && $target->code === 'draft') && $changed && $from !== $target->id) {
            $transition = PublicationStatusTransition::where('from_status_id', $from)->where('to_status_id', $target->id)->first();
            if (! $transition) {
                $fail('publication_status_id', __('workflow.invalid_transition'));
            }
            if (Auth::user() && ! Auth::user()->can($transition->permission)) {
                abort(403);
            }
            // A custom transition row cannot lower the bar: going public always needs publish rights.
            if (Auth::user() && in_array($target->code, PublicationStatusTransition::PUBLISHING_TARGETS, true) && ! Auth::user()->can('publication.publish')) {
                abort(403);
            }
        }
        if ($target->code === 'scheduled') {
            if (! $m->scheduled_at || (($changed || $m->isDirty('scheduled_at')) && $m->scheduled_at->isPast())) {
                $fail('scheduled_at', __('workflow.future_schedule'));
            }
            if (Auth::user() && $m->isDirty('scheduled_at') && ! Auth::user()->can('publication.publish')) {
                abort(403);
            }
            $m->published_at = null;
        } elseif ($target->code === 'published') {
            if ($changed) {
                $m->published_at = self::publicationTime($m, $from);
            }
            // The original public date survives archive/republish and restore cycles.
            $m->first_published_at ??= $m->published_at;
            $m->scheduled_at = null;
        } else {
            $m->published_at = null;
            $m->scheduled_at = null;
        }
    }
}
