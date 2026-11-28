import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const source = readFileSync(new URL('../../resources/js/unsaved-changes-modal.js', import.meta.url), 'utf8');

function createClassList(initial = []) {
    const set = new Set(initial);
    return {
        add: (...names) => names.forEach((n) => set.add(n)),
        remove: (...names) => names.forEach((n) => set.delete(n)),
        contains: (name) => set.has(name),
    };
}

function createElement(id = '', classes = [], attrs = {}) {
    const listeners = new Map();
    const classList = createClassList(classes);
    const children = [];
    const el = {
        id,
        classList,
        hidden: Boolean(attrs.hidden),
        textContent: '',
        dataset: { ...(attrs.dataset ?? {}) },
        attributes: { ...(attrs.attributes ?? {}) },
        focused: false,
        isConnected: true,
        offsetWidth: 440,
        appendChild(child) {
            child.parentElement = el;
            children.push(child);
            return child;
        },
        contains(target) {
            if (target === el) return true;
            return children.some((c) => c.contains?.(target));
        },
        addEventListener(type, fn) {
            if (!listeners.has(type)) listeners.set(type, []);
            listeners.get(type).push(fn);
        },
        dispatch(type, event = {}) {
            const ev = {
                target: el,
                defaultPrevented: false,
                stopped: false,
                preventDefault() {
                    this.defaultPrevented = true;
                },
                stopPropagation() {
                    this.stopped = true;
                },
                stopImmediatePropagation() {
                    this.stopped = true;
                },
                ...event,
            };
            (listeners.get(type) ?? []).forEach((fn) => fn(ev));
            return ev;
        },
        setAttribute(name, val) {
            this.attributes[name] = String(val);
        },
        removeAttribute(name) {
            delete this.attributes[name];
        },
        getAttribute(name) {
            return this.attributes[name] ?? null;
        },
        hasAttribute(name) {
            return Object.prototype.hasOwnProperty.call(this.attributes, name);
        },
        focus() {
            this.focused = true;
            if (el._doc) el._doc.activeElement = el;
        },
        querySelector(sel) {
            if (sel === '[data-gv-confirm-dialog]') return children.find((c) => c.id === 'dialog') ?? null;
            if (sel === '#gv-unsaved-modal-body') return el._bodyEl ?? null;
            if (sel === '[data-gv-confirm-cancel]') return el._cancelBtn ?? null;
            if (sel === '[data-gv-confirm-ok]') return el._okBtn ?? null;
            return null;
        },
    };
    return el;
}

function boot() {
    const docListeners = new Map();
    const winListeners = new Map();
    const navigatedUrls = [];
    const assignedUrls = [];

    const docElement = createElement('html');
    const backdrop = createElement('gv-unsaved-modal', ['gv-confirm-backdrop'], {
        hidden: true,
        dataset: { defaultBody: 'Default unsaved message' },
    });
    const dialog = createElement('dialog', ['gv-confirm-dialog']);
    const bodyEl = createElement('gv-unsaved-modal-body', ['gv-confirm-body']);
    const cancelBtn = createElement('cancel-btn', ['gv-confirm-btn-cancel']);
    const okBtn = createElement('ok-btn', ['gv-confirm-btn-ok']);
    dialog.appendChild(bodyEl);
    dialog.appendChild(cancelBtn);
    dialog.appendChild(okBtn);
    backdrop.appendChild(dialog);
    backdrop._bodyEl = bodyEl;
    backdrop._cancelBtn = cancelBtn;
    backdrop._okBtn = okBtn;

    const doc = {
        documentElement: docElement,
        activeElement: null,
        getElementById: (id) => (id === 'gv-unsaved-modal' ? backdrop : null),
        addEventListener: (type, fn) => {
            if (!docListeners.has(type)) docListeners.set(type, []);
            docListeners.get(type).push(fn);
        },
        removeEventListener: (type, fn) => {
            const list = docListeners.get(type) ?? [];
            const idx = list.indexOf(fn);
            if (idx >= 0) list.splice(idx, 1);
        },
    };
    cancelBtn._doc = doc;
    okBtn._doc = doc;

    const win = {
        jsMd5: (str) => `hash:${str}`,
        location: {
            href: 'http://127.0.0.1:8026/admin/client-projects/123/edit',
            assign: (url) => assignedUrls.push(url),
        },
        history: {
            state: { idx: 1 },
            pushed: [],
            pushState(state, title, url) {
                this.pushed.push({ state, title, url });
                win.location.href = url;
            },
        },
        Livewire: {
            navigate: (url) => {
                navigatedUrls.push(url);
                // Simulate Livewire dispatching livewire:navigate again during navigation.
                const ev = {
                    detail: { url },
                    defaultPrevented: false,
                    preventDefault() {
                        this.defaultPrevented = true;
                    },
                };
                (docListeners.get('livewire:navigate') ?? []).forEach((fn) => fn(ev));
            },
        },
        addEventListener: (type, fn) => {
            if (!winListeners.has(type)) winListeners.set(type, []);
            winListeners.get(type).push(fn);
        },
        removeEventListener: (type, fn) => {
            const list = winListeners.get(type) ?? [];
            const idx = list.indexOf(fn);
            if (idx >= 0) list.splice(idx, 1);
        },
    };

    vm.runInNewContext(source, {
        window: win,
        document: doc,
        requestAnimationFrame: (fn) => fn(),
        setTimeout: (fn) => {
            void fn;
            return 1;
        },
        clearTimeout: () => {},
    });

    const dispatchDoc = (type, event = {}) => {
        const ev = {
            defaultPrevented: false,
            stopped: false,
            preventDefault() {
                this.defaultPrevented = true;
            },
            stopPropagation() {
                this.stopped = true;
            },
            ...event,
        };
        (docListeners.get(type) ?? []).forEach((fn) => fn(ev));
        return ev;
    };

    const dispatchWin = (type, event = {}) => {
        const ev = {
            defaultPrevented: false,
            stopped: false,
            preventDefault() {
                this.defaultPrevented = true;
            },
            stopPropagation() {
                this.stopped = true;
            },
            stopImmediatePropagation() {
                this.stopped = true;
            },
            ...event,
        };
        (winListeners.get(type) ?? []).forEach((fn) => fn(ev));
        return ev;
    };

    return {
        win,
        doc,
        docElement,
        backdrop,
        dialog,
        bodyEl,
        cancelBtn,
        okBtn,
        navigatedUrls,
        assignedUrls,
        dispatchDoc,
        dispatchWin,
    };
}

