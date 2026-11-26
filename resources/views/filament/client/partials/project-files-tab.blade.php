@php
    $fileGroups = $d['fileGroups'];
    $roleBadges = $d['authorRoleBadges'];
@endphp

<div class="gv-stack">
    <section class="gv-card">
        <header class="gv-card-header">
            <x-filament::icon icon="heroicon-o-folder-arrow-down" class="gv-card-icon" />
            <div>
                <h2>{{ __('client.buyer_tab_files') }}</h2>
                <p>{{ __('client.buyer_placeholder_files_desc') }}</p>
            </div>
            <x-ui.badge
                :label="__('client.files_total_badge', ['count' => $d['totalFilesCount']])"
                tone="primary"
                icon="heroicon-o-document-duplicate"
            />
        </header>
        <div class="gv-card-body gv-stack">
            @if ($d['totalFilesCount'] === 0)
                <div class="gv-empty"><p>{{ __('client.buyer_placeholder_files') }}</p></div>
            @else
                @foreach ($fileGroups as $group)
                    @if ($group['items']->isNotEmpty())
                        <div class="gv-file-group">
                            <h3 class="gv-file-group-title">{{ $group['label'] }}</h3>
                            <div class="gv-table-scroll">
                                <table class="gv-mini-table">
                                    <thead>
                                        <tr>
                                            <th>{{ __('client.file_name') }}</th>
                                            <th>{{ __('client.file_size') }}</th>
                                            <th>{{ __('client.uploaded_by') }}</th>
                                            <th>{{ __('client.uploaded_at') }}</th>
                                            <th class="gv-num">{{ __('client.actions') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($group['items'] as $att)
                                            @php
                                                $viewUrl = $att->urlForPanel('client', false);
                                                $downloadUrl = $att->urlForPanel('client', true);
                                                $uBadge = $roleBadges[$att->uploaded_by] ?? ['label' => __('client.role_badge_admin_gavreka'), 'tone' => 'warning'];
                                            @endphp
                                            <tr>
                                                <td>
                                                    <strong>{{ $att->original_name }}</strong>
                                                    <small>{{ strtoupper(pathinfo($att->path, PATHINFO_EXTENSION)) }} · {{ $att->mime_type }}</small>
                                                </td>
                                                <td>{{ $att->humanSize() }}</td>
                                                <td>
                                                    {{ $att->uploader?->name ?? __('admin.system') }}
                                                    <div><x-ui.badge :label="$uBadge['label']" :tone="$uBadge['tone']" /></div>
                                                </td>
                                                <td>{{ $att->created_at?->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']) }}</td>
                                                <td class="gv-num">
                                                    <div class="gv-inline-actions">
                                                        @if ($att->isImage())
                                                            <x-filament::button
                                                                type="button"
                                                                size="xs"
                                                                color="gray"
                                                                outlined
                                                                icon="heroicon-o-eye"
                                                                x-on:click="$dispatch('gv-open-image-viewer', {{ \Illuminate\Support\Js::from([
                                                                    'src' => $viewUrl,
                                                                    'name' => $att->original_name,
                                                                    'size' => $att->humanSize(),
                                                                    'downloadUrl' => $downloadUrl,
                                                                ]) }})"
                                                            >
                                                                {{ __('admin.view') }}
                                                            </x-filament::button>
                                                        @elseif ($att->isPdf())
                                                            <x-filament::button
                                                                tag="a"
                                                                :href="$viewUrl"
                                                                target="_blank"
                                                                rel="noopener noreferrer"
                                                                size="xs"
                                                                color="gray"
                                                                outlined
                                                                icon="heroicon-o-eye"
                                                            >
                                                                {{ __('admin.view') }}
                                                            </x-filament::button>
                                                        @endif
                                                        <x-filament::button
                                                            tag="a"
                                                            :href="$downloadUrl"
                                                            size="xs"
                                                            color="primary"
                                                            outlined
                                                            icon="heroicon-o-arrow-down-tray"
                                                        >
                                                            {{ __('client.secure_download') }}
                                                        </x-filament::button>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                @endforeach
            @endif
        </div>
    </section>
</div>
