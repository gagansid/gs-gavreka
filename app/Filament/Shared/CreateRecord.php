<?php

namespace App\Filament\Shared;

use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Models\Post;
use App\Models\Project;
use App\Services\RelationAudit;
use Filament\Schemas\Components\Component;

class CreateRecord extends \Filament\Resources\Pages\CreateRecord
{
    use HasIconBreadcrumbs;

    public function getFormContentComponent(): Component
    {
        return parent::getFormContentComponent()->extraAttributes(['class' => 'gv-record-form', 'novalidate' => true]);
    }

    protected function getFormActions(): array
    {
        return [$this->getCancelFormAction(), $this->getCreateFormAction()->label(__('admin.save'))];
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
        if (class_basename($class) === 'Role') {
            $data['guard_name'] = 'web';
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        RelationAudit::record($this->record, []);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
