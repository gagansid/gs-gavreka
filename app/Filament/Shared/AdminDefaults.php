<?php

declare(strict_types=1);

namespace App\Filament\Shared;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\BasePage;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Tabs;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Enums\FiltersResetActionPosition;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Admin-wide component defaults (docs/ADMIN-UI-STANDARD.md). New resources inherit these
 * automatically; per-module code only adds columns, filters and fields.
 */
final class AdminDefaults
{
    public const PAGE_OPTIONS = [5, 10, 25, 50, 100];

    /** Default start-edge icon per action name (form, modal, page header and table actions). */
    public const ACTION_ICONS = [
        'create' => Heroicon::OutlinedPlus, 'save' => Heroicon::OutlinedCheck, 'submit' => Heroicon::OutlinedCheck,
        'cancel' => Heroicon::OutlinedXMark, 'close' => Heroicon::OutlinedXMark, 'edit' => Heroicon::OutlinedPencilSquare,
        'view' => Heroicon::OutlinedEye, 'delete' => Heroicon::OutlinedTrash, 'forceDelete' => Heroicon::OutlinedTrash,
        'restore' => Heroicon::OutlinedArrowUturnLeft, 'reset' => Heroicon::OutlinedArrowPath, 'resetFilters' => Heroicon::OutlinedArrowPath,
        'applyFilters' => Heroicon::OutlinedFunnel, 'filter' => Heroicon::OutlinedFunnel, 'removeAllFilters' => Heroicon::OutlinedXMark,
        'applyTableColumnManager' => Heroicon::OutlinedCheck, 'resetColumnManager' => Heroicon::OutlinedArrowPath,
        'markRead' => Heroicon::OutlinedCheck, 'test_email' => Heroicon::OutlinedPaperAirplane,
        'test_whatsapp' => Heroicon::OutlinedChatBubbleLeftRight, 'reply' => Heroicon::OutlinedPaperAirplane,
        'authenticate' => Heroicon::OutlinedArrowRightEndOnRectangle, 'request' => Heroicon::OutlinedPaperAirplane,
        'resetPassword' => Heroicon::OutlinedKey, 'recover' => Heroicon::OutlinedKey, 'logout' => Heroicon::OutlinedArrowLeftStartOnRectangle,
        'resendNotification' => Heroicon::OutlinedPaperAirplane,
        'saveWorkingCopy' => Heroicon::OutlinedDocumentArrowDown, 'recoverWorkingCopy' => Heroicon::OutlinedArrowUturnLeft,
        'discardWorkingCopy' => Heroicon::OutlinedTrash, 'inspectWorkingCopy' => Heroicon::OutlinedEye, 'viewWorkingCopy' => Heroicon::OutlinedEye,
        'restoreRevision' => Heroicon::OutlinedClock, 'slugAliases' => Heroicon::OutlinedLink,
        'enable' => Heroicon::OutlinedShieldCheck, 'disable' => Heroicon::OutlinedShieldExclamation,
        'setUpAppAuthentication' => Heroicon::OutlinedShieldCheck, 'disableAppAuthentication' => Heroicon::OutlinedLockOpen,
        'regenerateRecoveryCodes' => Heroicon::OutlinedArrowPath, 'regenerateAppAuthenticationRecoveryCodes' => Heroicon::OutlinedArrowPath,
        'sendEmailVerification' => Heroicon::OutlinedPaperAirplane, 'verifyEmailCode' => Heroicon::OutlinedCheckCircle,
        'sendWhatsAppVerification' => Heroicon::OutlinedChatBubbleLeftRight, 'verifyWhatsAppCode' => Heroicon::OutlinedCheckCircle,
        'generateAccountRecoveryCodes' => Heroicon::OutlinedKey,
        'inviteBuyer' => Heroicon::OutlinedPaperAirplane, 'resend' => Heroicon::OutlinedPaperAirplane, 'revoke' => Heroicon::OutlinedNoSymbol,
        'changeStatus' => Heroicon::OutlinedArrowsRightLeft, 'inviteProjectBuyer' => Heroicon::OutlinedPaperAirplane,
        'proposeAddendum' => Heroicon::OutlinedDocumentPlus, 'manageTeam' => Heroicon::OutlinedUsers,
        'approveEstimation' => Heroicon::OutlinedCheckCircle, 'requestAdjustment' => Heroicon::OutlinedChatBubbleBottomCenterText,
        'replyEstimationAdjustment' => Heroicon::OutlinedPaperAirplane,
        'approveAddendum' => Heroicon::OutlinedCheckCircle, 'rejectAddendum' => Heroicon::OutlinedXCircle,
        'revokeBuyerAccess' => Heroicon::OutlinedNoSymbol,
        'testSandboxConnection' => Heroicon::OutlinedSignal, 'testProductionConnection' => Heroicon::OutlinedSignal,
        'webhookLogs' => Heroicon::OutlinedDocumentMagnifyingGlass,
        'createPaymentTerm' => Heroicon::OutlinedPlus, 'editPaymentTerm' => Heroicon::OutlinedPencilSquare,
        'reviewPaymentProof' => Heroicon::OutlinedCheckBadge, 'reviewProof' => Heroicon::OutlinedCheckBadge,
        'refundPaymentTerm' => Heroicon::OutlinedArrowUturnLeft, 'payNow' => Heroicon::OutlinedCreditCard,
        'confirm' => Heroicon::OutlinedCheck, 'back' => Heroicon::OutlinedArrowLeft,
        'resolveError' => Heroicon::OutlinedCheckCircle, 'reopenError' => Heroicon::OutlinedArrowPath,
        'investigateError' => Heroicon::OutlinedMagnifyingGlass, 'ignoreError' => Heroicon::OutlinedEyeSlash,
        'assignPic' => Heroicon::OutlinedUserPlus,
        // Repeater/builder "add item" buttons.
        'add' => Heroicon::OutlinedPlus, 'addBetween' => Heroicon::OutlinedPlus,
    ];

