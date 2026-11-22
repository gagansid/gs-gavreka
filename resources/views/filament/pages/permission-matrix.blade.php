<x-filament-panels::page>
    <p class="gv-page-note">{{ __('workspace.matrix_intro') }}</p>
    <section class="gv-card">
        <div class="gv-card-body gv-flush gv-table-scroll">
            <table class="gv-mini-table gv-matrix">
                <caption class="sr-only">{{ __('workspace.matrix_title') }}</caption>
                <thead><tr><th scope="col">{{ __('admin.permissions') }}</th>@foreach ($roles as $role)<th scope="col" class="gv-matrix-cell">{{ $role['name'] }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($groups as $group)
                        <tr class="gv-matrix-module"><td colspan="{{ count($roles) + 1 }}">{{ $group['label'] }}</td></tr>
                        @foreach ($group['items'] as $item)
                            <tr>
                                <th scope="row"><span>{{ $item['label'] }}</span><small>{{ $item['name'] }}</small></th>
                                @foreach ($roles as $role)
                                    @if (isset($role['grants'][$item['name']]))
                                        <td class="gv-matrix-cell gv-matrix-yes"><x-filament::icon icon="heroicon-m-check" class="gv-icon-sm" /><span class="sr-only">{{ __('admin.yes') }}</span></td>
                                    @else
                                        <td class="gv-matrix-cell gv-matrix-no"><span aria-hidden="true">—</span><span class="sr-only">{{ __('admin.no') }}</span></td>
                                    @endif
                                @endforeach
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</x-filament-panels::page>