test('dirty SPA navigation opens locked modal, blocks backdrop click and Escape, and stays on Cancel', async () => {
    const env = boot();
    const cleanups = [];
    const wire = {
        data: { title: 'Edited' },
        savedDataHash: 'hash:{"title":"Original"}',
        __instance: {
            effects: {},
            addCleanup: (fn) => cleanups.push(fn),
        },
    };

    env.win.setUpFilamentSpaModeUnsavedDataChangesAlert({
        body: 'Anda memiliki perubahan yang belum disimpan.',
        resolveLivewireComponentUsing: () => ({}),
        $wire: wire,
    });

    const navEvent = env.dispatchDoc('livewire:navigate', { detail: { url: new URL('http://127.0.0.1:8026/admin/client-projects') } });
    assert.equal(navEvent.defaultPrevented, true);
    assert.equal(env.backdrop.hidden, false);
    assert.equal(env.docElement.classList.contains('gv-confirm-open'), true);
    assert.equal(env.bodyEl.textContent, 'Anda memiliki perubahan yang belum disimpan.');

    // Clicking outside the dialog (backdrop) must NOT close the modal and triggers shake feedback.
    const outsidePointer = env.backdrop.dispatch('pointerdown', { target: env.backdrop });
    assert.equal(outsidePointer.defaultPrevented, true);
    assert.equal(env.backdrop.hidden, false);
    assert.equal(env.dialog.classList.contains('gv-confirm-shake'), true);

    // Pressing Escape must NOT close the modal and stops propagation.
    const escEvent = env.dispatchWin('keydown', { key: 'Escape' });
    assert.equal(escEvent.defaultPrevented, true);
    assert.equal(escEvent.stopped, true);
    assert.equal(env.backdrop.hidden, false);

    // Clicking Cancel closes the modal and keeps user on the page.
    env.cancelBtn.dispatch('click');
    await Promise.resolve();
    assert.equal(env.backdrop.hidden, true);
    assert.equal(env.docElement.classList.contains('gv-confirm-open'), false);
    assert.deepEqual(env.navigatedUrls, []);
});

test('clicking OK in locked modal confirms and completes SPA navigation once', async () => {
    const env = boot();
    const wire = {
        data: { title: 'Edited' },
        savedDataHash: 'hash:{"title":"Original"}',
        __instance: {
            effects: {},
            addCleanup: () => {},
        },
    };

    env.win.setUpFilamentSpaModeUnsavedDataChangesAlert({
        body: 'Unsaved changes body',
        resolveLivewireComponentUsing: () => ({}),
        $wire: wire,
    });

    const targetUrl = 'http://127.0.0.1:8026/admin/client-projects';
    const navEvent = env.dispatchDoc('livewire:navigate', { detail: { url: targetUrl } });
    assert.equal(navEvent.defaultPrevented, true);
    assert.equal(env.backdrop.hidden, false);

    env.okBtn.dispatch('click');
    await Promise.resolve();

    assert.equal(env.backdrop.hidden, true);
    assert.deepEqual(env.navigatedUrls, [targetUrl]);
});

