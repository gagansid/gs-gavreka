<?php

namespace App\Observers;

use App\Filament\Resources\ContactMessageResource;
use App\Models\ContactMessage;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

class ContactMessageObserver implements ShouldHandleEventsAfterCommit
{
    public function created(ContactMessage $message): void
    {
        foreach (User::permission('messages.view')->where('is_active', true)->get() as $user) {
            if (! $user->can('dashboard.access')) {
                continue;
            }
            $notification = Notification::make()->title(__('editor.new_message', [], $user->locale))->body(e($message->subject))
                ->actions([Action::make('open')->label(__('editor.follow_up', [], $user->locale))->url(ContactMessageResource::getUrl('index'))])->toDatabase();
            $user->notifyNow($notification);
        }
    }
}
