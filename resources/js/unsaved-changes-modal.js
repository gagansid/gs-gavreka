/*
 * Custom locked confirmation modal for Filament unsaved form changes.
 * Replaces browser window.confirm() on Livewire SPA & in-app link navigation:
 * - Clicking outside the dialog (backdrop) does NOT close it (shakes subtly instead).
 * - Pressing Escape does NOT close it (blocked in capture phase, shakes subtly).
 * - No close (X) button — the user must explicitly choose Cancel or OK.
 * Note: Closing the browser tab or typing a URL in the address bar still relies on
 * the browser's native beforeunload prompt due to browser security restrictions.
 */
(() => {
    if (window.__gvUnsavedChangesModalBooted) {
        return;
    }
    window.__gvUnsavedChangesModalBooted = true;

    let activeResolve = null;
    let previousFocus = null;
    let shakeTimer = null;
    let bypassResetTimer = null;
    let allowNextNavigation = false;
    let bypassBeforeUnload = false;
    let lastKnownUrl = window.location?.href || '';
    const activeGuards = new Set();

    const getModalElements = () => {
        const backdrop = document.getElementById('gv-unsaved-modal');
        if (!backdrop) {
            return null;
        }
        return {
            backdrop,
            dialog: backdrop.querySelector('[data-gv-confirm-dialog]'),
            bodyEl: backdrop.querySelector('#gv-unsaved-modal-body'),
            cancelBtn: backdrop.querySelector('[data-gv-confirm-cancel]'),
            okBtn: backdrop.querySelector('[data-gv-confirm-ok]'),
        };
    };

    const pulseLockedDialog = (dialog) => {
        if (!dialog) {
            return;
        }
        dialog.classList.remove('gv-confirm-shake');
        void dialog.offsetWidth;
        dialog.classList.add('gv-confirm-shake');
        if (shakeTimer) {
            clearTimeout(shakeTimer);
        }
        shakeTimer = setTimeout(() => {
            dialog.classList.remove('gv-confirm-shake');
            shakeTimer = null;
        }, 300);
    };

    const closeModal = (accepted) => {
        const resolve = activeResolve;
        activeResolve = null;

        const els = getModalElements();
        if (els?.backdrop) {
            els.backdrop.hidden = true;
            els.backdrop.setAttribute('aria-hidden', 'true');
            els.dialog?.classList.remove('gv-confirm-shake');
        }
        document.documentElement?.classList?.remove('gv-confirm-open');

        const focusTarget = previousFocus;
        previousFocus = null;
        if (!accepted && focusTarget && typeof focusTarget.focus === 'function' && focusTarget.isConnected !== false) {
            try {
                focusTarget.focus({ preventScroll: true });
            } catch {
                // Ignore focus errors if element is no longer focusable.
            }
        }

        if (typeof resolve === 'function') {
            resolve(Boolean(accepted));
        }
    };

    const handleGlobalKeydown = (event) => {
        if (!activeResolve) {
            return;
        }

        const els = getModalElements();
        if (!els) {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            if (typeof event.stopImmediatePropagation === 'function') {
                event.stopImmediatePropagation();
            }
            pulseLockedDialog(els.dialog);
            els.cancelBtn?.focus?.();
            return;
        }

        if (event.key === 'Tab') {
            const focusables = [els.cancelBtn, els.okBtn].filter(Boolean);
            if (focusables.length === 2) {
                const active = document.activeElement;
                if (event.shiftKey && active === focusables[0]) {
                    event.preventDefault();
                    focusables[1].focus();
                } else if (!event.shiftKey && active === focusables[1]) {
                    event.preventDefault();
                    focusables[0].focus();
                } else if (!focusables.includes(active)) {
                    event.preventDefault();
                    focusables[0].focus();
                }
            }
        }
    };

    const bindModalInteractions = (els) => {
        if (!els?.backdrop || els.backdrop.__gvBound) {
            return;
        }
        els.backdrop.__gvBound = true;

        els.backdrop.addEventListener('pointerdown', (event) => {
            if (!activeResolve) {
                return;
            }
            if (els.dialog && !els.dialog.contains(event.target)) {
                event.preventDefault();
                event.stopPropagation();
                pulseLockedDialog(els.dialog);
                els.cancelBtn?.focus?.();
            }
        });

        els.backdrop.addEventListener('click', (event) => {
            if (!activeResolve) {
                return;
            }
            if (els.dialog && !els.dialog.contains(event.target)) {
                event.preventDefault();
                event.stopPropagation();
            }
        });

        els.cancelBtn?.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            closeModal(false);
        });

        els.okBtn?.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            closeModal(true);
        });
    };

    const confirmUnsavedLeave = (bodyText) => {
        const els = getModalElements();
        if (!els || !els.backdrop || !els.cancelBtn || !els.okBtn) {
            return Promise.resolve(typeof window.confirm === 'function' ? window.confirm(bodyText) : true);
        }

        bindModalInteractions(els);

        if (activeResolve) {
            pulseLockedDialog(els.dialog);
            return Promise.resolve(false);
        }

        if (els.bodyEl) {
            const fallbackBody = els.backdrop.dataset?.defaultBody || '';
            els.bodyEl.textContent = bodyText || fallbackBody;
        }

        previousFocus = document.activeElement || null;
        els.backdrop.hidden = false;
        els.backdrop.removeAttribute('aria-hidden');
        document.documentElement?.classList?.add('gv-confirm-open');

        requestAnimationFrame(() => {
            els.cancelBtn?.focus?.();
        });

        return new Promise((resolve) => {
            activeResolve = resolve;
        });
    };

    const findDirtyGuard = () => {
        for (const guard of activeGuards) {
            if (guard.isDirty()) {
                return guard;
            }
        }
        return null;
    };

    const armBypassBeforeUnload = () => {
        bypassBeforeUnload = true;
        if (bypassResetTimer) {
            clearTimeout(bypassResetTimer);
        }
        bypassResetTimer = setTimeout(() => {
            bypassBeforeUnload = false;
            bypassResetTimer = null;
        }, 1500);
    };

    const navigateToUrl = (targetUrl, useSpa = true) => {
        if (!targetUrl) {
            return;
        }
        armBypassBeforeUnload();
        if (useSpa && window.Livewire && typeof window.Livewire.navigate === 'function') {
            allowNextNavigation = true;
            window.Livewire.navigate(targetUrl);
            return;
        }
        window.location.assign(targetUrl);
    };

    const hasWireNavigateAttr = (anchor) => {
        if (
            anchor.hasAttribute?.('wire:navigate') ||
            anchor.hasAttribute?.('wire:navigate.hover') ||
            anchor.hasAttribute?.('wire:navigate.preserve-scroll')
        ) {
            return true;
        }
        if (anchor.attributes && typeof anchor.attributes.length === 'number') {
            for (let i = 0; i < anchor.attributes.length; i += 1) {
                if (String(anchor.attributes[i]?.name || '').startsWith('wire:navigate')) {
                    return true;
                }
            }
        }
        return false;
    };

    const extractEventUrl = (event) => {
        const raw = event?.detail?.url;
        if (!raw) {
            return null;
        }
        if (typeof raw === 'string') {
            return raw;
        }
        if (typeof raw.href === 'string') {
            return raw.href;
        }
        return String(raw);
    };

    // Global capture listener so Escape can never dismiss our locked modal.
    window.addEventListener('keydown', handleGlobalKeydown, true);

    // Intercept non-SPA anchor clicks on dirty forms (e.g., links without wire:navigate).
    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        if (activeResolve) {
            return;
        }
        const target = event.target;
        const anchor = target && typeof target.closest === 'function' ? target.closest('a[href]') : null;
        if (!anchor) {
            return;
        }
        if (hasWireNavigateAttr(anchor) || anchor.hasAttribute?.('download')) {
            return;
        }
        const targetAttr = anchor.getAttribute?.('target');
        if (targetAttr && targetAttr !== '_self') {
            return;
        }
        const rawHref = (anchor.getAttribute?.('href') || '').trim();
        const lowerHref = rawHref.toLowerCase();
        if (
            !rawHref ||
            rawHref.startsWith('#') ||
            lowerHref.startsWith('javascript:') ||
            lowerHref.startsWith('mailto:') ||
            lowerHref.startsWith('tel:') ||
            lowerHref.startsWith('blob:') ||
            lowerHref.startsWith('data:')
        ) {
            return;
        }
        if (/\/attachments\/|\/(invoice|receipt)(\?|$|\/)/i.test(rawHref)) {
            return;
        }
        const guard = findDirtyGuard();
        if (!guard) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        const destination = anchor.href || rawHref;
        confirmUnsavedLeave(guard.body).then((accepted) => {
            if (accepted) {
                navigateToUrl(destination, false);
            }
        });
    }, true);

    const createGuard = ({ body, resolveLivewireComponentUsing, $wire, spa }) => {
        if (window.location?.href) {
            lastKnownUrl = window.location.href;
        }

        const isDirty = () => {
            if (bypassBeforeUnload) {
                return false;
            }
            if (typeof resolveLivewireComponentUsing === 'function' && typeof resolveLivewireComponentUsing() === 'undefined') {
                return false;
            }
            if ($wire?.__instance?.effects?.redirect) {
                return false;
            }
            if (typeof window.jsMd5 !== 'function') {
                return false;
            }
            try {
                return window.jsMd5(JSON.stringify($wire.data).replace(/\\/g, '')) !== $wire.savedDataHash;
            } catch {
                return false;
            }
        };

        const guard = { body, isDirty };
        activeGuards.add(guard);

        const navigateHandler = (event) => {
            if (allowNextNavigation) {
                allowNextNavigation = false;
                return;
            }
            if (!isDirty()) {
                return;
            }

            const isHistoryNav = Boolean(event?.detail?.history);
            const stayUrl = lastKnownUrl || window.location?.href || '';

            event.preventDefault();
            const targetUrl = extractEventUrl(event);
            confirmUnsavedLeave(body).then((accepted) => {
                if (accepted) {
                    navigateToUrl(targetUrl, true);
                } else if (
                    isHistoryNav &&
                    stayUrl &&
                    window.location?.href !== stayUrl &&
                    window.history &&
                    typeof window.history.pushState === 'function'
                ) {
                    try {
                        window.history.pushState(window.history.state, '', stayUrl);
                    } catch {
                        // Ignore history restore errors if blocked by browser security rules.
                    }
                }
            });
        };

        const beforeUnloadHandler = (event) => {
            if (!isDirty()) {
                return;
            }
            event.preventDefault();
            event.returnValue = true;
        };

        if (spa) {
            document.addEventListener('livewire:navigate', navigateHandler);
        }
        window.addEventListener('beforeunload', beforeUnloadHandler);

        const cleanup = () => {
            activeGuards.delete(guard);
            if (spa) {
                document.removeEventListener('livewire:navigate', navigateHandler);
            }
            window.removeEventListener('beforeunload', beforeUnloadHandler);
        };

        if ($wire?.__instance && typeof $wire.__instance.addCleanup === 'function') {
            $wire.__instance.addCleanup(cleanup);
        }

        return cleanup;
    };

    const installOverrides = () => {
        const spaSetup = ({ body, resolveLivewireComponentUsing, $wire }) => {
            return createGuard({ body, resolveLivewireComponentUsing, $wire, spa: true });
        };
        spaSetup.__gvLockedModal = true;

        const standardSetup = ({ body, $wire }) => {
            return createGuard({ body, resolveLivewireComponentUsing: null, $wire, spa: false });
        };
        standardSetup.__gvLockedModal = true;

        window.setUpFilamentSpaModeUnsavedDataChangesAlert = spaSetup;
        window.setUpFilamentUnsavedDataChangesAlert = standardSetup;
        window.__gvConfirmUnsavedLeave = confirmUnsavedLeave;
    };

    installOverrides();
    document.addEventListener('DOMContentLoaded', installOverrides);
    document.addEventListener('livewire:init', installOverrides);
    document.addEventListener('livewire:navigated', () => {
        if (bypassResetTimer) {
            clearTimeout(bypassResetTimer);
            bypassResetTimer = null;
        }
        bypassBeforeUnload = false;
        allowNextNavigation = false;
        if (window.location?.href) {
            lastKnownUrl = window.location.href;
        }
    });
})();
