// Shared by Blade contact and Filament login. No script request when both widgets are absent.
let scriptPromise;
const widgets = new Map();
function loadTurnstile() {
    if (window.turnstile) return Promise.resolve(window.turnstile);
    if (scriptPromise) return scriptPromise;
    scriptPromise = new Promise((resolve, reject) => {
        const script = document.createElement('script');
        const timeout = window.setTimeout(() => fail(), 15000);
        const fail = () => {
            window.clearTimeout(timeout);
            script.remove();
            delete window.gavrekaTurnstileReady;
            scriptPromise = undefined;
            reject(new Error('Turnstile unavailable'));
        };
        window.gavrekaTurnstileReady = () => {
            window.clearTimeout(timeout);
            resolve(window.turnstile);
        };
        script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?onload=gavrekaTurnstileReady&render=explicit';
        script.async = true;
        script.onerror = fail;
        document.head.append(script);
    });
    return scriptPromise;
}
function init() {
    for (const [element, widget] of widgets) {
        if (!element.isConnected) {
            if (widget.id !== undefined) window.turnstile?.remove(widget.id);
            widgets.delete(element);
        }
    }
    document.querySelectorAll('[data-turnstile]').forEach(element => {
        if (widgets.has(element)) return;
        const input = element.querySelector('input');
        const status = element.querySelector('[data-turnstile-status]');
        const retry = element.querySelector('[data-turnstile-retry]');
        const widget = { id: undefined };
        const setToken = token => {
            input.value = token;
            input.dispatchEvent(new Event('input', { bubbles: true }));
        };
        const failure = message => {
            setToken('');
            status.textContent = message;
            retry.hidden = false;
        };
        const render = async () => {
            setToken('');
            retry.hidden = true;
            status.textContent = element.dataset.loading;
            try {
                const api = await loadTurnstile();
                if (!element.isConnected) return;
                if (widget.id !== undefined) { api.reset(widget.id); return; }
                widget.id = api.render(element.querySelector('[data-turnstile-widget]'), {
                    sitekey: element.dataset.sitekey,
                    action: element.dataset.surface,
                    language: element.dataset.language,
                    theme: 'auto', size: 'flexible', 'response-field': false,
                    callback: token => { setToken(token); status.textContent = element.dataset.verified; retry.hidden = true; },
                    'error-callback': () => { failure(element.dataset.unavailable); return true; },
                    'expired-callback': () => failure(element.dataset.expired),
                    'timeout-callback': () => failure(element.dataset.expired),
                });
            } catch { failure(element.dataset.unavailable); }
        };
        widget.reset = render;
        widgets.set(element, widget);
        retry.addEventListener('click', render);
        render();
    });
}
window.addEventListener('turnstile-reset', () => widgets.forEach(widget => widget.reset()));
window.addEventListener('pageshow', event => { if (event.persisted) widgets.forEach(widget => widget.reset()); });
document.addEventListener('livewire:navigated', init);
new MutationObserver(init).observe(document.documentElement, { childList: true, subtree: true });
init();
