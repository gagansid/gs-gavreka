<?php

namespace App\Filament\Shared;

use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Filament\Shared\Concerns\HasWorkingCopy;
use App\Models\ContactMessage;
use App\Models\ContentRevision;
use App\Models\Page;
use App\Models\Post;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Services\ContactReplies;
use App\Services\ContentHistory;
use App\Services\MailSenderResolver;
use App\Services\MediaLibrary;
use App\Services\RelationAudit;
use App\Services\SiteSettings;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Support\Facades\FilamentView;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Spatie\Permission\PermissionRegistrar;

class EditRecord extends \Filament\Resources\Pages\EditRecord
{
    use HasIconBreadcrumbs;
    use HasWorkingCopy;

    protected ?bool $hasUnsavedDataChangesAlert = true;

    public function getFormContentComponent(): Component
    {
        return parent::getFormContentComponent()->extraAttributes(array_merge(['class' => 'gv-record-form', 'novalidate' => true], $this->supportsWorkingCopy() ? ['wire:poll.30s' => 'saveWorkingCopy'] : []));
    }

    public function getTitle(): string
    {
        return __('admin.edit_title', ['label' => AdminDefaults::singular(static::getResource()::getModel())]);
    }

    public function getBreadcrumb(): string
    {
        return __('admin.edit');
    }

    protected function getCancelFormAction(): Action
    {
        $fallback = static::getResource()::getUrl('index');
        $previous = is_string($this->previousUrl) ? trim($this->previousUrl) : '';
        $url = ($previous !== '' && Str::startsWith($previous, [url('/'), '/'])) ? $previous : $fallback;

        return Action::make('cancel')
            ->label(__('admin.cancel'))
            ->url($url)
            ->color('gray');
    }

