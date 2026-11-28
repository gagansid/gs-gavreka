// Filament's date picker only opens from its text trigger; the calendar icon (suffix/prefix) sits outside the
// Alpine component. Clicking the icon toggles the panel cleanly without reopening an already open panel.
document.addEventListener('click', event => {
    if (event.target?.closest?.('button, a')) return;
    const icon = event.target?.closest?.('.fi-input-wrp-suffix, .fi-input-wrp-prefix');
    const wrapper = icon?.closest('.fi-input-wrp');
    const trigger = wrapper?.querySelector('.fi-fo-date-time-picker-trigger');
    if (!trigger || trigger.closest('.fi-disabled') || trigger.hasAttribute('disabled')) return;
    const panel = wrapper.querySelector('.fi-fo-date-time-picker-panel');
    if (panel && panel.style?.display !== 'none' && panel.offsetParent !== null) return;
    setTimeout(() => { trigger.click(); trigger.focus?.(); });
});
