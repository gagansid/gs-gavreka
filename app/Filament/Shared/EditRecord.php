<?php

namespace App\Filament\Shared;

use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Models\Role;
use App\Models\User;
use App\Services\RelationAudit;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

class EditRecord extends \Filament\Resources\Pages\EditRecord
{
    use HasIconBreadcrumbs;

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
