import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const source = readFileSync(new URL('../../resources/js/dropdown-escape.js', import.meta.url), 'utf8');

function createClassList(initial = []) {
    const set = new Set(initial);
    return {
        add: (...names) => names.forEach((n) => set.add(n)),
        remove: (...names) => names.forEach((n) => set.delete(n)),
        contains: (name) => set.has(name),
    };
}

function createNode(classes = [], parent = null, extras = {}) {
    const classList = createClassList(classes);
    return {
        classList,
        parentElement: parent,
        isConnected: true,
        dataset: {},
        style: {},
        matches: (selector) =>
            selector
                .split(',')
                .map((s) => s.trim())
                .some((s) => s.startsWith('.') && classList.contains(s.slice(1))),
        closest(selector) {
            let cur = this;
            while (cur) {
                if (cur.matches?.(selector)) return cur;
                cur = cur.parentElement;
            }
            return null;
        },
        querySelector: () => null,
        querySelectorAll: () => [],
        ...extras,
    };
}

function boot({ modals = [], innerHeight = 800, innerWidth = 1280 } = {}) {
    const docListeners = new Map();
    const winListeners = new Map();
    const observers = [];
    const body = createNode(['fi-body']);

    const doc = {
        body,
        documentElement: createNode([]),
        addEventListener: (type, fn) => {
            if (!docListeners.has(type)) docListeners.set(type, []);
            docListeners.get(type).push(fn);
        },
        querySelectorAll: (selector) => {
            if (selector.includes('.fi-modal.fi-absolute-positioning-context')) {
                return modals.filter((m) => m.classList.contains('fi-absolute-positioning-context'));
            }
            return [];
        },
    };

    const win = {
        innerHeight,
        innerWidth,
        addEventListener: (type, fn) => {
            if (!winListeners.has(type)) winListeners.set(type, []);
            winListeners.get(type).push(fn);
        },
        dispatchEvent: () => {},
        getComputedStyle: (el) => ({
            overflow: el._overflow ?? 'visible',
            overflowY: el._overflowY ?? 'visible',
            overflowX: el._overflowX ?? 'visible',
            display: el.style?.display ?? 'block',
        }),
    };

    class FakeMutationObserver {
        constructor(cb) {
            this.cb = cb;
            observers.push(this);
        }
        observe() {}
    }

    vm.runInNewContext(source, {
        document: doc,
        window: win,
        MutationObserver: FakeMutationObserver,
        requestAnimationFrame: (fn) => fn(),
        Event: class FakeEvent {},
    });

    return {
        body,
        dispatchDoc: (type, event) => (docListeners.get(type) ?? []).forEach((fn) => fn(event)),
        dispatchWin: (type, event) => (winListeners.get(type) ?? []).forEach((fn) => fn(event)),
        triggerObservers: () => observers.forEach((o) => o.cb()),
    };
}

test('modal selects switch from absolute to fixed positioning context before opening', () => {
    const modal = createNode(['fi-modal', 'fi-absolute-positioning-context']);
    const modalContent = createNode(['fi-modal-content'], modal, { _overflowY: 'auto' });
    const selectRoot = createNode(['fi-select-input'], modalContent);
    const selectBtn = createNode(['fi-select-input-btn'], selectRoot);

    const env = boot({ modals: [] });
    modal.parentElement = env.body;

    env.dispatchDoc('pointerdown', { target: selectBtn });

    assert.equal(modal.classList.contains('fi-absolute-positioning-context'), false);
    assert.equal(selectRoot.classList.contains('fi-fixed-positioning-context'), true);
});

test('selects outside clipping containers keep default absolute positioning', () => {
    const env = boot();
    const form = createNode(['gv-record-form'], env.body);
    const selectRoot = createNode(['fi-select-input'], form);
    const selectBtn = createNode(['fi-select-input-btn'], selectRoot);

    env.dispatchDoc('pointerdown', { target: selectBtn });

    assert.equal(selectRoot.classList.contains('fi-fixed-positioning-context'), false);
});

test('date picker panels inside modals use fixed viewport coordinates and flip when space below is tight', () => {
    const env = boot({ innerHeight: 500, innerWidth: 1024 });
    const modal = createNode(['fi-modal'], env.body);
    const modalContent = createNode(['fi-modal-content'], modal, { _overflowY: 'auto' });

    const trigger = createNode(['fi-fo-date-time-picker-trigger'], null, {
        getBoundingClientRect: () => ({ left: 200, top: 380, bottom: 412, right: 480 }),
    });
    const panel = createNode(['fi-fo-date-time-picker-panel'], null, {
        offsetWidth: 280,
        offsetHeight: 260,
        style: { display: 'block' },
    });
    const picker = createNode(['fi-fo-date-time-picker'], modalContent, {
        querySelector: (s) => {
            if (s === '.fi-fo-date-time-picker-panel') return panel;
            if (s === '.fi-fo-date-time-picker-trigger') return trigger;
            return null;
        },
    });
    trigger.parentElement = picker;
    panel.parentElement = picker;

    env.dispatchDoc('click', { target: trigger });

    assert.equal(panel.style.position, 'fixed');
    assert.equal(panel.style.left, '200px');
    // 412 + 8 + 260 > 492, so it flips above trigger: 380 - 8 - 260 = 112px
    assert.equal(panel.style.top, '112px');
});
