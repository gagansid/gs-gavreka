@php
    $audit = \App\Services\AuditPresentation::present($record);
    $meta = $audit['meta'];
    $hasUnchanged = count($audit['rows']) > $audit['changed'];
    $placeholder = fn (array $value) => match ($value['kind']) {
        'null' => __('admin.null_value'),
        'empty' => __('admin.empty_value'),
        'redacted' => __('admin.redacted'),
        default => null,
    };
@endphp

<div class="gv-audit" x-data="{ all: false }">
    <dl class="gv-audit-meta">
        <div><dt>{{ __('admin.actor') }}</dt><dd>{{ $meta['actor'] }}</dd></div>
        <div><dt>{{ __('admin.time') }}</dt><dd>{{ $meta['time'] }}</dd></div>
        <div><dt>{{ __('admin.module') }}</dt><dd>{{ $meta['module'] }}@if($meta['subject'])<span class="gv-audit-id" title="{{ $meta['subject'] }}">#{{ \Illuminate\Support\Str::substr($meta['subject'], -8) }}</span>@endif</dd></div>
        <div><dt>{{ __('admin.event') }}</dt><dd><x-ui.badge :label="__('admin.events.'.$meta['event'])" :tone="\App\Filament\Resources\ActivityResource::eventTone($meta['event'])" />@if($meta['locale'])<x-ui.badge :label="strtoupper($meta['locale'])" tone="primary" />@endif</dd></div>
    </dl>

    @if ($hasUnchanged)
        <label class="gv-audit-toggle fi-fo-checkbox">
            <input type="checkbox" class="fi-checkbox-input" x-model="all">
            <span>{{ __('admin.show_all') }}</span>
        </label>
    @endif

    <div class="gv-audit-table-ctn">
        <table class="gv-audit-table">
            <colgroup><col class="gv-audit-col-field"><col><col></colgroup>
            <thead>
                <tr><th scope="col">{{ __('admin.field') }}</th><th scope="col">{{ __('admin.before') }}</th><th scope="col">{{ __('admin.after') }}</th></tr>
            </thead>
            <tbody>
                @if ($audit['changed'] === 0)
                    <tr x-show="! all"><td colspan="3" class="gv-audit-empty">{{ __('admin.no_changes') }}</td></tr>
                @endif
                @foreach ($audit['rows'] as $row)
                    <tr @class(['gv-audit-changed' => $row['changed']]) @unless($row['changed']) x-show="all" x-cloak @endunless>
                        <th scope="row">
                            {{ $row['label'] }}
                            @if ($row['changed'])<span class="fi-sr-only">({{ __('admin.events.updated') }})</span>@endif
                        </th>
                        @foreach (['before' => 'removed', 'after' => 'added'] as $side => $tone)
                            @php($value = $row[$side])
                            <td>
                                @if ($text = $placeholder($value))
                                    <span @class(['gv-audit-token', 'gv-audit-token-'.$value['kind']])>
                                        @if ($value['kind'] === 'redacted')<x-filament::icon icon="heroicon-o-lock-closed" />@endif{{ $text }}
                                    </span>
                                @else
                                    <div @class(['gv-audit-value', 'gv-audit-value-'.$value['kind']])>@foreach ($value['lines'] as $line)<span @class(['gv-diff-line', 'gv-diff-'.$tone => $row['changed'] && $line['changed']])>{{ $line['text'] === '' ? ' ' : $line['text'] }}</span>@endforeach</div>
                                @endif
                                @if ($value['images'])
                                    <div class="gv-audit-images">
                                        @foreach ($value['images'] as $path)
                                            <img src="{{ asset('storage/'.$path) }}" alt="{{ $row['label'] }} — {{ __('admin.'.$side) }}" loading="lazy">
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