    /** Footer: destructive action on the start edge, Batal · Simpan on the end edge. */
    protected function getFormActions(): array
    {
        $resource = static::getResource();

        return [
            DeleteAction::make()->color('danger')->outlined()
                ->visible(fn () => ! $this->getRecord()->trashed() && $resource::canDelete($this->getRecord()))
                ->authorize(fn () => $resource::canDelete($this->getRecord()))
                ->record(fn () => $this->getRecord())
                ->successRedirectUrl($resource::getUrl('index'))
                ->extraAttributes(['class' => 'gv-action-start']),
            $this->getCancelFormAction()->label(__('admin.cancel')),
            $this->getSaveFormAction()->label(__('admin.save')),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        unset($data['post_id'],$data['project_id']);
        if (! auth()->user()->can('users.update')) {
            unset($data['author_id']);
        }
        if ($this->record instanceof User && $this->record->id === auth()->id()) {
            $data['is_active'] = true;
        }
        if ($this->record instanceof Post || $this->record instanceof Project) {
            $data = MediaLibrary::apply($data);
        }

        return $data;
    }

    #[Locked]
    public string $editorFingerprint = '';

    protected function afterFill(): void
    {
        $this->editorFingerprint = $this->fingerprint();
        $this->initializeWorkingCopy();
    }

    private function fingerprint(): string
    {
        $record = $this->getRecord()->fresh();
        if (! $record) {
            return '';
        }
        $data = $record->getAttributes();
        if ($record instanceof Post || $record instanceof Project) {
            unset($data['view_count']);
            $data['translations'] = $record->translations()->orderBy('id')->get()->map(fn ($translation) => $translation->getAttributes())->all();
            $data['tags'] = $record->tags()->orderBy('tags.id')->pluck('tags.id')->all();
            if ($record instanceof Project) {
                $data['members'] = $record->members()->orderBy('users.id')->pluck('users.id')->all();
            }
        }

        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    protected function beforeValidate(): void
    {
        if (! ($this->getRecord() instanceof Post || $this->getRecord() instanceof Project)) {
            return;
        }
        // Lock before the relationship repeater writes any translations.
        $this->getRecord()->newQuery()->whereKey($this->getRecord()->getKey())->lockForUpdate()->firstOrFail();
        if (! hash_equals($this->editorFingerprint, $this->fingerprint())) {
            throw ValidationException::withMessages(['data.translations' => __('editor.conflict')]);
        }
    }

    protected array $oldRelations = [];

    protected function beforeSave(): void
    {
        $this->oldRelations = RelationAudit::snapshot($this->record);
    }

    protected function afterSave(): void
    {
        if ($this->record instanceof User && ! User::role('Owner')->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['data.roles' => __('workflow.owner_required')]);
        }
        RelationAudit::record($this->record, $this->oldRelations);
        $this->clearWorkingCopy();
        $this->editorFingerprint = $this->fingerprint();

        if ($this->record instanceof Role) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    protected function getHeaderActions(): array
    {
        $actions = $this->workingCopyActions();
        if ($this->getRecord() instanceof ContactMessage) {
            $actions[] = Action::make('reply')->label(__('editor.reply'))->icon(Heroicon::OutlinedPaperAirplane)
                ->visible(fn () => auth()->user()->can('messages.reply'))
                ->disabled(fn () => ! ContactReplies::available())->tooltip(fn () => ContactReplies::available() ? null : __('editor.reply_unavailable'))
                ->modalDescription(fn () => __('editor.reply_help', ['email' => $this->getRecord()->email]))
                ->modalSubmitAction(fn (Action $action) => $action->icon(Heroicon::OutlinedPaperAirplane))
                ->modalSubmitActionLabel(__('editor.reply_send'))
                ->fillForm(fn () => [
                    'mail_sender' => 'default',
                    'subject' => Str::limit('Re: '.$this->getRecord()->subject, 200, ''),
                ])
                ->schema([
                    Select::make('mail_sender')
                        ->label(__('fields.mail_sender'))
                        ->options(fn (): array => app(MailSenderResolver::class)->selectOptions('contact_reply'))
                        ->default('default')
                        ->searchable()
                        ->selectablePlaceholder(false)
                        ->disabled(fn (): bool => app(MailSenderResolver::class)->isLockedFor('contact_reply'))
                        ->helperText(fn (): string => app(MailSenderResolver::class)->isLockedFor('contact_reply')
                            ? __('mail_senders.helpers.locked_by_routing')
                            : __('mail_senders.helpers.select_sender')),
                    TextInput::make('subject')->label(__('admin.subject'))->required()->maxLength(200),
                    Textarea::make('body')->label(__('admin.message'))->required()->minLength(2)->maxLength(10000)->rows(8),
                ])
                ->action(function (array $data) {
                    $senderKey = is_string($data['mail_sender'] ?? null) && trim($data['mail_sender']) !== ''
                        ? trim($data['mail_sender'])
                        : null;
                    $reply = ContactReplies::send($this->getRecord(), $data['subject'], $data['body'], $senderKey);
                    if ($reply->delivered) {
                        Notification::make()->title(__('editor.reply_sent'))->success()->send();
                    } elseif (config('queue.default') !== 'sync' && (bool) app(SiteSettings::class)->get('queue_async_mail', true)) {
                        Notification::make()->title(__('editor.reply_queued'))->info()->send();
                    } else {
                        Notification::make()->title(__('editor.reply_failed'))->danger()->persistent()->send();
                    }
                });
        }
        if ($this->getRecord() instanceof Page) {
            foreach ($this->getRecord()->translations as $translation) {
                $actions[] = Action::make('preview_'.$translation->locale)
                    ->label(__('editor.preview').' '.strtoupper($translation->locale))->icon('heroicon-o-eye')->color('gray')
                    ->url(route('editor.preview', [$translation->locale, 'pages', $translation->id]))->openUrlInNewTab();
            }
        }
        if (! $this->supportsWorkingCopy()) {
            return $actions;
        }
        foreach ($this->getRecord()->translations as $translation) {
            $actions[] = Action::make('preview_'.$translation->locale)
                ->label(__('editor.preview').' '.strtoupper($translation->locale))->icon('heroicon-o-eye')->color('gray')
                ->url(route('editor.preview', [$translation->locale, $this->record instanceof Post ? 'blog' : 'projects', $translation->id]))->openUrlInNewTab();
        }
        $actions[] = Action::make('restoreRevision')->label(__('editor.versions'))->icon(Heroicon::OutlinedClock)->color('gray')
            ->modalDescription(__('editor.restore_help'))
            ->modalSubmitAction(fn (Action $action) => $action->icon(Heroicon::OutlinedArrowUturnLeft))
            ->modalSubmitActionLabel(__('editor.restore'))
            ->schema([Select::make('revision_id')->label(__('editor.version'))->required()->live()->native()->options(function () {
                abort_unless(auth()->user()?->is_active && auth()->user()->can('dashboard.access'), 403);
                Gate::authorize('view', $this->record->fresh());

                return ContentRevision::where('content_type', $this->record instanceof Post ? 'post' : 'project')
                    ->whereIn('translation_id', $this->record->translations()->pluck('id'))->with('actor')->latest('created_at')->orderByDesc('id')->get()
                    ->mapWithKeys(fn ($r) => [$r->id => strtoupper($r->locale).' · '.$r->created_at->timezone(app(SiteSettings::class)->get('timezone', 'Asia/Jakarta'))->format('d M Y H:i:s').' · '.($r->actor?->name ?? __('editor.system')).' · '.($r->snapshot['title'] ?? '')]);
            }), View::make('filament.revision-preview')->viewData(function (Get $get) {
                Gate::authorize('view', $this->record->fresh());

                return ['revision' => ContentRevision::where('content_type', $this->record instanceof Post ? 'post' : 'project')->whereIn('translation_id', $this->record->translations()->pluck('id'))->find($get('revision_id'))];
            })])->action(function (array $data) {
                DB::transaction(function () use ($data) {
                    $this->beforeValidate();
                    ContentHistory::restore($this->record, $data['revision_id']);
                });
                Notification::make()->title(__('editor.restored'))->success()->send();
                $url = static::getResource()::getUrl('edit', ['record' => $this->record]);
                $this->redirect($url, navigate: FilamentView::hasSpaMode($url));
            });

        $actions[] = Action::make('slugAliases')->label(__('editor.slug_aliases'))->icon(Heroicon::OutlinedLink)->color('gray')
            ->visible(fn () => auth()->user()->can('publication.publish') && ContentHistory::aliases($this->record)->isNotEmpty())
            ->modalDescription(__('editor.slug_aliases_help'))
            ->modalSubmitAction(fn (Action $action) => $action->color('danger')->icon(Heroicon::OutlinedTrash))
            ->modalSubmitActionLabel(__('editor.release_aliases'))
            ->schema([CheckboxList::make('aliases')->label(__('editor.slug_aliases'))->required()->options(fn () => ContentHistory::aliases($this->record)
                ->mapWithKeys(fn ($alias) => [$alias->id => strtoupper($alias->locale).' · /'.$alias->slug.' → /'.$alias->target.' · '
                    .Carbon::parse($alias->created_at)->timezone(app(SiteSettings::class)->get('timezone', 'Asia/Jakarta'))->format('d M Y H:i')]))])
            ->action(function (array $data) {
                $count = ContentHistory::releaseAliases($this->record, $data['aliases'] ?? []);
                Notification::make()->title(__('editor.aliases_released', ['count' => $count]))->success()->send();
            });

        return $actions;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
