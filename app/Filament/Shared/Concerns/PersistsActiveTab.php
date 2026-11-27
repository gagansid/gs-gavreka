<?php

namespace App\Filament\Shared\Concerns;

use Filament\Support\Components\Attributes\Unexposed;

/**
 * Keeps the active ListRecords tab in the server session so browser reloads stay on
 * the selected tab without polluting the address bar with query parameters.
 */
trait PersistsActiveTab
{
    protected function activeTabSessionKey(): string
    {
        return 'gavreka.active_tab.'.static::class;
    }

    protected function loadDefaultActiveTab(): void
    {
        if (filled($this->activeTab)) {
            return;
        }

        $tabs = $this->getCachedTabs();
        if ($tabs === []) {
            return;
        }

        $requested = request()->query('tab');
        if (is_string($requested) && array_key_exists($requested, $tabs)) {
            $this->activeTab = $requested;
            session()->put($this->activeTabSessionKey(), $requested);

            return;
        }

        $saved = session()->get($this->activeTabSessionKey());
        if (is_string($saved) && array_key_exists($saved, $tabs)) {
            $this->activeTab = $saved;

            return;
        }

        parent::loadDefaultActiveTab();
    }

    #[Unexposed]
    public function updatedActiveTab(): void
    {
        parent::updatedActiveTab();

        if (filled($this->activeTab) && array_key_exists($this->activeTab, $this->getCachedTabs())) {
            session()->put($this->activeTabSessionKey(), $this->activeTab);
        }
    }
}
