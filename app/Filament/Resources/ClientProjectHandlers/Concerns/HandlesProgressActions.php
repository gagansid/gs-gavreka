<?php

namespace App\Filament\Resources\ClientProjectHandlers\Concerns;

use App\Models\ClientChecklistItem;
use App\Models\ClientMilestone;
use App\Models\ClientMilestoneStatus;
use App\Models\ClientProgressUpdate;
use App\Models\ClientProject;
use App\Models\User;
use App\Services\ClientProgressService;
use App\Services\SiteSettings;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Milestones, checklists (including quick add/toggle), and progress update modal actions.
 */
trait HandlesProgressActions
{
    public function addQuickChecklistItem(): void
    {
        $title = trim($this->quickChecklistTitle);
        if ($title === '') {
            $this->addError('quickChecklistTitle', __('validation.required', ['attribute' => __('client.checklist_title')]));

            return;
        }

        $this->resetErrorBag('quickChecklistTitle');

        /** @var ClientProject $record */
        $record = $this->getRecord();
        /** @var User $actor */
        $actor = auth()->user();

        try {
            app(ClientProgressService::class)->createChecklistItem($record, $actor, [
                'title' => $title,
                'client_milestone_id' => $this->quickChecklistMilestoneId ?: null,
            ]);
            $this->quickChecklistTitle = '';
            Notification::make()->success()->title(__('client.checklist_added_notice'))->send();
        } catch (ValidationException $e) {
            $this->addError('quickChecklistTitle', collect($e->errors())->flatten()->first() ?: __('admin.saved'));
        }
    }

    public function toggleChecklistItem(string $itemId): void
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();
        /** @var User $actor */
        $actor = auth()->user();

        $item = ClientChecklistItem::query()
            ->where('client_project_id', $record->id)
            ->whereKey($itemId)
            ->firstOrFail();

