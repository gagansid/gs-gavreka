// Filament's date picker only opens from its text trigger; the calendar icon (suffix/prefix) sits outside the
// Alpine component. Clicking the icon opens the panel after the component's click.outside handler has run.
document.addEventListener('click', event => {
    const icon = event.target?.closest?.('.fi-input-wrp-suffix, .fi-input-wrp-prefix');
    const trigger = icon?.closest('.fi-input-wrp')?.querySelector('.fi-fo-date-time-picker-trigger');
    if (!trigger || trigger.closest('.fi-disabled') || trigger.hasAttribute('disabled')) return;
    setTimeout(() => { trigger.click(); trigger.focus?.(); });
});
