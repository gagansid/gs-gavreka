// Desktop sidebar preference is local to this browser; no server data is mutated.
const key = 'gavreka.sidebar.width';
let preferred = 252;
try { const saved = Number(localStorage.getItem(key)); if (saved >= 200) preferred = saved; } catch {}
const bounds = () => ({ min: 200, max: Math.floor(window.innerWidth * .25) });
const apply = () => {
    const { min, max } = bounds();
    const width = Math.max(min, Math.min(preferred, max));
    document.body.style.setProperty('--sidebar-width', window.innerWidth >= 1024 ? `${width}px` : 'min(280px, 85vw)');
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
document.addEventListener('livewire:navigated', init);
init();
