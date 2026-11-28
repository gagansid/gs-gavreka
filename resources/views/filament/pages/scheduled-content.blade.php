@php($zone = \App\Filament\Shared\ResourceTable::zone())
<x-filament-panels::page>
    <p class="gv-page-note">{{ __('workspace.scheduled_intro', ['zone' => $zone]) }}</p>
    <section class="gv-card">
        <div class="gv-card-body gv-flush gv-table-scroll">
            @if ($rows->isEmpty())
                <p class="gv-empty">{{ __('workspace.scheduled_empty') }}</p>
            @else
                <table class="gv-mini-table">
                    <thead><tr><th>{{ __('admin.title') }}</th><th>{{ __('workspace.scheduled_type') }}</th><th>{{ __('admin.language') }}</th><th>{{ __('admin.schedule') }}</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td>@if ($row['url'])<a {{ \Filament\Support\generate_href_html($row['url']) }}>{{ $row['title'] }}</a>@else{{ $row['title'] }}@endif</td>
                                <td>{{ $row['kind_label'] ?? __('site.'.$row['kind']) }}</td>
                                <td><x-ui.badge :label="strtoupper($row['locale'])" tone="primary" /></td>
                                <td>{{ $row['scheduled_at']?->timezone($zone)->translatedFormat(\App\Filament\Shared\ResourceTable::dateTimeFormat()) }}@if ($row['overdue']) <x-ui.badge :label="__('workspace.scheduled_overdue')" tone="warning" />@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </section>
</x-filament-panels::page>
