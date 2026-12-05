<?php

namespace App\Filament\Resources\ClientProjectHandlers\Concerns;

use App\Models\ClientProject;
use App\Models\ClientProjectReview;
use App\Models\User;
use App\Services\ClientReviewService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Buyer review reply, public testimonial consent moderation, and K11 unlock actions.
 */
trait HandlesReviewActions
{
    public function replyReviewAction(): Action
    {
        return Action::make('replyReview')
            ->label(__('client.reply_review_btn'))
            ->icon(Heroicon::OutlinedChatBubbleLeftRight)
            ->color('primary')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('replyReview', $this->getRecord()))
            ->modalWidth(Width::Large)
            ->modalIcon(Heroicon::OutlinedChatBubbleLeftRight)
            ->modalHeading(__('client.reply_review_heading'))
            ->modalSubmitActionLabel(__('client.save_reply_btn'))
            ->fillForm(function (array $arguments): array {
                abort_unless(Gate::allows('replyReview', $this->getRecord()), 403);
                $review = $this->findProjectReview((string) ($arguments['review'] ?? ''));

                return ['admin_reply' => $review->admin_reply ?? ''];
            })
            ->schema([
                Textarea::make('admin_reply')
                    ->label(__('client.admin_reply_label'))
                    ->required()
                    ->minLength(2)
                    ->maxLength(4000)
                    ->rows(4)
                    ->placeholder(__('client.admin_reply_placeholder')),
            ])
            ->action(function (array $data, array $arguments): void {
                try {
                    /** @var User $actor */
                    $actor = auth()->user();
                    $review = $this->findProjectReview((string) ($arguments['review'] ?? ''));
                    app(ClientReviewService::class)->reply($review, $actor, (string) ($data['admin_reply'] ?? ''));

                    Notification::make()->success()->title(__('client.review_reply_saved_notice'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function approvePublicReviewAction(): Action
    {
        return Action::make('approvePublicReview')
            ->label(__('client.approve_public_review_btn'))
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('moderateReview', $this->getRecord()))
            ->requiresConfirmation()
            ->modalHeading(__('client.approve_public_review_heading'))
            ->modalDescription(__('client.approve_public_review_desc'))
            ->action(function (array $arguments): void {
                try {
                    /** @var User $actor */
                    $actor = auth()->user();
                    $review = $this->findProjectReview((string) ($arguments['review'] ?? ''));
                    app(ClientReviewService::class)->moderate($review, $actor, true);

                    Notification::make()->success()->title(__('client.review_approved_public_notice'))->send();
                } catch (ValidationException $e) {
                    Notification::make()
                        ->danger()
                        ->title(collect($e->errors())->flatten()->first() ?: __('client.review_consent_required_for_approval'))
                        ->send();
                }
            });
    }

    public function revokePublicReviewAction(): Action
    {
        return Action::make('revokePublicReview')
            ->label(__('client.revoke_public_review_btn'))
            ->icon(Heroicon::OutlinedEyeSlash)
            ->color('warning')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('moderateReview', $this->getRecord()))
            ->requiresConfirmation()
            ->modalHeading(__('client.revoke_public_review_heading'))
            ->modalDescription(__('client.revoke_public_review_desc'))
            ->action(function (array $arguments): void {
                /** @var User $actor */
                $actor = auth()->user();
                $review = $this->findProjectReview((string) ($arguments['review'] ?? ''));
                app(ClientReviewService::class)->moderate($review, $actor, false);

                Notification::make()->success()->title(__('client.review_revoked_public_notice'))->send();
            });
    }

    public function unlockReviewAction(): Action
    {
        return Action::make('unlockReview')
            ->label(__('client.unlock_review_btn'))
            ->icon(Heroicon::OutlinedLockOpen)
            ->color('gray')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('moderateReview', $this->getRecord()))
            ->requiresConfirmation()
            ->modalHeading(__('client.unlock_review_heading'))
            ->modalDescription(__('client.unlock_review_desc'))
            ->action(function (array $arguments): void {
                /** @var User $actor */
                $actor = auth()->user();
                $review = $this->findProjectReview((string) ($arguments['review'] ?? ''));
                app(ClientReviewService::class)->unlock($review, $actor);

                Notification::make()->success()->title(__('client.review_unlocked_notice'))->send();
            });
    }

    protected function findProjectReview(string $id): ClientProjectReview
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return ClientProjectReview::query()
            ->where('client_project_id', $record->id)
            ->whereKey($id)
            ->firstOrFail();
    }
}
