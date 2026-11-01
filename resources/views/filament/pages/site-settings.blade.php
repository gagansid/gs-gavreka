<x-filament-panels::page>
    {{-- One card: sections are header/body groups, the footer holds the only save action. --}}
    <form wire:submit="save" class="gv-settings-form" novalidate>
        {{ $this->form }}
        <div class="gv-form-actions">
            <x-filament::button type="submit" wire:target="save" wire:loading.attr="disabled">{{ __('admin.save') }}</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
