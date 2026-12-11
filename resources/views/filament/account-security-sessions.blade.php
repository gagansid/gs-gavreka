<div class="gv-sessions-panel">
    @if ($sessions === [])
        <div class="gv-channel-box">
            <div class="gv-channel-body">
                <div class="gv-channel-head">
                    <span class="gv-channel-title">
                        <x-filament::icon icon="heroicon-o-computer-desktop" class="gv-channel-icon" />
                        {{ __('security.this_device') }}
                    </span>
                    <x-ui.badge :label="__('security.active_now')" tone="success" icon="heroicon-o-check-circle" />
                </div>
                <p class="gv-channel-help">
                    {{ $isDatabaseDriver ? __('security.sessions_empty_db') : __('security.sessions_non_db_driver') }}
                </p>
            </div>
        </div>
    @else
        <div class="gv-sessions-list" role="list">
            @foreach ($sessions as $device)
                <div class="gv-channel-box gv-session-row" role="listitem">
                    <div class="gv-session-main">
                        <span class="gv-session-device-icon" aria-hidden="true">
                            <x-filament::icon :icon="$device['icon']" class="gv-channel-icon" />
                        </span>
                        <div class="gv-session-meta">
                            <div class="gv-session-title-row">
                                <strong class="gv-channel-title">{{ $device['label'] }}</strong>
                                @if ($device['is_current'])
                                    <x-ui.badge :label="__('security.this_device')" tone="success" icon="heroicon-o-check-circle" />
                                @endif
                            </div>
                            <p class="gv-channel-help">
                                <span>{{ __('security.session_ip_label', ['ip' => $device['masked_ip']]) }}</span>
                                <span aria-hidden="true"> · </span>
                                <span title="{{ $device['last_active_at'] }}">
                                    {{ __('security.last_active_label', ['time' => $device['last_active_relative']]) }}
                                </span>
                            </p>
                        </div>
                    </div>
                    @if (! $device['is_current'])
                        <div class="gv-session-actions">
                            <x-filament::button
                                color="danger"
                                outlined
                                size="xs"
                                icon="heroicon-o-arrow-right-start-on-rectangle"
                                wire:click="mountAction('revokeSingleSession', { token: '{{ $device['token'] }}' })"
                            >
                                {{ __('security.revoke_device') }}
                            </x-filament::button>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    @if ($recentEvents !== [])
        <div class="gv-sessions-history">
            <h4 class="gv-sessions-subheading">{{ __('security.recent_security_activity') }}</h4>
            <div class="gv-sessions-events" role="list">
                @foreach ($recentEvents as $item)
                    <div class="gv-session-event-row" role="listitem">
                        <div class="gv-session-event-left">
                            <x-ui.badge :label="$item['label']" :tone="$item['tone']" />
                            <span class="gv-session-event-detail">{{ $item['detail'] }}</span>
                        </div>
                        <time class="gv-session-event-time" title="{{ $item['time'] }}">
                            {{ $item['time'] }}
                        </time>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
