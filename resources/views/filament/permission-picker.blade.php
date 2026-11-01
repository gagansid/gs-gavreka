{{--
    Grouped permission picker (docs/ADMIN-UI-STANDARD.md § Role & Permission).
    - Global "select all" covers every editable permission, not only the search results.
    - Module "select all" covers that module only. Search never removes hidden selections.
    - Locked permissions (not held by the editor) are shown disabled and never toggled here;
      PermissionGrants::sync() enforces the same rule on the server.
--}}
@php
    $moduleOrder = ['dashboard', 'posts', 'projects', 'pages', 'media', 'taxonomy', 'statuses', 'publication', 'messages', 'users', 'access', 'audit', 'settings'];
    $actionOrder = ['access', 'view', 'view_all', 'create', 'update', 'delete', 'restore', 'force_delete', 'submit', 'review', 'publish'];
    $disabled = $isDisabled();
    $groups = [];
    foreach ($getOptions() as $id => $name) {
        $module = explode('.', $name)[0];
        $action = substr($name, strlen($module) + 1);
        $groups[$module][] = [
            'id' => (string) $id,
            'name' => $name,
            'label' => __('permissions.'.$action),
            'locked' => $disabled || $field->isOptionDisabled($id, $name),
            'sort' => ($index = array_search($action, $actionOrder, true)) === false ? 100 : $index,
        ];
    }
    $position = fn (string $module) => ($index = array_search($module, $moduleOrder, true)) === false ? 99 : $index;
    uksort($groups, fn ($a, $b) => $position($a) <=> $position($b));
    $groups = collect($groups)->map(fn ($items, $module) => [
        'module' => $module,
        'label' => __('modules.'.$module),
        'items' => collect($items)->sortBy('sort')->values()->all(),
    ])->values()->all();
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        class="gv-permissions"
        x-data="{
            state: $wire.entangle(@js($getStatePath())),
            search: '',
            groups: @js($groups),
            selected() { return Array.isArray(this.state) ? this.state.map(String) : [] },
            all() { return this.groups.flatMap(g => g.items) },
            ids(items) { return items.map(i => i.id) },
            editable(items) { return items.filter(i => ! i.locked).map(i => i.id) },
            count(items) { const s = this.selected(); return items.filter(i => s.includes(i.id)).length },
            checked(items) { return items.length > 0 && this.count(items) === items.length },
            partial(items) { const c = this.count(items); return c > 0 && c < items.length },
            toggle(items, on) {
                const ids = this.editable(items);
                const s = this.selected();
                this.state = on ? [...new Set([...s, ...ids])] : s.filter(id => ! ids.includes(id));
            },
            query() { return this.search.trim().toLowerCase() },
            groupHit(group) { return (group.label + ' ' + group.module).toLowerCase().includes(this.query()) },
            itemVisible(group, item) { return this.query() === '' || this.groupHit(group) || (item.label + ' ' + item.name).toLowerCase().includes(this.query()) },
            groupVisible(group) { return group.items.some(item => this.itemVisible(group, item)) },
            visibleGroups() { return this.groups.filter(g => this.groupVisible(g)) },
        }"
    >
        <div class="gv-permission-toolbar">
            <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass" class="gv-permission-search">
                <x-filament::input type="search" x-model.debounce.200ms="search" :placeholder="__('admin.permission_search')" :aria-label="__('admin.permission_search')" />
            </x-filament::input.wrapper>

            <label class="gv-permission-check gv-permission-all">
                <input type="checkbox" class="fi-checkbox-input" @disabled($disabled)
                    x-bind:checked="checked(all())" x-effect="$el.indeterminate = partial(all())"
                    x-on:change="toggle(all(), $event.target.checked)">
                <span>{{ __('ui.select_all') }}</span>
                <small x-text="@js(__('admin.permission_selected')).replace(':count', count(all())).replace(':total', all().length)"></small>
            </label>
        </div>

        <p class="gv-permission-empty" x-show="visibleGroups().length === 0" x-cloak>{{ __('admin.permission_empty') }}</p>

        <div class="gv-permission-groups">
            <template x-for="group in groups" x-bind:key="group.module">
                <section class="gv-permission-group" x-show="groupVisible(group)">
                    <header>
                        <strong x-text="group.label"></strong>
                        <span class="gv-permission-count" x-text="count(group.items) + '/' + group.items.length"></span>
                        <label class="gv-permission-check">
                            <input type="checkbox" class="fi-checkbox-input" @disabled($disabled)
                                x-bind:disabled="editable(group.items).length === 0"
                                x-bind:checked="checked(group.items)" x-effect="$el.indeterminate = partial(group.items)"
                                x-on:change="toggle(group.items, $event.target.checked)"
                                x-bind:aria-label="@js(__('ui.select_all')) + ' — ' + group.label">
                            <span>{{ __('ui.select_all') }}</span>
                        </label>
                    </header>
                    <div class="gv-permission-options">
                        <template x-for="item in group.items" x-bind:key="item.id">
                            <label class="gv-permission-check" x-show="itemVisible(group, item)"
                                x-bind:class="{ 'gv-locked': item.locked }" x-bind:title="item.locked ? @js(__('admin.permission_locked')) : item.name">
                                <input type="checkbox" class="fi-checkbox-input" x-bind:value="item.id" x-model="state" x-bind:disabled="item.locked">
                                <span x-text="item.label"></span>
                                <x-filament::icon icon="heroicon-o-lock-closed" class="gv-permission-lock" x-show="item.locked" />
                            </label>
                        </template>
                    </div>
                </section>
            </template>
        </div>
    </div>
</x-dynamic-component>