    public static function apply(): void
    {
        // One footer per form: actions live inside the card, never in a floating sticky bar.
        BasePage::stickyFormActions(false);
        BasePage::alignFormActionsEnd();

        // Application validation only; browser popups never replace messages under the field.
        Form::configureUsing(fn (Form $form) => $form->extraAttributes(['novalidate' => true], merge: true));
        Select::configureUsing(fn (Select $field) => $field->native(false));
        DateTimePicker::configureUsing(fn (DateTimePicker $field) => $field->native(false)->suffixIcon(Heroicon::OutlinedCalendarDays));

        // Persist the active tab across reloads for every Filament schema Tabs component.
        Tabs::configureUsing(fn (Tabs $tabs) => $tabs
            ->persistTab()
            ->id(function (Tabs $component): string {
                $livewire = $component->getLivewire();
                $page = $livewire ? Str::kebab(class_basename($livewire::class)) : 'page';
                $recordKey = '';
                if ($livewire && method_exists($livewire, 'getRecord')) {
                    try {
                        $recordKey = (string) ($livewire->getRecord()?->getKey() ?? '');
                    } catch (\Throwable) {
                        $recordKey = '';
                    }
                }
                $base = $component->getKey() ?: 'tabs';

                return implode('::', array_filter([$page, $recordKey, $base]));
            }));

        Table::configureUsing(fn (Table $table) => $table
            ->filtersLayout(FiltersLayout::AboveContentCollapsible)
            ->deferFilters()
            ->filtersFormColumns(['default' => 1, 'md' => 2, 'xl' => 3])
            ->filtersResetActionPosition(FiltersResetActionPosition::Footer)
            ->filtersApplyAction(fn (Action $action) => $action->label(__('admin.apply_filters'))->color('primary'))
            ->filtersResetAction(fn (Action $action) => $action->label(__('admin.reset_filters'))->color('gray'))
            // Filament always renders the counter, including "0"; mark the trigger so CSS hides it.
            ->filtersTriggerAction(fn (Action $action) => $action->extraAttributes(
                fn (): array => $action->getTable()?->getActiveFiltersCount() ? [] : ['class' => 'gs-filters-inactive'],
                merge: true,
            ))
            ->paginated(self::PAGE_OPTIONS)
            ->defaultPaginationPageOption(10)
            ->extremePaginationLinks()
            ->searchPlaceholder(__('ui.search'))
            ->searchDebounce('400ms'));

        TrashedFilter::configureUsing(fn (TrashedFilter $filter) => $filter
            ->label(__('admin.trash'))
            ->placeholder(__('admin.trash_without'))
            ->trueLabel(__('admin.trash_with'))
            ->falseLabel(__('admin.trash_only'))
            ->native(false));

        // Every admin button is small with an icon on the start edge; an explicit icon set later still wins.
        // Non-destructive modal confirm buttons default to calm brand primary instead of inheriting loud success/warning colors.
        Action::configureUsing(function (Action $action) {
            $action->size(Size::Small)->iconPosition(IconPosition::Before)
                ->modalAlignment(Alignment::Start)
                ->modalFooterActionsAlignment(Alignment::End)
                ->modalSubmitAction(fn (Action $action) => in_array($action->getColor(), ['success', 'warning', 'info', 'gray'], true) ? $action->color('primary') : $action);
            if (blank($action->getIcon()) && ($icon = self::ACTION_ICONS[$action->getName()] ?? null)) {
                $action->icon($icon);
            }
        });

        CreateAction::configureUsing(fn (CreateAction $action) => $action
            ->label(__('ui.add'))
            ->icon(Heroicon::OutlinedPlus)
            ->createAnother(false)
            ->modalHeading(fn (CreateAction $action) => __('admin.create_title', ['label' => self::singular($action->getModel())]))
            ->modalSubmitActionLabel(__('admin.save')));

        EditAction::configureUsing(fn (EditAction $action) => $action
            ->label(__('admin.edit'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->modalHeading(fn (EditAction $action) => __('admin.edit_title', ['label' => self::singular($action->getModel())]))
            ->modalSubmitActionLabel(__('admin.save')));

        ViewAction::configureUsing(fn (ViewAction $action) => $action
            ->label(__('admin.view'))
            ->icon(Heroicon::OutlinedEye)
            ->modalCancelActionLabel(__('admin.close')));

        DeleteAction::configureUsing(fn (DeleteAction $action) => $action
            ->label(__('admin.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->modalIcon(Heroicon::OutlinedTrash)
            ->modalHeading(fn (DeleteAction $action) => __('admin.delete_title', ['label' => self::singular($action->getModel())]))
            ->modalDescription(fn (DeleteAction $action) => __('admin.delete_question', ['label' => self::singular($action->getModel())]))
            ->modalIconColor('danger')
            // The row icon is gray; the confirming button is always destructive.
            ->modalSubmitAction(fn (Action $action) => $action->color('danger')->icon(Heroicon::OutlinedTrash))
            ->modalSubmitActionLabel(__('admin.delete')));

        RestoreAction::configureUsing(fn (RestoreAction $action) => $action
            ->label(__('admin.restore'))
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->modalIcon(Heroicon::OutlinedArrowUturnLeft)
            ->modalDescription(fn (RestoreAction $action) => __('admin.restore_question', ['label' => self::singular($action->getModel())]))
            ->modalSubmitAction(fn (Action $action) => $action->color('primary')->icon(Heroicon::OutlinedArrowUturnLeft))
            ->modalSubmitActionLabel(__('admin.restore')));

        ForceDeleteAction::configureUsing(fn (ForceDeleteAction $action) => $action
            ->label(__('admin.force_delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalDescription(fn (ForceDeleteAction $action) => __('admin.force_delete_question', ['label' => self::singular($action->getModel())]))
            ->modalIconColor('danger')
            ->modalSubmitAction(fn (Action $action) => $action->color('danger')->icon(Heroicon::OutlinedTrash))
            ->modalSubmitActionLabel(__('admin.force_delete'))
            // Model guards (records in use, referenced users) explain why the record stays.
            ->using(function (Model $record, ForceDeleteAction $action) {
                try {
                    return $record->forceDelete();
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title(__('admin.force_delete_blocked'))->body(collect($e->errors())->flatten()->first())->persistent()->send();
                    $action->cancel();
                }
            }));
    }

    /** Lower-case singular label for contextual titles: "Tambah tulisan", "Edit tag". */
    public static function singular(?string $model): string
    {
        $key = 'admin.singular.'.class_basename((string) $model);

        return __($key) === $key ? mb_strtolower(__('admin.record')) : __($key);
    }
}
