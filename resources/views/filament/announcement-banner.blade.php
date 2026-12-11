@php
    $expectedSurface = $surface ?? 'admin';
    $activePanelId = \Filament\Facades\Filament::getCurrentPanel()?->getId();
    $announcement = (auth()->check() && $activePanelId === $expectedSurface)
        ? app(\App\Services\SystemAnnouncement::class)->activeForSurface($expectedSurface)
        : null;
@endphp
@if ($announcement !== null)
    <div
        class="gv-announcement gv-announcement-{{ $announcement['tone'] }}"
        role="status"
        @if ($announcement['dismissible'])
            x-data="{
                key: @js($announcement['dismiss_key']),
                dismissed: false,
                init() {
                    try { this.dismissed = window.localStorage.getItem(this.key) === '1'; } catch (e) {}
                },
                dismiss() {
                    this.dismissed = true;
                    try { window.localStorage.setItem(this.key, '1'); } catch (e) {}
                }
            }"
            x-show="! dismissed"
        @endif
    >
        <div class="gv-announcement-main">
            <span class="gv-announcement-icon" aria-hidden="true">
                <x-filament::icon :icon="$announcement['icon']" />
            </span>
            <div class="gv-announcement-copy">
                @if ($announcement['title'] !== '')
                    <strong class="gv-announcement-title">{{ $announcement['title'] }}</strong>
                @endif
                @if ($announcement['body'] !== '')
                    <span class="gv-announcement-body">{{ $announcement['body'] }}</span>
                @endif
                @if ($announcement['link_url'] !== null && $announcement['link_label'] !== null)
                    <a
                        href="{{ $announcement['link_url'] }}"
                        class="gv-announcement-link"
                        @if (str_starts_with($announcement['link_url'], 'http')) target="_blank" rel="noopener noreferrer" @endif
                    >
                        {{ $announcement['link_label'] }} →
                    </a>
                @endif
            </div>
        </div>
        @if ($announcement['dismissible'])
            <button
                type="button"
                class="gv-announcement-close"
                x-on:click="dismiss()"
                aria-label="{{ __('fields.announcement_dismiss') }}"
                title="{{ __('fields.announcement_dismiss') }}"
            >
                <x-filament::icon icon="heroicon-o-x-mark" />
            </button>
        @endif
    </div>
@endif
