// Desktop sidebar preference is local to this browser; no server data is mutated.
const key = 'gavreka.sidebar.width';
let preferred = 252;
try { const saved = Number(localStorage.getItem(key)); if (saved >= 200) preferred = saved; } catch {}
const bounds = () => ({ min: 200, max: Math.floor(window.innerWidth * .25) });
let widthStyle;
let savedScrollTop = 0;
const persistWidth = value => {
    if (!document.head || !document.createElement) return;
    if (!widthStyle || !widthStyle.isConnected) {
        widthStyle = document.getElementById?.('gv-sidebar-width') || document.createElement('style');
        widthStyle.id = 'gv-sidebar-width';
        if (!widthStyle.isConnected) document.head.appendChild(widthStyle);
    }
    widthStyle.textContent = `:root{--sidebar-width:${value}}`;
};
const readCollapsedGroups = () => {
    try {
        const parsed = JSON.parse(localStorage.getItem('filament:sidebar:collapsed_groups') || '[]');
        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
};
const restoreScroll = () => {
    const nav = document.querySelector?.('.fi-main-sidebar .fi-sidebar-nav');
    if (nav && savedScrollTop) nav.scrollTop = savedScrollTop;
};
const apply = () => {
    const { min, max } = bounds();
    const width = Math.max(min, Math.min(preferred, max));
    const value = window.innerWidth >= 1024 ? `${width}px` : 'min(280px, 85vw)';
    persistWidth(value);
    document.body.style.setProperty('--sidebar-width', value);
    document.querySelectorAll('.gv-sidebar-resize').forEach(handle => {
        handle.setAttribute('aria-valuemin', min);
        handle.setAttribute('aria-valuemax', max);
        handle.setAttribute('aria-valuenow', width);
    });
};
const save = () => { try { localStorage.setItem(key, String(preferred)); } catch {} };
function init() {
    apply();
    document.querySelectorAll('.gv-sidebar-resize').forEach(handle => {
        if (handle.dataset.ready) return;
        handle.dataset.ready = 'true';
        handle.addEventListener('pointerdown', e => {
            if (e.button !== 0 || window.innerWidth < 1024) return;
            e.preventDefault(); handle.setPointerCapture(e.pointerId);
            document.body.classList.add('gv-resizing');
        });
        handle.addEventListener('pointermove', e => {
            if (!handle.hasPointerCapture(e.pointerId)) return;
            const { min, max } = bounds();
            preferred = Math.max(min, Math.min(e.clientX, max)); apply();
        });
        const stop = () => { document.body.classList.remove('gv-resizing'); save(); };
        handle.addEventListener('pointerup', e => { if (handle.hasPointerCapture(e.pointerId)) handle.releasePointerCapture(e.pointerId); stop(); });
        handle.addEventListener('lostpointercapture', stop);
        handle.addEventListener('pointercancel', stop);
        handle.addEventListener('keydown', e => {
            if (!['ArrowLeft','ArrowRight','Home','End'].includes(e.key)) return;
            e.preventDefault(); const {min,max}=bounds();
            preferred = e.key === 'Home' ? min : e.key === 'End' ? max : Math.max(min, Math.min(preferred + (e.key === 'ArrowRight' ? 16 : -16), max));
            apply(); save();
        });
        handle.addEventListener('dblclick', () => { preferred=252; apply(); save(); });
    });
}
window.addEventListener('resize', apply);
document.addEventListener('livewire:navigate', () => {
    const nav = document.querySelector?.('.fi-main-sidebar .fi-sidebar-nav');
    if (nav) savedScrollTop = nav.scrollTop;
});
document.addEventListener('livewire:navigating', event => {
    const nav = document.querySelector?.('.fi-main-sidebar .fi-sidebar-nav');
    if (nav) savedScrollTop = nav.scrollTop;
    const isDesktop = window.innerWidth >= 1024;
    const wasOpen = isDesktop && Boolean(
        window.Alpine?.store?.('sidebar')?.isOpen
        ?? document.querySelector?.('#fi-main-sidebar')?.classList?.contains('fi-sidebar-open')
    );
    const collapsedGroups = readCollapsedGroups();
    event?.detail?.onSwap?.(() => {
        apply();
        const sidebar = document.querySelector?.('#fi-main-sidebar');
        if (sidebar && isDesktop) {
            sidebar.removeAttribute('x-cloak');
            sidebar.classList.toggle('fi-sidebar-open', wasOpen);
            document.querySelector?.('.fi-main-ctn')?.classList?.toggle('fi-main-ctn-sidebar-open', wasOpen);
        }
        if (sidebar && wasOpen && collapsedGroups.length) {
            sidebar.querySelectorAll?.('.fi-sidebar-group').forEach(group => {
                if (!collapsedGroups.includes(group.dataset?.groupLabel)) return;
                group.classList.add('fi-collapsed');
                const items = group.querySelector?.('.fi-sidebar-group-items');
                if (items) items.style.display = 'none';
            });
        }
        restoreScroll();
    });
});
document.addEventListener('livewire:navigated', () => {
    init();
    restoreScroll();
});
init();
