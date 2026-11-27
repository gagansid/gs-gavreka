<?php

namespace App\Observers;

use App\Models\PublicationStatus;
use App\Models\User;
use App\Services\SiteSettings;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class PublishingObserver implements ShouldHandleEventsAfterCommit
{
    public function created(Model $m): void
    {
        $this->send($m);
    }

    public function updated(Model $m): void
    {
        if ($m->wasChanged('publication_status_id')) {
            $this->send($m);
        }
    }

    private function send(Model $m): void
    {
        if (! Schema::hasTable('notifications')) {
            return;
        }
        $code = PublicationStatus::find($m->publication_status_id)?->code;
        if ($code === 'draft') {
            return;
        }
        $settings = app(SiteSettings::class);
        if (! $settings->get('notify_'.$code, true)) {
            return;
        }
        $users = $code === 'in_review' ? User::permission('publication.review')->where('is_active', true)->get() : collect([$m->content?->author])->filter();
        foreach ($users as $u) {
            if ($u->id === auth()->id()) {
                continue;
            }
            $note = Notification::make()->title($m->title)->body(($m->locale ?? '').' · '.(PublicationStatus::find($m->publication_status_id)?->name[$u->locale] ?? $code));
            $u->notifyNow($note->toDatabase());
        }
    }
}
