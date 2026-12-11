<?php

namespace App\Filament\Shared\Actions;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/**
 * Reusable Filament table/header action for records using App\Models\Concerns\HasStatusWorkflow.
 *
 * Automatically filters available target statuses by the current user's permissions and
 * Maker-Checker rules, enforces required approval/rejection notes, and follows Gavreka UI standards.
 */
final class WorkflowTransitionAction
{
    public static function make(string $name = 'transitionStatus', bool $iconButton = false): Action
    {
        $canTransition = static function (?Model $record = null): bool {
            if (! $record instanceof Model) {
                return false;
            }
            if (method_exists($record, 'trashed') && $record->trashed()) {
                return false;
            }
            if (! method_exists($record, 'availableWorkflowTargets')) {
                return false;
            }
            $actor = auth()->user();

            return $actor instanceof User && $record->availableWorkflowTargets($actor)->isNotEmpty();
        };

        $action = Action::make($name)
            ->label(__('workflow.change_status'))
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('primary')
            ->modalWidth(Width::Medium)
            ->modalIcon(Heroicon::OutlinedArrowsRightLeft)
            ->modalHeading(__('workflow.change_status_heading'))
            ->modalDescription(__('workflow.change_status_desc'))
            ->modalSubmitActionLabel(__('admin.save'))
            ->visible($canTransition)
            ->authorize($canTransition)
            ->schema(static function (?Model $record = null): array {
                /** @var User|null $actor */
                $actor = auth()->user();
                $targets = ($record instanceof Model && method_exists($record, 'availableWorkflowTargets'))
                    ? $record->availableWorkflowTargets($actor)
                    : collect();

                $options = $targets->mapWithKeys(static function (Model $status): array {
                    $code = (string) $status->getAttribute('code');
                    $label = $status->getAttribute('label')
                        ?? $status->getAttribute('name')
                        ?? $code;
                    if (is_array($label)) {
                        $label = $label[app()->getLocale()] ?? reset($label) ?: $code;
                    }

                    return [$code => (string) $label];
                })->all();

                return [
                    Select::make('to_code')
                        ->label(__('admin.to_status'))
                        ->options($options)
                        ->native(false)
                        ->required()
                        ->live()
                        ->default(array_key_first($options)),
                    Textarea::make('note')
                        ->label(__('workflow.transition_note'))
                        ->placeholder(__('workflow.transition_note_placeholder'))
                        ->rows(3)
                        ->maxLength(2000)
                        ->required(static function (Get $get) use ($record): bool {
                            $selected = (string) ($get('to_code') ?? '');

                            return $selected !== ''
                                && method_exists($record, 'statusTargetRequiresNote')
                                && $record->statusTargetRequiresNote($selected);
                        }),
                ];
            })
            ->action(static function (Model $record, array $data): void {
                /** @var User|null $actor */
                $actor = auth()->user();
                $targetCode = (string) ($data['to_code'] ?? '');
                $note = isset($data['note']) ? (string) $data['note'] : null;

                $updated = $record->transitionStatusTo($targetCode, $actor, $note);
                $statusModel = $updated->workflowStatus ?? null;
                $statusLabel = $statusModel?->getAttribute('label')
                    ?? $statusModel?->getAttribute('name')
                    ?? $targetCode;
                if (is_array($statusLabel)) {
                    $statusLabel = $statusLabel[app()->getLocale()] ?? reset($statusLabel) ?: $targetCode;
                }

                Notification::make()
                    ->success()
                    ->title(__('workflow.transition_succeeded', ['status' => (string) $statusLabel]))
                    ->send();
            });

        if ($iconButton) {
            $action->iconButton()->tooltip(__('workflow.change_status'));
        }

        return $action;
    }
}
