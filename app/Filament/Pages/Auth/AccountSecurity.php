<?php

namespace App\Filament\Pages\Auth;

use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Filament\Shared\Concerns\ManagesActiveSessions;
use App\Filament\Shared\ResourceFields;
use App\Filament\Shared\ResourceTable;
use App\Models\User;
use App\Services\AccountRecoveryCodes;
use App\Services\AccountVerificationService;
use App\Services\SiteSettings;
use App\Support\Seo;
use Filament\Actions\Action;
use Filament\Actions\Contracts\HasActions;
use Filament\Auth\MultiFactor\Contracts\MultiFactorAuthenticationProvider;
use Filament\Auth\Pages\EditProfile;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;

class AccountSecurity extends EditProfile
{
    use HasIconBreadcrumbs;
    use ManagesActiveSessions;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-circle';

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('ui.system');
    }

    public static function getLabel(): string
    {
        return __('ui.profile_security');
    }

    public function getTitle(): string|Htmlable
    {
        return __('ui.profile_security');
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema
            ->inlineLabel(false)
            ->model($this->getUser())
            ->operation('edit')
            ->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('ui.security_credentials'))
                ->description(__('ui.security_credentials_desc'))
                ->icon(Heroicon::OutlinedUserCircle)
                ->columns(['default' => 1, 'md' => 3])
                ->columnSpanFull()
                ->schema([
                    Group::make([
                        ResourceFields::image('avatar')
                            ->helperText(__('ui.avatar_editor_help')),
                    ])
                        ->extraAttributes(['class' => 'gv-avatar-column'])
                        ->columnSpan(1),
                    Group::make([
                        $this->getNameFormComponent()
                            ->label(__('admin.name'))
                            ->maxLength(150)
                            ->prefixIcon(Heroicon::OutlinedUser)
                            ->autofocus(false),
                        Select::make('locale')
                            ->label(__('admin.language'))
                            ->options(config('gavreka.locales'))
                            ->required(),
                        $this->getEmailFormComponent()
                            ->label(__('admin.email_address'))
                            ->prefixIcon(Heroicon::OutlinedEnvelope),
                        TextInput::make('phone')
                            ->label(__('admin.fields.phone'))
                            ->tel()
                            ->maxLength(32)
                            ->placeholder('+62 812 3456 7890')
                            ->prefixIcon(Heroicon::OutlinedDevicePhoneMobile)
                            ->helperText(__('security.phone_help'))
                            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                                if (filled($value) && User::normalizePhone((string) $value) === null) {
                                    $fail(__('security.phone_invalid'));
                                }
                            }),
                    ])
                        ->columns(['default' => 1, 'sm' => 2])
                        ->columnSpan(['default' => 1, 'md' => 2]),
                ]),
            Section::make(__('ui.profile_public'))
                ->description(__('ui.profile_public_desc'))
                ->icon(Heroicon::OutlinedGlobeAlt)
                ->columns(['default' => 1, 'md' => 3])
                ->columnSpanFull()
                ->schema([
                    Textarea::make('bio')
                        ->label(__('ui.bio'))
                        ->maxLength(1000)
                        ->rows(3)
                        ->columnSpanFull(),
                    TextInput::make('website')
                        ->label(__('admin.fields.website'))
                        ->url()
                        ->rules(['url:http,https'])
                        ->maxLength(255)
                        ->prefixIcon(Heroicon::OutlinedGlobeAlt),
                    TextInput::make('github')
                        ->label('GitHub')
                        ->url()
                        ->rules(['url:http,https'])
                        ->maxLength(255)
                        ->prefixIcon(Heroicon::OutlinedLink),
                    TextInput::make('linkedin')
                        ->label('LinkedIn')
                        ->url()
                        ->rules(['url:http,https'])
                        ->maxLength(255)
                        ->prefixIcon(Heroicon::OutlinedLink),
                ]),
            Section::make(__('ui.security_password'))
                ->description(__('ui.security_password_desc'))
                ->icon(Heroicon::OutlinedKey)
                ->columns(['default' => 1, 'md' => 2])
                ->columnSpanFull()
                ->schema([
                    $this->getPasswordFormComponent()
                        ->label(__('fields.new_password'))
                        ->placeholder(__('ui.password_new_placeholder'))
                        ->minLength(12)
                        ->helperText(__('fields.password_rule'))
                        ->prefixIcon(Heroicon::OutlinedLockClosed)
                        ->extraInputAttributes([
                            'readonly' => true,
                            'x-on:focus' => '$el.removeAttribute(\'readonly\')',
                            'x-on:pointerdown' => '$el.removeAttribute(\'readonly\')',
                            'data-lpignore' => 'true',
                            'data-1p-ignore' => 'true',
                        ]),
                    $this->getPasswordConfirmationFormComponent()
                        ->label(__('fields.confirm_password'))
                        ->placeholder(__('ui.password_confirm_placeholder'))
                        ->helperText(__('ui.password_confirm_help'))
                        ->prefixIcon(Heroicon::OutlinedLockClosed)
                        ->visible(true)
                        ->required(fn (Get $get): bool => filled($get('password')))
                        ->extraInputAttributes([
                            'readonly' => true,
                            'x-on:focus' => '$el.removeAttribute(\'readonly\')',
                            'x-on:pointerdown' => '$el.removeAttribute(\'readonly\')',
                            'data-lpignore' => 'true',
                            'data-1p-ignore' => 'true',
                        ]),
                    $this->getCurrentPasswordFormComponent()
                        ->label(__('fields.current_password'))
                        ->placeholder(__('ui.password_current_placeholder'))
                        ->prefixIcon(Heroicon::OutlinedShieldCheck)
                        ->extraInputAttributes([
                            'data-lpignore' => 'true',
                            'data-1p-ignore' => 'true',
                        ])
                        ->extraFieldWrapperAttributes(['class' => 'gv-current-password-box'])
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public function save(): void
    {
        $user = $this->getUser();
        $before = [
            'name' => $user->name,
            'avatar' => $user->avatar,
            'locale' => $user->locale,
        ];

        parent::save();

        $fresh = $user->fresh();
        if ($fresh) {
            $this->data['phone'] = $fresh->phone;
        }

        if ($fresh && (
            $fresh->name !== $before['name']
            || $fresh->avatar !== $before['avatar']
            || $fresh->locale !== $before['locale']
        )) {
            $this->redirect(static::getUrl(), navigate: false);
        }
    }

    protected function getFormActions(): array
    {
        return [
            $this->getSaveFormAction()->label(__('admin.save')),
        ];
    }

    public function getFormActionsAlignment(): string|Alignment
    {
        return Alignment::End;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(['default' => 1, 'xl' => 3])
                ->extraAttributes(['class' => 'gv-security-grid'])
                ->schema([
                    Group::make([
                        $this->getFormContentComponent(),
                        $this->getActiveSessionsContentComponent(),
                    ])
                        ->extraAttributes(['class' => 'gv-stack'])
                        ->columnSpan(['default' => 1, 'xl' => 2]),
                    Group::make(array_values(array_filter([
                        View::make('filament.account-security-summary')
                            ->viewData(fn (): array => $this->securitySummary()),
                        $this->getVerificationContentComponent(),
                        $this->getAccountRecoveryCodesContentComponent(),
                        $this->getMultiFactorAuthenticationContentComponent(),
                    ])))
                        ->extraAttributes(['class' => 'gv-stack'])
                        ->columnSpan(1),
                ]),
        ]);
    }

    public function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->extraAttributes(['class' => 'gv-record-form gv-security-form', 'novalidate' => true])
            ->livewireSubmitHandler('save')
            ->footer([
                Actions::make($this->getFormActions())
                    ->alignment($this->getFormActionsAlignment())
                    ->fullWidth(false)
                    ->sticky(false)
                    ->key('form-actions'),
            ]);
    }

    public function getVerificationContentComponent(): Component
    {
        return Section::make(__('security.verification_section'))
            ->description(__('security.verification_section_desc'))
            ->icon(Heroicon::OutlinedCheckBadge)
            ->extraAttributes(['class' => 'gv-verify-card'])
            ->schema([
                Group::make([
                    View::make('filament.account-security-channel')
                        ->viewData(fn (): array => $this->emailChannelData()),
                    Actions::make([
                        $this->sendEmailVerificationAction(),
                        $this->verifyEmailCodeAction(),
                    ])->extraAttributes(['class' => 'gv-mfa-actions']),
                ])->extraAttributes(['class' => 'gv-channel-box']),
                Group::make([
                    View::make('filament.account-security-channel')
                        ->viewData(fn (): array => $this->whatsappChannelData()),
                    Actions::make([
                        $this->sendWhatsAppVerificationAction(),
                        $this->verifyWhatsAppCodeAction(),
                    ])->extraAttributes(['class' => 'gv-mfa-actions']),
                ])->extraAttributes(['class' => 'gv-channel-box']),
            ]);
    }

    public function getAccountRecoveryCodesContentComponent(): Component
    {
        return Section::make(__('security.recovery_section'))
            ->description(__('security.recovery_section_desc'))
            ->icon(Heroicon::OutlinedKey)
            ->extraAttributes(['class' => 'gv-mfa-card'])
            ->schema([
                View::make('filament.account-security-recovery')
                    ->viewData(fn (): array => $this->accountRecoveryData()),
                Actions::make([
                    $this->generateAccountRecoveryCodesAction(),
                ])->extraAttributes(['class' => 'gv-mfa-actions']),
            ]);
    }

    public function sendEmailVerificationAction(): Action
    {
        return Action::make('sendEmailVerification')
            ->label(fn (): string => $this->hasPendingVerification('email') ? __('security.resend_code') : __('security.send_email_code'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('primary')
            ->size('sm')
            ->visible(fn (): bool => ! $this->freshUser()->hasVerifiedEmailAddress())
            ->disabled(fn (): bool => ! app(AccountVerificationService::class)->emailAvailable())
            ->tooltip(fn (): ?string => app(AccountVerificationService::class)->emailAvailable() ? null : __('security.email_unavailable'))
            ->action(function (): void {
                try {
                    app(AccountVerificationService::class)->sendEmailVerification($this->freshUser());
                    Notification::make()->success()->title(__('security.email_code_sent'))->send();
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title(collect($e->errors())->flatten()->first() ?: __('security.email_send_failed'))->send();
                }
            });
    }

    public function verifyEmailCodeAction(): Action
    {
        return Action::make('verifyEmailCode')
            ->label(__('security.enter_code'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('gray')
            ->outlined()
            ->size('sm')
            ->visible(fn (): bool => ! $this->freshUser()->hasVerifiedEmailAddress() && $this->hasPendingVerification('email'))
            ->modalWidth(Width::Medium)
            ->modalIcon(Heroicon::OutlinedEnvelope)
            ->modalHeading(__('security.verify_email_modal_heading'))
            ->modalDescription(__('security.verify_email_modal_desc'))
            ->schema([
                TextInput::make('code')
                    ->label(__('security.otp_code_label'))
                    ->required()
                    ->regex('/^\d{6}$/')
                    ->maxLength(6)
                    ->placeholder('123456')
                    ->extraInputAttributes(['inputmode' => 'numeric', 'autocomplete' => 'one-time-code']),
            ])
            ->modalSubmitAction(fn (Action $action) => $action->icon(Heroicon::OutlinedCheckCircle))
            ->modalSubmitActionLabel(__('security.verify_now'))
            ->action(function (array $data, Action $action): void {
                if (! app(AccountVerificationService::class)->verifyCode($this->freshUser(), 'email', (string) $data['code'])) {
                    Notification::make()->danger()->title(__('security.code_invalid'))->send();
                    $action->halt();
                }

                Notification::make()->success()->title(__('security.email_verified_success'))->send();
            });
    }

    public function sendWhatsAppVerificationAction(): Action
    {
        return Action::make('sendWhatsAppVerification')
            ->label(fn (): string => $this->hasPendingVerification('whatsapp') ? __('security.resend_code') : __('security.send_whatsapp_code'))
            ->icon(Heroicon::OutlinedChatBubbleLeftRight)
            ->color('primary')
            ->size('sm')
            ->visible(fn (): bool => ! $this->freshUser()->hasVerifiedPhone())
            ->disabled(fn (): bool => ! app(AccountVerificationService::class)->whatsappAvailable())
            ->tooltip(fn (): ?string => app(AccountVerificationService::class)->whatsappAvailable() ? null : __('security.whatsapp_unavailable'))
            ->modalWidth(Width::Medium)
            ->modalIcon(Heroicon::OutlinedDevicePhoneMobile)
            ->modalHeading(__('security.whatsapp_send_modal_heading'))
            ->modalDescription(__('security.whatsapp_send_modal_desc'))
            ->schema([
                TextInput::make('phone')
                    ->label(__('admin.fields.phone'))
                    ->tel()
                    ->required()
                    ->maxLength(32)
                    ->default(fn (): ?string => $this->freshUser()->phone)
                    ->placeholder('+62 812 3456 7890')
                    ->prefixIcon(Heroicon::OutlinedDevicePhoneMobile)
                    ->helperText(__('security.phone_help'))
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                        if (User::normalizePhone((string) $value) === null) {
                            $fail(__('security.phone_invalid'));
                        }
                    }),
            ])
            ->modalSubmitAction(fn (Action $action) => $action->icon(Heroicon::OutlinedPaperAirplane))
            ->modalSubmitActionLabel(__('security.send_whatsapp_code'))
            ->action(function (array $data, Action $action): void {
                try {
                    $user = $this->freshUser();
                    app(AccountVerificationService::class)->sendWhatsAppVerification($user, (string) $data['phone']);
                    $this->data['phone'] = $user->fresh()?->phone;
                    Notification::make()->success()->title(__('security.whatsapp_code_sent'))->send();
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title(collect($e->errors())->flatten()->first() ?: __('security.whatsapp_send_failed'))->send();
                    $action->halt();
                }
            });
    }

    public function verifyWhatsAppCodeAction(): Action
    {
        return Action::make('verifyWhatsAppCode')
            ->label(__('security.enter_code'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('gray')
            ->outlined()
            ->size('sm')
            ->visible(fn (): bool => ! $this->freshUser()->hasVerifiedPhone() && $this->hasPendingVerification('whatsapp'))
            ->modalWidth(Width::Medium)
            ->modalIcon(Heroicon::OutlinedDevicePhoneMobile)
            ->modalHeading(__('security.verify_whatsapp_modal_heading'))
            ->modalDescription(__('security.verify_whatsapp_modal_desc'))
            ->schema([
                TextInput::make('code')
                    ->label(__('security.otp_code_label'))
                    ->required()
                    ->regex('/^\d{6}$/')
                    ->maxLength(6)
                    ->placeholder('123456')
                    ->extraInputAttributes(['inputmode' => 'numeric', 'autocomplete' => 'one-time-code']),
            ])
            ->modalSubmitAction(fn (Action $action) => $action->icon(Heroicon::OutlinedCheckCircle))
            ->modalSubmitActionLabel(__('security.verify_now'))
            ->action(function (array $data, Action $action): void {
                if (! app(AccountVerificationService::class)->verifyCode($this->freshUser(), 'whatsapp', (string) $data['code'])) {
                    Notification::make()->danger()->title(__('security.code_invalid'))->send();
                    $action->halt();
                }

                Notification::make()->success()->title(__('security.phone_verified_success'))->send();
            });
    }

    public function generateAccountRecoveryCodesAction(): Action
    {
        return Action::make('generateAccountRecoveryCodes')
            ->label(fn (): string => $this->freshUser()->remainingAccountRecoveryCodesCount() > 0 ? __('security.recovery_regenerate') : __('security.recovery_generate'))
            ->icon(fn () => $this->freshUser()->remainingAccountRecoveryCodesCount() > 0 ? Heroicon::OutlinedArrowPath : Heroicon::OutlinedKey)
            ->color(fn (): string => $this->freshUser()->remainingAccountRecoveryCodesCount() > 0 ? 'gray' : 'primary')
            ->outlined(fn (): bool => $this->freshUser()->remainingAccountRecoveryCodesCount() > 0)
            ->modalWidth(Width::Medium)
            ->modalIcon(Heroicon::OutlinedKey)
            ->modalHeading(fn (): string => $this->freshUser()->remainingAccountRecoveryCodesCount() > 0 ? __('security.recovery_regenerate_heading') : __('security.recovery_generate_heading'))
            ->modalDescription(fn (): string => $this->freshUser()->remainingAccountRecoveryCodesCount() > 0 ? __('security.recovery_regenerate_desc') : __('security.recovery_generate_desc'))
            ->schema([
                TextInput::make('password')
                    ->label(__('fields.current_password'))
                    ->currentPassword(guard: Filament::getAuthGuard())
                    ->password()
                    ->revealable()
                    ->required()
                    ->dehydrated(false),
            ])
            ->modalSubmitAction(fn (Action $action) => $action->icon($this->freshUser()->remainingAccountRecoveryCodesCount() > 0 ? Heroicon::OutlinedArrowPath : Heroicon::OutlinedKey))
            ->modalSubmitActionLabel(fn (): string => $this->freshUser()->remainingAccountRecoveryCodesCount() > 0 ? __('security.recovery_regenerate') : __('security.recovery_generate'))
            ->rateLimit(5)
            ->action(function (HasActions $livewire): void {
                $codes = app(AccountRecoveryCodes::class)->generate($this->freshUser());

                $livewire->mountAction('showAccountRecoveryCodes', arguments: [
                    'codes' => $codes,
                ]);

                Notification::make()
                    ->success()
                    ->title(__('security.recovery_generated_notice'))
                    ->send();
            })
            ->registerModalActions([
                Action::make('showAccountRecoveryCodes')
                    ->modalHeading(__('security.recovery_modal_heading'))
                    ->modalDescription(__('security.recovery_modal_desc'))
                    ->modalWidth(Width::Large)
                    ->closeModalByClickingAway(false)
                    ->closeModalByEscaping(false)
                    ->modalCloseButton(false)
                    ->schema(fn (array $arguments): array => [
                        View::make('filament.recovery-codes-modal')->viewData([
                            'codes' => $arguments['codes'] ?? [],
                            'headerNote' => Seo::siteName().' — '.__('security.recovery_section').' ('.$this->freshUser()->email.')',
                        ]),
                    ])
                    ->modalSubmitAction(fn (Action $action) => $action
                        ->label(__('security.recovery_modal_confirm'))
                        ->icon(Heroicon::OutlinedCheck)
                        ->color('primary'))
                    ->modalCancelAction(false)
                    ->cancelParentActions(),
            ]);
    }

    public function getMultiFactorAuthenticationContentComponent(): ?Component
    {
        if (! Filament::hasMultiFactorAuthentication()) {
            return null;
        }

        $user = Filament::auth()->user();
        $providers = collect(Filament::getMultiFactorAuthenticationProviders())
            ->sort(fn (MultiFactorAuthenticationProvider $provider): int => $provider->isEnabled($user) ? 0 : 1);

        $providerGroups = $providers->map(function (MultiFactorAuthenticationProvider $provider): Component {
            $components = method_exists($provider, 'getActions')
                ? [Actions::make($this->styledMfaActions($provider->getActions()))->extraAttributes(['class' => 'gv-mfa-actions'])]
                : $provider->getManagementSchemaComponents();

            return Group::make($components)->statePath($provider->getId());
        })->all();

        return Section::make(__('ui.security_mfa'))
            ->description(__('ui.security_mfa_desc'))
            ->icon(Heroicon::OutlinedShieldCheck)
            ->extraAttributes(['class' => 'gv-mfa-card'])
            ->schema([
                View::make('filament.account-security-mfa-status')
                    ->viewData(fn (): array => $this->mfaStatusData()),
                ...$providerGroups,
            ]);
    }

    /**
     * @param  array<Action>  $actions
     * @return array<Action>
     */
    private function styledMfaActions(array $actions): array
    {
        return array_map(fn (Action $action): Action => match ($action->getName()) {
            'setUpAppAuthentication' => $action->button()->color('primary')->icon(Heroicon::OutlinedShieldCheck),
            'regenerateAppAuthenticationRecoveryCodes' => $action->button()->color('gray')->outlined()->icon(Heroicon::OutlinedArrowPath),
            'disableAppAuthentication' => $action->button()->color('danger')->outlined()->icon(Heroicon::OutlinedLockOpen),
            default => $action->button(),
        }, $actions);
    }

    /** @return array<string, mixed> */
    private function emailChannelData(): array
    {
        $user = $this->freshUser();
        $verified = $user->hasVerifiedEmailAddress();
        $available = app(AccountVerificationService::class)->emailAvailable();
        $required = (bool) app(SiteSettings::class)->get('require_email_verification', false);
        $pending = ! $verified && $this->hasPendingVerification('email');

        $helper = match (true) {
            $verified => __('security.verified_at', ['date' => $user->email_verified_at->timezone(ResourceTable::zone())->format(ResourceTable::dateTimeFormat())]),
            $pending => __('security.email_pending_help'),
            ! $available => __('security.email_unavailable'),
            default => __('security.email_unverified_help'),
        };

        return [
            'icon' => 'heroicon-o-envelope',
            'title' => __('admin.email_address'),
            'value' => $user->email,
            'badgeLabel' => $verified ? __('security.verified') : ($required ? __('security.required_badge') : __('security.unverified')),
            'badgeTone' => $verified ? 'success' : ($required ? 'warning' : 'gray'),
            'badgeIcon' => $verified ? 'heroicon-o-check-circle' : ($required ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-clock'),
            'helper' => $helper,
        ];
    }

    /** @return array<string, mixed> */
    private function whatsappChannelData(): array
    {
        $user = $this->freshUser();
        $verified = $user->hasVerifiedPhone();
        $available = app(AccountVerificationService::class)->whatsappAvailable();
        $required = (bool) app(SiteSettings::class)->get('require_phone_verification', false);
        $pending = ! $verified && $this->hasPendingVerification('whatsapp');

        $helper = match (true) {
            $verified => __('security.verified_at', ['date' => $user->phone_verified_at->timezone(ResourceTable::zone())->format(ResourceTable::dateTimeFormat())]),
            $pending => __('security.whatsapp_pending_help'),
            ! $available => __('security.whatsapp_unavailable'),
            blank($user->phone) => __('security.whatsapp_empty_help'),
            default => __('security.whatsapp_unverified_help'),
        };

        return [
            'icon' => 'heroicon-o-device-phone-mobile',
            'title' => __('security.whatsapp_label'),
            'value' => $user->phone,
            'badgeLabel' => $verified ? __('security.verified') : ($required ? __('security.required_badge') : (filled($user->phone) ? __('security.unverified') : __('security.not_set'))),
            'badgeTone' => $verified ? 'success' : ($required ? 'warning' : 'gray'),
            'badgeIcon' => $verified ? 'heroicon-o-check-circle' : ($required ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-device-phone-mobile'),
            'helper' => $helper,
        ];
    }

    /** @return array<string, mixed> */
    private function accountRecoveryData(): array
    {
        $user = $this->freshUser();
        $generatedAt = $user->account_recovery_codes_generated_at
            ? $user->account_recovery_codes_generated_at->timezone(ResourceTable::zone())->format(ResourceTable::dateTimeFormat())
            : null;

        return [
            'count' => $user->remainingAccountRecoveryCodesCount(),
            'generatedAt' => $generatedAt,
        ];
    }

    /** @return array<string, mixed> */
    private function mfaStatusData(): array
    {
        $user = $this->freshUser();
        $enabled = filled($user->getAppAuthenticationSecret());
        $required = (bool) app(SiteSettings::class)->get('require_2fa', false);

        return [
            'enabled' => $enabled,
            'required' => $required,
            'recoveryCount' => $enabled ? count($user->getAppAuthenticationRecoveryCodes() ?? []) : 0,
        ];
    }

    /** @return array<string, mixed> */
    private function securitySummary(): array
    {
        $user = $this->freshUser();
        $settings = app(SiteSettings::class);
        $enabled = filled($user->getAppAuthenticationSecret());
        $locales = config('gavreka.locales', []);

        return [
            'user' => $user,
            'roles' => $user->getRoleNames()->all(),
            'localeLabel' => $locales[$user->locale ?? 'id'] ?? strtoupper((string) ($user->locale ?? 'id')),
            'emailVerified' => $user->hasVerifiedEmailAddress(),
            'emailRequired' => (bool) $settings->get('require_email_verification', false),
            'phoneVerified' => $user->hasVerifiedPhone(),
            'phoneRequired' => (bool) $settings->get('require_phone_verification', false),
            'accountRecoveryCount' => $user->remainingAccountRecoveryCodesCount(),
            'mfaRequired' => (bool) $settings->get('require_2fa', false),
            'mfaEnabled' => $enabled,
            'recoveryCount' => $enabled ? count($user->getAppAuthenticationRecoveryCodes() ?? []) : 0,
        ];
    }

    private function hasPendingVerification(string $channel): bool
    {
        return app(AccountVerificationService::class)->hasPending($this->freshUser(), $channel);
    }

    private function freshUser(): User
    {
        $user = $this->getUser();
        if ($user instanceof User) {
            return $user->fresh() ?? $user;
        }

        /** @var User $auth */
        $auth = Filament::auth()->user();

        return $auth->fresh() ?? $auth;
    }
}
