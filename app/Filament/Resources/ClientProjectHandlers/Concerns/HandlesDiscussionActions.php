<?php

namespace App\Filament\Resources\ClientProjectHandlers\Concerns;

use App\Models\ClientMilestone;
use App\Models\ClientProgressComment;
use App\Models\ClientProgressUpdate;
use App\Models\ClientProject;
use App\Models\ClientProjectRevision;
use App\Models\User;
use App\Services\ClientAttachmentService;
use App\Services\ClientProgressService;
use App\Support\UploadLimits;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;

/**
 * Public project comments, strictly isolated internal notes, comment resolution, revisions, and private attachments.
 */
trait HandlesDiscussionActions
{
    public function postProjectCommentAction(): Action
    {
        return Action::make('postProjectComment')
            ->label(__('client.add_project_comment'))
            ->icon(Heroicon::OutlinedChatBubbleLeftRight)
            ->color('primary')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('commentProgress', $this->getRecord()))
            ->modalWidth(Width::Large)
            ->modalIcon(Heroicon::OutlinedChatBubbleLeftRight)
            ->modalHeading(__('client.add_project_comment_heading'))
            ->modalDescription(__('client.add_project_comment_desc'))
            ->modalSubmitActionLabel(__('client.send_comment'))
            ->fillForm(function (array $arguments): array {
                /** @var ClientProject $record */
                $record = $this->getRecord();
                $type = (string) ($arguments['target_type'] ?? '');
                $id = (string) ($arguments['target_id'] ?? '');
                if ($type !== '' && $id !== '') {
                    return ['target_ref' => $type.':'.$id];
                }

                $latestUpdate = $record->progressUpdates()->first();

                return ['target_ref' => $latestUpdate ? 'update:'.$latestUpdate->id : 'project:'.$record->id];
            })
            ->schema(fn (): array => [
                Select::make('target_ref')
                    ->label(__('client.comment_thread_target'))
                    ->options(fn (): array => $this->commentTargetOptions())
                    ->required()
                    ->searchable(),
                Textarea::make('body')
                    ->label(__('client.comment_body'))
                    ->required()
                    ->rows(4)
                    ->maxLength(10000),
                $this->privateAttachmentUploadField(internal: false),
            ])
            ->action(function (array $data): void {
                try {
                    /** @var User $actor */
                    $actor = auth()->user();
                    $target = $this->resolveTargetRef((string) ($data['target_ref'] ?? ''));
                    $files = $this->extractUploadedFiles($data['attachments'] ?? null);
                    app(ClientProgressService::class)->postComment(
                        $target,
                        $actor,
                        (string) ($data['body'] ?? ''),
                        isInternal: false,
                        isRevisionRequest: false,
                        files: $files,
                    );
                    Notification::make()->success()->title(__('client.comment_posted_notice'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function postInternalNoteAction(): Action
    {
        return Action::make('postInternalNote')
            ->label(__('client.add_internal_note'))
            ->icon(Heroicon::OutlinedLockClosed)
            ->color('warning')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('postInternalNote', $this->getRecord()))
            ->modalWidth(Width::Large)
            ->modalIcon(Heroicon::OutlinedLockClosed)
            ->modalIconColor('warning')
            ->modalHeading(__('client.add_internal_note_heading'))
            ->modalDescription(__('client.internal_private_banner_copy'))
            ->modalSubmitActionLabel(__('client.save_internal_note'))
            ->schema(fn (): array => [
                Textarea::make('body')
                    ->label(__('client.internal_note_body'))
                    ->required()
                    ->rows(4)
                    ->maxLength(10000),
                $this->privateAttachmentUploadField(internal: true),
            ])
            ->action(function (array $data): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    $files = $this->extractUploadedFiles($data['attachments'] ?? null);
                    app(ClientProgressService::class)->postComment(
                        $record,
                        $actor,
                        (string) ($data['body'] ?? ''),
                        isInternal: true,
                        isRevisionRequest: false,
                        files: $files,
                    );
                    Notification::make()->success()->title(__('client.internal_note_saved_notice'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function editCommentAction(): Action
    {
        return Action::make('editComment')
            ->label(__('admin.edit'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && (Gate::allows('commentProgress', $this->getRecord()) || Gate::allows('postInternalNote', $this->getRecord())))
            ->modalWidth(Width::Medium)
            ->modalHeading(__('client.edit_comment_heading'))
            ->modalDescription(__('client.edit_comment_window_hint'))
            ->modalSubmitActionLabel(__('admin.save'))
            ->fillForm(function (array $arguments): array {
                /** @var User $actor */
                $actor = auth()->user();
                $comment = $this->findProjectComment((string) ($arguments['comment'] ?? ''));
                if ($comment->is_internal) {
                    abort_unless(Gate::forUser($actor)->allows('postInternalNote', $this->getRecord()), 403);
                } else {
                    abort_unless(Gate::forUser($actor)->allows('commentProgress', $this->getRecord()), 403);
                }
                abort_unless($comment->author_id === $actor->id, 403);

                return ['body' => $comment->body];
            })
            ->schema([
                Textarea::make('body')
                    ->label(__('client.comment_body'))
                    ->required()
                    ->rows(4)
                    ->maxLength(10000),
            ])
            ->action(function (array $data, array $arguments): void {
                try {
                    /** @var User $actor */
                    $actor = auth()->user();
                    $comment = $this->findProjectComment((string) ($arguments['comment'] ?? ''));
                    app(ClientProgressService::class)->editComment($comment, $actor, (string) ($data['body'] ?? ''));
                    Notification::make()->success()->title(__('client.comment_edited_notice'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function resolveCommentAction(): Action
    {
        return Action::make('resolveComment')
            ->label(__('client.mark_resolved'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('updateProgress', $this->getRecord()))
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedCheckCircle)
            ->modalIconColor('success')
            ->modalHeading(__('client.resolve_comment_heading'))
            ->modalDescription(__('client.resolve_comment_desc'))
            ->modalSubmitActionLabel(__('client.mark_resolved'))
            ->action(function (array $arguments): void {
                /** @var User $actor */
                $actor = auth()->user();
                $comment = $this->findProjectComment((string) ($arguments['comment'] ?? ''));
                app(ClientProgressService::class)->resolveComment($comment, $actor);
                Notification::make()->success()->title(__('client.comment_resolved_notice'))->send();
            });
    }

    public function resolveRevisionAction(): Action
    {
        return Action::make('resolveRevision')
            ->label(__('client.resolve_revision_btn'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('updateProgress', $this->getRecord()))
            ->modalWidth(Width::Medium)
            ->modalIcon(Heroicon::OutlinedCheckCircle)
            ->modalIconColor('success')
            ->modalHeading(__('client.resolve_revision_heading'))
            ->modalDescription(__('client.resolve_revision_desc'))
            ->modalSubmitActionLabel(__('client.resolve_revision_btn'))
            ->schema([
                Textarea::make('resolution_note')
                    ->label(__('client.resolution_note_optional'))
                    ->rows(3)
                    ->maxLength(2000),
            ])
            ->action(function (array $data, array $arguments): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    $revision = ClientProjectRevision::query()
                        ->where('client_project_id', $record->id)
                        ->whereKey((string) ($arguments['revision'] ?? ''))
                        ->firstOrFail();

                    app(ClientProgressService::class)->resolveRevision($revision, $actor, $data['resolution_note'] ?? null);
                    Notification::make()->success()->title(__('client.revision_resolved_notice'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    protected function privateAttachmentUploadField(bool $internal): FileUpload
    {
        $maxKb = UploadLimits::effectiveKb();

        return FileUpload::make('attachments')
            ->label($internal ? __('client.internal_attachments') : __('client.attachments'))
            ->multiple()
            ->storeFiles(false)
            ->acceptedFileTypes(ClientAttachmentService::acceptedMimes(true))
            ->maxSize($maxKb)
            ->maxFiles(8)
            ->helperText(__('client.attachments_internal_help', ['max' => Number::fileSize($maxKb * 1024)]));
    }

    /** @return list<UploadedFile> */
    protected function extractUploadedFiles(mixed $raw): array
    {
        return array_values(array_filter(
            Arr::wrap($raw),
            fn (mixed $file): bool => $file instanceof UploadedFile,
        ));
    }

    /** @return array<string, string> */
    protected function commentTargetOptions(): array
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();
        $options = ['project:'.$record->id => __('client.comment_on_project')];

        foreach ($record->progressUpdates()->get(['id', 'title']) as $update) {
            $options['update:'.$update->id] = __('client.comment_on_update', ['title' => $update->title]);
        }
        foreach ($record->milestones()->get(['id', 'title']) as $milestone) {
            $options['milestone:'.$milestone->id] = __('client.comment_on_milestone', ['title' => $milestone->title]);
        }

        return $options;
    }

    protected function resolveTargetRef(string $ref): Model
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();
        [$type, $id] = array_pad(explode(':', $ref, 2), 2, '');

        return match ($type) {
            'update' => ClientProgressUpdate::query()->where('client_project_id', $record->id)->whereKey($id)->firstOrFail(),
            'milestone' => ClientMilestone::query()->where('client_project_id', $record->id)->whereKey($id)->firstOrFail(),
            default => $record,
        };
    }

    protected function findProjectComment(string $id): ClientProgressComment
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return ClientProgressComment::query()
            ->where('client_project_id', $record->id)
            ->whereKey($id)
            ->firstOrFail();
    }
}
