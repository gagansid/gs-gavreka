<?php

namespace App\Filament\Resources\ClientPaymentTermHandlers;

use App\Filament\Resources\ClientPaymentTermResource;
use App\Filament\Shared\ListRecords as BaseListRecords;
use App\Models\ClientPaymentTerm;
use App\Models\User;
use App\Services\ClientFinanceExporter;
use App\Services\SiteSettings;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Grid;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListRecords extends BaseListRecords
{
    protected static string $resource = ClientPaymentTermResource::class;

    public function table(Table $table): Table
    {
        $configured = parent::table($table);
        $dateFormat = (string) app(SiteSettings::class)->get('date_format', 'd M Y');

        $exportAction = Action::make('exportFinanceCsv')
            ->label(__('client.export_finance_csv'))
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->outlined()
            ->visible(fn (): bool => auth()->user()?->can('viewAny', ClientPaymentTerm::class) ?? false)
            ->authorize(fn (): bool => auth()->user()?->can('viewAny', ClientPaymentTerm::class) ?? false)
            ->modalHeading(__('client.export_finance_csv_heading'))
            ->modalDescription(__('client.export_finance_csv_desc'))
            ->modalWidth(Width::Medium)
            ->modalIcon(Heroicon::OutlinedArrowDownTray)
            ->modalSubmitActionLabel(__('client.export_finance_download_btn'))
            ->schema([
                Select::make('status_group')
                    ->label(__('admin.status'))
                    ->options([
                        'all' => __('client.export_filter_status_all'),
                        'paid' => __('client.export_filter_status_paid'),
                        'unpaid_overdue' => __('client.export_filter_status_unpaid_overdue'),
                        'pending_verification' => __('client.queue_pending_verification'),
                        'refunded' => __('client.tx_status_refunded'),
                    ])
                    ->default('all')
                    ->required()
                    ->native(false),
                Select::make('payment_mode')
                    ->label(__('client.payment_mode_label'))
                    ->options([
                        ClientFinanceExporter::MODE_PRODUCTION_MANUAL => __('client.export_filter_mode_prod_manual'),
                        ClientFinanceExporter::MODE_ALL => __('client.export_filter_mode_all'),
                        ClientPaymentTerm::PAID_MODE_PRODUCTION => __('client.paid_mode_production'),
                        ClientPaymentTerm::PAID_MODE_MANUAL => __('client.paid_mode_manual'),
                        ClientPaymentTerm::PAID_MODE_SANDBOX => '[SANDBOX] '.__('client.paid_mode_sandbox'),
                    ])
                    ->default(ClientFinanceExporter::MODE_PRODUCTION_MANUAL)
                    ->required()
                    ->native(false),
                Grid::make(2)->schema([
                    DatePicker::make('date_from')
                        ->label(__('client.export_date_from'))
                        ->displayFormat($dateFormat),
                    DatePicker::make('date_until')
                        ->label(__('client.export_date_until'))
                        ->displayFormat($dateFormat),
                ]),
            ])
            ->action(function (array $data): StreamedResponse {
                /** @var User $actor */
                $actor = auth()->user();

                return app(ClientFinanceExporter::class)->exportCsv($actor, $data);
            });

        return $configured->headerActions([
            $exportAction,
            ...$configured->getHeaderActions(),
        ]);
    }
}
