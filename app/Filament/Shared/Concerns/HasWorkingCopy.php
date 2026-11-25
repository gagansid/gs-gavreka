<?php

namespace App\Filament\Shared\Concerns;

use App\Models\EditorDraft;
use App\Models\Post;
use App\Models\Project;
use App\Models\PublicationStatus;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

trait HasWorkingCopy
{
    #[Locked]
    public bool $workingCopyPending = false;

    #[Locked]
    public string $workingCopyOriginalHash = '';

    private function workingText(): array
    {
        return array_values(array_map(fn ($row) => array_intersect_key($row, array_flip(['locale', 'title', 'slug', 'body', 'excerpt', 'seo_title', 'seo_description'])), array_filter($this->data['translations'] ?? [], 'is_array')));
    }

    protected function supportsWorkingCopy(): bool
    {
        return in_array(static::getResource()::getModel(), [Post::class, Project::class], true);
    }

    private function workingCopyQuery()
    {
        abort_unless($this->supportsWorkingCopy() && auth()->user()?->is_active && auth()->user()->can('dashboard.access'), 403);
        $record = $this->getRecord()?->fresh();
        abort_if($this->getRecord() && (! $record || $record->trashed()), 403);
        abort_unless($record ? static::getResource()::canEdit($record) : static::getResource()::canCreate(), 403);

        return EditorDraft::where(['user_id' => auth()->id(), 'content_type' => static::getResource()::getModel() === Post::class ? 'post' : 'project', 'record_key' => $record?->id ?? 'new']);
    }

    protected function initializeWorkingCopy(): void
    {
        if ($this->supportsWorkingCopy()) {
            $this->workingCopyPending = $this->workingCopyQuery()->exists();
            $this->workingCopyOriginalHash = hash('sha256', json_encode($this->workingText()));
        }
    }

    #[Exposed]
    public function saveWorkingCopy(): bool
    {
        if (! $this->supportsWorkingCopy() || $this->workingCopyPending) {
            return false;
        }
        $this->workingCopyQuery();
        $rows = [];
        foreach (($this->data['translations'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $safe = array_intersect_key($row, array_flip(['locale', 'title', 'slug', 'body', 'excerpt', 'seo_title', 'seo_description']));
            foreach ($safe as $value) {
                if ($value !== null && ! is_string($value)) {
                    return false;
                }
            }
            $rows[] = $safe;
        }
        if (! $rows || ! collect($rows)->contains(fn ($r) => filled($r['title'] ?? null) || filled($r['body'] ?? null))) {
            return false;
        }
        $payload = ['translations' => $rows];
        if (hash_equals($this->workingCopyOriginalHash, hash('sha256', json_encode($rows)))) {
            return false;
        }
        if (strlen(json_encode($payload)) > 2000000) {
            return false;
        }
        $record = $this->getRecord();
        EditorDraft::updateOrCreate(['user_id' => auth()->id(), 'content_type' => static::getResource()::getModel() === Post::class ? 'post' : 'project', 'record_key' => $record?->id ?? 'new'],
            ['payload' => $payload, 'baseline' => $this->editorFingerprint ?? '']);

        return true;
    }

    protected function clearWorkingCopy(): void
    {
        if ($this->supportsWorkingCopy()) {
            $this->workingCopyQuery()->delete();
        }
    }

    protected function workingCopyActions(): array
    {
        if (! $this->supportsWorkingCopy()) {
            return [];
        }

        return [
            Action::make('saveWorkingCopy')->label(__('editor.save_copy'))->icon('heroicon-o-document-arrow-down')->color('gray')
                ->disabled(fn () => $this->workingCopyPending)->action(function () {
                    $saved = $this->saveWorkingCopy();
                    Notification::make()->title(__($saved ? 'editor.copy_saved' : 'editor.copy_not_saved'))->status($saved ? 'success' : 'info')->send();
                }),
            Action::make('recoverWorkingCopy')->label(__('editor.recover_copy'))->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
                ->visible(fn () => $this->workingCopyPending)->requiresConfirmation()->modalDescription(__('editor.copy_help'))
                ->modalSubmitAction(fn (Action $action) => $action->icon(Heroicon::OutlinedArrowUturnLeft))->action(function () {
                    $draft = $this->workingCopyQuery()->firstOrFail();
                    if ($this->getRecord() && ! hash_equals($draft->baseline, $this->editorFingerprint)) {
                        throw ValidationException::withMessages(['data.translations' => __('editor.copy_conflict')]);
                    }
                    $rows = $this->data['translations'] ?? [];
                    foreach ($draft->payload['translations'] as $saved) {
                        $key = collect($rows)->search(fn ($r) => ($r['locale'] ?? null) === ($saved['locale'] ?? null));
                        $key = $key === false ? (string) Str::uuid() : $key;
                        $rows[$key] = array_replace($rows[$key] ?? ['publication_status_id' => PublicationStatus::where('code', 'draft')->value('id')], $saved);
                    }
                    $this->data['translations'] = $rows;
                    $this->workingCopyPending = false;
                    Notification::make()->title(__('editor.copy_recovered'))->success()->send();
                }),
            Action::make('inspectWorkingCopy')->label(__('editor.inspect_copy'))->icon(Heroicon::OutlinedEye)->color('gray')->visible(fn () => $this->workingCopyPending)
                ->modalContent(fn () => view('filament.editor-copy', ['copy' => $this->workingCopyQuery()->firstOrFail()->payload]))->modalSubmitAction(false),
            Action::make('discardWorkingCopy')->label(__('editor.discard_copy'))->icon(Heroicon::OutlinedTrash)->color('gray')->visible(fn () => $this->workingCopyPending)
                ->requiresConfirmation()->modalSubmitAction(fn (Action $action) => $action->color('danger')->icon(Heroicon::OutlinedTrash))->action(function () {
                    $this->clearWorkingCopy();
                    $this->workingCopyPending = false;
                }),
        ];
    }
}
