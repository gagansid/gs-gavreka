<?php

namespace App\Filament\Client\Pages;

use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Filament\Shared\Concerns\ManagesActiveSessions;
use App\Filament\Shared\ResourceFields;
use App\Models\BuyerProfile;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\Contracts\MultiFactorAuthenticationProvider;
use Filament\Auth\Pages\EditProfile;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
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
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ClientProfile extends EditProfile
{
    use HasIconBreadcrumbs;
    use ManagesActiveSessions;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    /** @var array<string, ?string> */
    protected array $pendingProfileData = [];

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

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var User $user */
        $user = $this->getUser();
        $profile = $user->buyerProfile;

        $data['company_name'] = $profile?->company_name;
        $data['job_title'] = $profile?->job_title;
        $data['phone'] = $profile?->phone ?? $user->phone;
        $data['billing_address'] = $profile?->billing_address;

        return $data;
    }

    protected function mutateFormDataBeforeSave(#[\SensitiveParameter] array $data): array
    {
        $clean = static fn (mixed $value): ?string => ($trimmed = trim((string) ($value ?? ''))) === '' ? null : $trimmed;

        $this->pendingProfileData = [
            'company_name' => $clean($data['company_name'] ?? null),
            'job_title' => $clean($data['job_title'] ?? null),
            'phone' => $clean($data['phone'] ?? null),
            'billing_address' => $clean($data['billing_address'] ?? null),
        ];

        unset($data['email'], $data['company_name'], $data['job_title'], $data['billing_address']);

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var User $user */
        $user = $this->getUser();
        $profile = BuyerProfile::withTrashed()->firstWhere('user_id', $user->id);

        if ($profile === null) {
            BuyerProfile::create(array_merge(['user_id' => $user->id], $this->pendingProfileData));
        } else {
            if ($profile->trashed()) {
                $profile->restore();
            }
            $profile->update($this->pendingProfileData);
        }
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('client.profile_identity_section'))
                ->description(__('client.profile_identity_desc'))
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
                        TextInput::make('email')
                            ->label(__('admin.email_address'))
                            ->prefixIcon(Heroicon::OutlinedEnvelope)
                            ->disabled()
                            ->dehydrated(false),
                        TextInput::make('phone')
                            ->label(__('client.phone'))
                            ->tel()
                            ->maxLength(32)
                            ->placeholder('+62 812 3456 7890')
                            ->prefixIcon(Heroicon::OutlinedDevicePhoneMobile),
                        TextInput::make('company_name')
                            ->label(__('client.company_name'))
                            ->maxLength(180)
                            ->placeholder(__('client.optional_placeholder')),
                        TextInput::make('job_title')
                            ->label(__('client.job_title'))
                            ->maxLength(120)
                            ->placeholder(__('client.optional_placeholder')),
                        Textarea::make('billing_address')
                            ->label(__('client.billing_address'))
                            ->rows(3)
                            ->maxLength(1000)
                            ->columnSpanFull(),
                    ])
                        ->columns(['default' => 1, 'sm' => 2])
                        ->columnSpan(['default' => 1, 'md' => 2]),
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
        /** @var User $user */
        $user = $this->getUser();
        $before = [
            'name' => $user->name,
            'avatar' => $user->avatar,
            'locale' => $user->locale,
        ];

        parent::save();

        $fresh = $user->fresh();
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
                        View::make('filament.client.profile-summary')
                            ->viewData(fn (): array => $this->profileSummary()),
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
            ->description(__('client.profile_mfa_optional_desc'))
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
    private function mfaStatusData(): array
    {
        $user = $this->freshUser();
        $enabled = filled($user->getAppAuthenticationSecret());

        // Per K13, 2FA is always optional for buyer accounts regardless of admin require_2fa.
        return [
            'enabled' => $enabled,
            'required' => false,
            'recoveryCount' => $enabled ? count($user->getAppAuthenticationRecoveryCodes() ?? []) : 0,
            'inactiveHelp' => __('client.profile_mfa_inactive_help'),
        ];
    }

    /** @return array<string, mixed> */
    private function profileSummary(): array
    {
        $user = $this->freshUser();
        $profile = $user->buyerProfile;
        $locales = config('gavreka.locales', []);

        return [
            'user' => $user,
            'companyName' => $profile?->company_name,
            'jobTitle' => $profile?->job_title,
            'mfaEnabled' => filled($user->getAppAuthenticationSecret()),
            'localeLabel' => $locales[$user->locale ?? 'id'] ?? strtoupper((string) ($user->locale ?? 'id')),
        ];
    }

    private function freshUser(): User
    {
        $user = $this->getUser();
        if ($user instanceof User) {
            return $user->fresh('buyerProfile') ?? $user;
        }

        /** @var User $auth */
        $auth = Filament::auth()->user();

        return $auth->fresh('buyerProfile') ?? $auth;
    }
}
