// Prevent Filament Select and DateTimePicker panels from clipping inside scrollable/overflow containers
// (modals with internal scroll, table filter panels, table repeaters, and cards) while preserving in-DOM
// focus trapping (Alpine x-trap) and Filament's own Floating UI flip/shift behavior.
const CLIP_OVERFLOW = new Set(['hidden', 'auto', 'scroll', 'clip']);
const CLIP_SELECTOR = '.fi-modal, .fi-modal-content, .fi-modal-window, .fi-ta-ctn, .fi-ta-filters, .fi-fo-table-repeater';
const observedDatePanels = new WeakSet();
const activeDatePanels = new Set();

const hasClippingAncestor = (el) => {
    let node = el?.parentElement;
    while (node && node !== document.body && node !== document.documentElement) {
        if (node.matches?.(CLIP_SELECTOR)) {
            return true;
        }
        const style = typeof window !== 'undefined' ? window.getComputedStyle?.(node) : null;
        if (
            style &&
            (CLIP_OVERFLOW.has(style.overflow) ||
                CLIP_OVERFLOW.has(style.overflowY) ||
                CLIP_OVERFLOW.has(style.overflowX))
        ) {
            return true;
        }
        node = node.parentElement;
    }

    return false;
};

// Filament's Select uses Floating UI `strategy: 'fixed'` whenever an ancestor has `.fi-fixed-positioning-context`
// and no ancestor has `.fi-absolute-positioning-context`. Modals carry `.fi-absolute-positioning-context` by default,
// which causes `.fi-modal-content { overflow-y: auto }` and `.fi-modal-window { overflow: hidden }` to clip selects.
const prepareSelectContext = (selectRoot) => {
    if (!selectRoot || !hasClippingAncestor(selectRoot)) return;
    let node = selectRoot.parentElement;
    while (node && node !== document.body && node !== document.documentElement) {
        if (node.classList?.contains('fi-absolute-positioning-context')) {
            node.classList.remove('fi-absolute-positioning-context');
        }
        node = node.parentElement;
    }
    selectRoot.classList?.add('fi-fixed-positioning-context');
};

const syncPositioningContexts = (root = document) => {
    root?.querySelectorAll?.('.fi-modal.fi-absolute-positioning-context')?.forEach((modal) => {
        modal.classList.remove('fi-absolute-positioning-context');
        modal.classList.add('fi-fixed-positioning-context');
    });
    root?.querySelectorAll?.(
        '.fi-modal .fi-select-input, .fi-ta-ctn .fi-select-input, .fi-ta-filters .fi-select-input, .fi-fo-table-repeater .fi-select-input',
    )?.forEach((selectRoot) => prepareSelectContext(selectRoot));
};

const positionDatePanel = (panel) => {
    if (!panel || !panel.isConnected) {
        activeDatePanels.delete(panel);

        return;
    }
    const display = typeof window !== 'undefined' ? window.getComputedStyle?.(panel)?.display : panel.style?.display;
    if (display === 'none') {
        delete panel.dataset.gvFixedPos;
        activeDatePanels.delete(panel);

        return;
    }
    if (!hasClippingAncestor(panel)) return;

    const picker = panel.closest?.('.fi-fo-date-time-picker');
    const trigger = picker?.querySelector?.('.fi-fo-date-time-picker-trigger') || picker;
    if (!trigger?.getBoundingClientRect) return;

    const rect = trigger.getBoundingClientRect();
    const gap = 8;
    const width = panel.offsetWidth || 280;
    const height = panel.offsetHeight || 300;
    const vw = window.innerWidth || 1280;
    const vh = window.innerHeight || 800;

    let top = rect.bottom + gap;
    if (top + height > vh - gap && rect.top - gap - height >= gap) {
        top = rect.top - gap - height;
    } else {
        top = Math.max(gap, Math.min(top, vh - height - gap));
    }
    const left = Math.max(gap, Math.min(rect.left, vw - width - gap));

    const roundedLeft = Math.round(left);
    const roundedTop = Math.round(top);
    const key = `${roundedLeft},${roundedTop}`;

    activeDatePanels.add(panel);
    if (panel.dataset.gvFixedPos === key && panel.style.position === 'fixed') return;

    panel.dataset.gvFixedPos = key;
    panel.style.position = 'fixed';
    panel.style.left = `${roundedLeft}px`;
    panel.style.top = `${roundedTop}px`;
};

const observeDatePicker = (picker) => {
    const panel = picker?.querySelector?.('.fi-fo-date-time-picker-panel');
    if (!panel || !hasClippingAncestor(panel)) return;

    if (!observedDatePanels.has(panel) && typeof MutationObserver !== 'undefined') {
        observedDatePanels.add(panel);
        const observer = new MutationObserver(() => positionDatePanel(panel));
        observer.observe(panel, { attributes: true, attributeFilter: ['style', 'class'] });
    }
    if (typeof requestAnimationFrame === 'function') {
        requestAnimationFrame(() => positionDatePanel(panel));
    } else {
        positionDatePanel(panel);
    }
};

const onInteraction = (event) => {
    const target = event?.target;
    const selectRoot = target?.closest?.('.fi-select-input');
    if (selectRoot) {
        prepareSelectContext(selectRoot);
    }

    const picker =
        target?.closest?.('.fi-fo-date-time-picker') ||
        target?.closest?.('.fi-input-wrp')?.querySelector?.('.fi-fo-date-time-picker');
    if (picker) {
        observeDatePicker(picker);
    }
};

const repositionActiveDatePanels = () => {
    if (!activeDatePanels.size) return;
    activeDatePanels.forEach((panel) => positionDatePanel(panel));
};

document.addEventListener('pointerdown', onInteraction, true);
document.addEventListener('mousedown', onInteraction, true);
document.addEventListener('click', onInteraction, true);
document.addEventListener('keydown', onInteraction, true);
document.addEventListener('focusin', onInteraction, true);

// Reposition any open dropdown once a modal finishes its enter scale/translate animation.
document.addEventListener(
    'transitionend',
    (event) => {
        if (!event?.target?.classList?.contains?.('fi-modal-window')) return;
        const hasOpenSelect = event.target.querySelector?.('.fi-select-input .fi-dropdown-panel[style*="display: block"]');
        if (hasOpenSelect && typeof window !== 'undefined' && typeof Event === 'function') {
            window.dispatchEvent(new Event('resize'));
        }
        repositionActiveDatePanels();
    },
    true,
);

if (typeof window !== 'undefined') {
    window.addEventListener('scroll', repositionActiveDatePanels, true);
    window.addEventListener('resize', repositionActiveDatePanels);
}

const registerLivewireHooks = () => {
    if (typeof window === 'undefined' || !window.Livewire?.hook) return;
    if (window.__gvDropdownHooked) return;
    window.__gvDropdownHooked = true;
    window.Livewire.hook('morph.updated', ({ el }) => {
        if (el?.classList?.contains?.('fi-modal')) {
            el.classList.remove('fi-absolute-positioning-context');
            el.classList.add('fi-fixed-positioning-context');
        }
        syncPositioningContexts(el);
    });
};

document.addEventListener('livewire:init', () => {
    registerLivewireHooks();
    syncPositioningContexts();
});
document.addEventListener('livewire:navigated', () => {
    registerLivewireHooks();
    syncPositioningContexts();
});

registerLivewireHooks();
syncPositioningContexts();