        app(ClientProgressService::class)->toggleChecklistCompletion($item, $actor, ! $item->is_completed);
        Notification::make()
            ->success()
            ->title($item->is_completed ? __('client.checklist_reopened_notice') : __('client.checklist_completed_notice'))
            ->send();
    }

    public function createMilestoneAction(): Action
    {
        return Action::make('createMilestone')
            ->label(__('client.add_milestone'))
            ->icon(Heroicon::OutlinedFlag)
            ->color('primary')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('createProgress', $this->getRecord()))
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalIcon(Heroicon::OutlinedFlag)
            ->modalHeading(__('client.add_milestone_heading'))
            ->modalDescription(__('client.add_milestone_desc'))
            ->modalSubmitActionLabel(__('admin.save'))
            ->schema(fn (): array => $this->milestoneFormSchema())
            ->action(function (array $data): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    app(ClientProgressService::class)->createMilestone($record, $actor, $data);
                    Notification::make()->success()->title(__('client.milestone_saved_notice'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function editMilestoneAction(): Action
    {
        return Action::make('editMilestone')
            ->label(__('admin.edit'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('updateProgress', $this->getRecord()))
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalHeading(__('client.edit_milestone_heading'))
            ->modalSubmitActionLabel(__('admin.save'))
            ->fillForm(function (array $arguments): array {
                abort_unless(Gate::allows('updateProgress', $this->getRecord()), 403);
                $milestone = $this->findProjectMilestone((string) ($arguments['milestone'] ?? ''));

                return [
                    'title' => $milestone->title,
                    'description' => $milestone->description,
                    'milestone_status_id' => $milestone->milestone_status_id,
                    'assignee_id' => $milestone->assignee_id,
                    'weight_percent' => $milestone->weight_percent,
                    'due_date' => $milestone->due_date?->format('Y-m-d'),
                    'sort_order' => $milestone->sort_order,
                ];
            })
            ->schema(fn (): array => $this->milestoneFormSchema())
            ->action(function (array $data, array $arguments): void {
                try {
                    /** @var User $actor */
                    $actor = auth()->user();
                    $milestone = $this->findProjectMilestone((string) ($arguments['milestone'] ?? ''));
                    app(ClientProgressService::class)->updateMilestone($milestone, $actor, $data);
                    Notification::make()->success()->title(__('admin.saved'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function deleteMilestoneAction(): Action
    {
        return Action::make('deleteMilestone')
            ->label(__('admin.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('deleteProgress', $this->getRecord()))
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedTrash)
            ->modalIconColor('danger')
            ->modalHeading(__('client.delete_milestone_heading'))
            ->modalDescription(__('client.delete_milestone_desc'))
            ->modalSubmitAction(fn (Action $action) => $action->color('danger')->icon(Heroicon::OutlinedTrash))
            ->action(function (array $arguments): void {
                /** @var User $actor */
                $actor = auth()->user();
                $milestone = $this->findProjectMilestone((string) ($arguments['milestone'] ?? ''));
                app(ClientProgressService::class)->deleteMilestone($milestone, $actor);
                Notification::make()->success()->title(__('client.milestone_deleted_notice'))->send();
            });
    }

    public function createChecklistItemAction(): Action
    {
        return Action::make('createChecklistItem')
            ->label(__('client.add_checklist_item'))
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->color('primary')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('createProgress', $this->getRecord()))
            ->modalWidth(Width::TwoExtraLarge)
            ->modalIcon(Heroicon::OutlinedClipboardDocumentCheck)
            ->modalHeading(__('client.add_checklist_item_heading'))
            ->modalSubmitActionLabel(__('admin.save'))
            ->fillForm(fn (array $arguments): array => [
                'client_milestone_id' => $arguments['milestone'] ?? null,
            ])
            ->schema(fn (): array => $this->checklistFormSchema())
            ->action(function (array $data): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    app(ClientProgressService::class)->createChecklistItem($record, $actor, $data);
                    Notification::make()->success()->title(__('client.checklist_added_notice'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function editChecklistItemAction(): Action
    {
        return Action::make('editChecklistItem')
            ->label(__('admin.edit'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('updateProgress', $this->getRecord()))
            ->modalWidth(Width::TwoExtraLarge)
            ->modalHeading(__('client.edit_checklist_item_heading'))
            ->modalSubmitActionLabel(__('admin.save'))
            ->fillForm(function (array $arguments): array {
                abort_unless(Gate::allows('updateProgress', $this->getRecord()), 403);
                $item = $this->findProjectChecklistItem((string) ($arguments['item'] ?? ''));

                return [
                    'title' => $item->title,
                    'description' => $item->description,
                    'client_milestone_id' => $item->client_milestone_id,
                    'assignee_id' => $item->assignee_id,
                    'sort_order' => $item->sort_order,
                ];
            })
            ->schema(fn (): array => $this->checklistFormSchema())
            ->action(function (array $data, array $arguments): void {
                try {
                    /** @var User $actor */
                    $actor = auth()->user();
                    $item = $this->findProjectChecklistItem((string) ($arguments['item'] ?? ''));
                    app(ClientProgressService::class)->updateChecklistItem($item, $actor, $data);
                    Notification::make()->success()->title(__('admin.saved'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function deleteChecklistItemAction(): Action
    {
        return Action::make('deleteChecklistItem')
            ->label(__('admin.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('deleteProgress', $this->getRecord()))
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedTrash)
            ->modalIconColor('danger')
            ->modalHeading(__('client.delete_checklist_item_heading'))
            ->modalDescription(__('client.delete_checklist_item_desc'))
            ->modalSubmitAction(fn (Action $action) => $action->color('danger')->icon(Heroicon::OutlinedTrash))
            ->action(function (array $arguments): void {
                /** @var User $actor */
                $actor = auth()->user();
                $item = $this->findProjectChecklistItem((string) ($arguments['item'] ?? ''));
                app(ClientProgressService::class)->deleteChecklistItem($item, $actor);
                Notification::make()->success()->title(__('client.checklist_deleted_notice'))->send();
            });
    }

    public function createProgressUpdateAction(): Action
    {
        return Action::make('createProgressUpdate')
            ->label(__('client.post_progress_update'))
            ->icon(Heroicon::OutlinedNewspaper)
            ->color('primary')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('createProgress', $this->getRecord()))
            ->modalWidth(Width::TwoExtraLarge)
            ->modalIcon(Heroicon::OutlinedNewspaper)
            ->modalHeading(__('client.post_progress_update_heading'))
            ->modalDescription(__('client.post_progress_update_desc'))
            ->modalSubmitActionLabel(__('client.publish_progress_update'))
            ->schema(fn (): array => [
                TextInput::make('title')
                    ->label(__('client.progress_update_title'))
                    ->required()
                    ->maxLength(255),
                Select::make('client_milestone_id')
                    ->label(__('client.milestone'))
                    ->placeholder(__('client.optional_placeholder'))
                    ->options(fn (): array => $this->milestoneOptions())
                    ->searchable(),
                MarkdownEditor::make('body_markdown')
                    ->label(__('client.progress_update_body'))
                    ->required()
                    ->fileAttachments(false)
                    ->disableToolbarButtons(['attachFiles'])
                    ->helperText(__('client.scope_markdown_help')),
                TextInput::make('preview_url')
                    ->label(__('client.preview_url'))
                    ->placeholder('https://staging.example.com')
                    ->maxLength(500)
                    ->prefixIcon(Heroicon::OutlinedGlobeAlt)
                    ->helperText(__('client.preview_url_help'))
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                        if (filled($value) && ! ClientProgressUpdate::isSafePreviewUrl((string) $value)) {
                            $fail(__('client.preview_url_invalid'));
                        }
                    }),
                Toggle::make('requires_buyer_check')
                    ->label(__('client.requires_buyer_check_label'))
                    ->helperText(__('client.requires_buyer_check_help'))
                    ->default(false),
                $this->privateAttachmentUploadField(internal: false),
            ])
            ->action(function (array $data): void {
                try {
                    /** @var ClientProject $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();
                    $files = $this->extractUploadedFiles($data['attachments'] ?? null);
                    app(ClientProgressService::class)->createProgressUpdate($record, $actor, $data, $files);
                    Notification::make()->success()->title(__('client.progress_update_posted_notice'))->send();
                } catch (ValidationException $e) {
                    $this->rethrowMappedModalValidation($e);
                }
            });
    }

    public function deleteProgressUpdateAction(): Action
    {
        return Action::make('deleteProgressUpdate')
            ->label(__('admin.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (): bool => ! $this->getRecord()->trashed() && Gate::allows('deleteProgress', $this->getRecord()))
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedTrash)
            ->modalIconColor('danger')
            ->modalHeading(__('client.delete_progress_update_heading'))
            ->modalDescription(__('client.delete_progress_update_desc'))
            ->modalSubmitAction(fn (Action $action) => $action->color('danger')->icon(Heroicon::OutlinedTrash))
            ->action(function (array $arguments): void {
                /** @var ClientProject $record */
                $record = $this->getRecord();
                /** @var User $actor */
                $actor = auth()->user();
                $update = ClientProgressUpdate::query()
                    ->where('client_project_id', $record->id)
                    ->whereKey((string) ($arguments['update'] ?? ''))
                    ->firstOrFail();

                app(ClientProgressService::class)->deleteProgressUpdate($update, $actor);
                Notification::make()->success()->title(__('client.progress_update_deleted_notice'))->send();
            });
    }

    /** @return array<int, Component> */
    protected function milestoneFormSchema(): array
    {
        $dateFormat = (string) app(SiteSettings::class)->get('date_format', 'd M Y');

        return [
            Grid::make(['default' => 1, 'md' => 2])->schema([
                TextInput::make('title')
                    ->label(__('client.milestone_title'))
                    ->required()
                    ->maxLength(255),
                Select::make('milestone_status_id')
                    ->label(__('admin.status'))
                    ->options(fn (): array => ClientMilestoneStatus::query()->where('is_active', true)->orderBy('sort_order')->get()->pluck('label', 'id')->all())
                    ->default(fn (): ?string => ClientMilestoneStatus::query()->where('code', 'pending')->value('id'))
                    ->required(),
                Select::make('assignee_id')
                    ->label(__('client.assignee_label'))
                    ->placeholder(__('client.optional_placeholder'))
                    ->options(fn (): array => $this->projectAssigneeOptions())
                    ->searchable(),
                DatePicker::make('due_date')
                    ->label(__('client.due_date'))
                    ->displayFormat($dateFormat),
                TextInput::make('weight_percent')
                    ->label(__('client.weight_percent'))
                    ->integer()
                    ->minValue(0)
                    ->maxValue(100)
                    ->suffix('%')
                    ->helperText(__('client.weight_percent_help')),
                TextInput::make('sort_order')
                    ->label(__('admin.sort_order'))
                    ->integer()
                    ->minValue(0)
                    ->default(0),
                Textarea::make('description')
                    ->label(__('admin.description'))
                    ->rows(2)
                    ->maxLength(5000)
                    ->columnSpanFull(),
            ]),
        ];
    }

    /** @return array<int, Component> */
    protected function checklistFormSchema(): array
    {
        return [
            Grid::make(['default' => 1, 'md' => 2])->schema([
                TextInput::make('title')
                    ->label(__('client.checklist_title'))
                    ->required()
                    ->maxLength(255),
                Select::make('client_milestone_id')
                    ->label(__('client.milestone'))
                    ->placeholder(__('client.checklist_no_milestone'))
                    ->options(fn (): array => $this->milestoneOptions())
                    ->searchable(),
                Select::make('assignee_id')
                    ->label(__('client.assignee_label'))
                    ->placeholder(__('client.optional_placeholder'))
                    ->options(fn (): array => $this->projectAssigneeOptions())
                    ->searchable(),
                TextInput::make('sort_order')
                    ->label(__('admin.sort_order'))
                    ->integer()
                    ->minValue(0)
                    ->default(0),
                Textarea::make('description')
                    ->label(__('admin.description'))
                    ->rows(2)
                    ->maxLength(2000)
                    ->columnSpanFull(),
            ]),
        ];
    }

    protected function findProjectMilestone(string $id): ClientMilestone
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return ClientMilestone::query()
            ->where('client_project_id', $record->id)
            ->whereKey($id)
            ->firstOrFail();
    }

    protected function findProjectChecklistItem(string $id): ClientChecklistItem
    {
        /** @var ClientProject $record */
        $record = $this->getRecord();

        return ClientChecklistItem::query()
            ->where('client_project_id', $record->id)
            ->whereKey($id)
            ->firstOrFail();
    }
}