test('clean form navigates immediately without opening unsaved changes modal', () => {
    const env = boot();
    const wire = {
        data: { title: 'Unchanged' },
        savedDataHash: 'hash:{"title":"Unchanged"}',
        __instance: {
            effects: {},
            addCleanup: () => {},
        },
    };

    env.win.setUpFilamentSpaModeUnsavedDataChangesAlert({
        body: 'Unsaved changes body',
        resolveLivewireComponentUsing: () => ({}),
        $wire: wire,
    });

    const navEvent = env.dispatchDoc('livewire:navigate', { detail: { url: 'http://127.0.0.1:8026/admin' } });
    assert.equal(navEvent.defaultPrevented, false);
    assert.equal(env.backdrop.hidden, true);
});

test('non-SPA internal link click on dirty form uses locked modal and navigates only after OK', async () => {
    const env = boot();
    const wire = {
        data: { title: 'Edited' },
        savedDataHash: 'hash:{"title":"Original"}',
        __instance: {
            effects: {},
            addCleanup: () => {},
        },
    };

    env.win.setUpFilamentSpaModeUnsavedDataChangesAlert({
        body: 'Confirm leave non-SPA',
        resolveLivewireComponentUsing: () => ({}),
        $wire: wire,
    });

    const anchor = {
        href: 'http://127.0.0.1:8026/admin/posts',
        hasAttribute: () => false,
        getAttribute: (name) => (name === 'href' ? '/admin/posts' : null),
        closest: (sel) => (sel === 'a[href]' ? anchor : null),
    };

    const clickEv = env.dispatchDoc('click', { button: 0, target: anchor });
    assert.equal(clickEv.defaultPrevented, true);
    assert.equal(env.backdrop.hidden, false);
    assert.deepEqual(env.assignedUrls, []);

    env.okBtn.dispatch('click');
    await Promise.resolve();

    assert.equal(env.backdrop.hidden, true);
    assert.deepEqual(env.assignedUrls, ['http://127.0.0.1:8026/admin/posts']);
});

test('cancelling a browser history pop restores the current edit URL in history', async () => {
    const env = boot();
    const wire = {
        data: { title: 'Edited' },
        savedDataHash: 'hash:{"title":"Original"}',
        __instance: {
            effects: {},
            addCleanup: () => {},
        },
    };

    env.win.setUpFilamentSpaModeUnsavedDataChangesAlert({
        body: 'Unsaved changes body',
        resolveLivewireComponentUsing: () => ({}),
        $wire: wire,
    });

    // Browser Back updates location.href before firing livewire:navigate with detail.history = true.
    env.win.location.href = 'http://127.0.0.1:8026/admin/client-projects';
    const navEvent = env.dispatchDoc('livewire:navigate', {
        detail: { url: 'http://127.0.0.1:8026/admin/client-projects', history: true },
    });
    assert.equal(navEvent.defaultPrevented, true);
    assert.equal(env.backdrop.hidden, false);

    env.cancelBtn.dispatch('click');
    await Promise.resolve();

    assert.equal(env.backdrop.hidden, true);
    assert.equal(env.win.location.href, 'http://127.0.0.1:8026/admin/client-projects/123/edit');
    assert.equal(env.win.history.pushed.length, 1);
});

test('mailto, attachment downloads, and wire:navigate.preserve-scroll links bypass non-SPA interception', () => {
    const env = boot();
    const wire = {
        data: { title: 'Edited' },
        savedDataHash: 'hash:{"title":"Original"}',
        __instance: {
            effects: {},
            addCleanup: () => {},
        },
    };

    env.win.setUpFilamentSpaModeUnsavedDataChangesAlert({
        body: 'Unsaved changes body',
        resolveLivewireComponentUsing: () => ({}),
        $wire: wire,
    });

    const cases = [
        { href: 'mailto:hello@gavreka.test', attrs: [] },
        { href: '/client/attachments/01a2/download', attrs: [] },
        { href: '/admin/posts', attrs: [{ name: 'wire:navigate.preserve-scroll' }] },
    ];

    for (const c of cases) {
        const anchor = {
            href: c.href,
            attributes: c.attrs,
            hasAttribute: (name) => c.attrs.some((a) => a.name === name),
            getAttribute: (name) => (name === 'href' ? c.href : null),
            closest: (sel) => (sel === 'a[href]' ? anchor : null),
        };
        const ev = env.dispatchDoc('click', { button: 0, target: anchor });
        assert.equal(ev.defaultPrevented, false);
        assert.equal(env.backdrop.hidden, true);
    }
});
