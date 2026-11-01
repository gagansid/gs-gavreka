<?php

namespace App\Filament\Shared;

use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Models\Role;
use App\Models\User;
use App\Services\RelationAudit;
use Filament\Actions\DeleteAction;
use Filament\Schemas\Components\Component;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

class EditRecord extends \Filament\Resources\Pages\EditRecord
{
    use HasIconBreadcrumbs;

    public function getFormContentComponent(): Component
    {
        return parent::getFormContentComponent()->extraAttributes(['class' => 'gv-record-form', 'novalidate' => true]);
    }

    public function getTitle(): string
    {
        return __('admin.edit_title', ['label' => AdminDefaults::singular(static::getResource()::getModel())]);
    }

    public function getBreadcrumb(): string
    {
        return __('admin.edit');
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

        return $data;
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

        if ($this->record instanceof Role) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
