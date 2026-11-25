<div class="gv-channel-body">
    <div class="gv-channel-head">
        <div class="gv-channel-title">
            <x-filament::icon :icon="$icon" class="gv-channel-icon" />
            <strong>{{ $title }}</strong>
        </div>
        <x-ui.badge :label="$badgeLabel" :tone="$badgeTone" :icon="$badgeIcon" />
    </div>
    <p class="gv-channel-value">{{ $value ?: __('security.not_set') }}</p>
    @if (filled($helper))
        <p class="gv-channel-help">{{ $helper }}</p>
    @endif
</div>
