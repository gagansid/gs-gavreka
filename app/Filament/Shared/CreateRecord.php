<?php

namespace App\Filament\Shared;

use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Filament\Shared\Concerns\HasWorkingCopy;
use App\Models\EditorDraft;
use App\Models\Post;
use App\Models\Project;
use App\Services\MediaLibrary;
use App\Services\RelationAudit;
use Filament\Actions\Action;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

class CreateRecord extends \Filament\Resources\Pages\CreateRecord
{
    use HasIconBreadcrumbs;
    use HasWorkingCopy;

    protected ?bool $hasUnsavedDataChangesAlert = true;

    public function getFormContentComponent(): Component
    {
        return parent::getFormContentComponent()->extraAttributes(array_merge(['class' => 'gv-record-form', 'novalidate' => true], $this->supportsWorkingCopy() ? ['wire:poll.30s' => 'saveWorkingCopy'] : []));
    }

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return __('admin.create_title', ['label' => AdminDefaults::singular(static::getResource()::getModel())]);
    }

    public function getBreadcrumb(): string
    {
        return __('ui.add');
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

    protected function getFormActions(): array
    {
        return [
            $this->getCancelFormAction()->label(__('admin.cancel'))->icon(Heroicon::OutlinedXMark),
            $this->getCreateFormAction()->label(__('admin.save'))->icon(Heroicon::OutlinedCheck),
        ];
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $class = static::getResource()::getModel();
        if (in_array(class_basename($class), ['Post', 'Project']) && ! auth()->user()->can('users.update')) {
            $data['author_id'] = auth()->id();
        }
        if (class_basename($class) === 'Media') {
            $data['owner_id'] = auth()->id();
        }
        foreach (['post_id', 'project_id'] as $key) {
            if (isset($data[$key])) {
                $model = $key === 'post_id' ? Post::class : Project::class;
                abort_unless(auth()->user()->can('view', $model::findOrFail($data[$key])), 403);
            }
        }
        if (in_array(class_basename($class), ['Post', 'Project'], true)) {
            $data = MediaLibrary::apply($data);
        }
        if (class_basename($class) === 'Role') {
            $data['guard_name'] = 'web';
        }

        return $data;
    }

    protected function afterFill(): void
    {
        $this->initializeWorkingCopy();
    }

    protected function getHeaderActions(): array
    {
        return $this->workingCopyActions();
    }

    protected function afterCreate(): void
    {
        RelationAudit::record($this->record, []);
        if ($this->supportsWorkingCopy()) {
            EditorDraft::where('user_id', auth()->id())->where('content_type', $this->record instanceof Post ? 'post' : 'project')->where('record_key', 'new')->delete();
        }
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
