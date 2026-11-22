// Client-side validation for public forms (all forms use novalidate, so the browser never shows its own bubbles).
// Rules mirror the server (ContactRequest, search) and messages are rendered by Blade from the same translation keys.
// The server stays the source of truth: without JavaScript the form submits and shows the same errors.

const LINK_PATTERN = /https?:\/\/|www\./gi;

export function countLinks(text) {
    return (String(text).match(LINK_PATTERN) || []).length;
}

/** Returns the first failing rule name, or null when the value passes. */
export function firstError(rawValue, rules, { min = 0, max = 0, trim = false, maxLinks = 5 } = {}) {
    const value = trim ? String(rawValue).trim() : String(rawValue);
    const list = String(rules).split('|').filter(Boolean);
    if (list.includes('required') && value.trim() === '') return 'required';
    if (value === '') return null;
    if (list.includes('email') && !/^[^\s@]+@[^\s@]+$/.test(value)) return 'email';
    if (list.includes('min') && min && value.length < min) return 'min';
    if (max && value.length > max) return 'max';
    if (list.includes('links') && countLinks(value) > maxLinks) return 'links';
    return null;
}

export function formatCounter(count, max, locale = 'id') {
    const format = new Intl.NumberFormat(locale);
    return `${format.format(count)} / ${format.format(max)}`;
}

function errorElementFor(field, doc) {
    const ids = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
    return ids.map((id) => doc.getElementById(id)).find((element) => element?.matches('[data-field-error]')) || null;
}

function messageFor(field, rule) {
    return field.dataset[`msg${rule.charAt(0).toUpperCase()}${rule.slice(1)}`] || field.dataset.msgRequired || '';
}

function check(field, doc) {
    const rule = firstError(field.value, field.dataset.rules, {
        min: Number(field.dataset.min || 0), max: Number(field.dataset.max || 0), trim: 'trim' in field.dataset,
    });
    const target = errorElementFor(field, doc);
    if (rule) {
        field.setAttribute('aria-invalid', 'true');
        if (target) {
            target.querySelector('span').textContent = messageFor(field, rule);
            target.hidden = false;
        }
        return messageFor(field, rule);
    }
    field.removeAttribute('aria-invalid');
    if (target) {
        target.hidden = true;
        target.querySelector('span').textContent = '';
    }
    return null;
}

function renderSummary(form, problems, doc) {
    const summary = form.querySelector('[data-error-summary]');
    if (!summary) return false;
    const list = summary.querySelector('[data-error-list]');
    list.replaceChildren(...problems.map(([field, message]) => {
        const item = doc.createElement('li');
        const link = doc.createElement('a');
        link.href = `#${field.id}`;
        link.textContent = message;
        item.append(link);
        return item;
    }));
    summary.hidden = problems.length === 0;
    if (problems.length) summary.setAttribute('role', 'alert');
    else summary.removeAttribute('role');
    return problems.length > 0;
}

function setBusy(button, busy) {
    if (!button) return;
    const label = button.querySelector('span');
    if (busy) {
        button.dataset.idleLabel ??= label?.textContent ?? '';
        if (label && button.dataset.busyLabel) label.textContent = button.dataset.busyLabel;
        button.setAttribute('aria-busy', 'true');
        button.setAttribute('aria-disabled', 'true');
    } else {
        if (label && button.dataset.idleLabel !== undefined) label.textContent = button.dataset.idleLabel;
        button.removeAttribute('aria-busy');
        button.removeAttribute('aria-disabled');
    }
}

function initCounter(counter, doc) {
    const field = doc.querySelector(`[aria-describedby~="${counter.id}"]`);
    if (!field) return;
    const max = Number(counter.dataset.max || 0);
    const locale = doc.documentElement.lang || 'id';
    const update = () => {
        const count = field.value.length;
        counter.textContent = formatCounter(count, max, locale);
        const warning = max > 0 && count >= max * 0.9;
        counter.classList.toggle('is-warning', warning);
        if (warning) counter.setAttribute('aria-live', 'polite');
        else counter.removeAttribute('aria-live');
    };
    field.addEventListener('input', update);
    update();
}

export function initForms(doc = document, win = window) {
    doc.querySelectorAll('[data-counter]').forEach((counter) => initCounter(counter, doc));
    doc.querySelector('[data-autofocus]')?.focus({ preventScroll: false });

    doc.querySelectorAll('form[data-validate]').forEach((form) => {
        const fields = [...form.querySelectorAll('[data-rules]')];
        const submit = form.querySelector('[data-submit]');
        const touched = new WeakSet();

        fields.forEach((field) => {
            field.addEventListener('blur', () => {
                if (field.value !== '' || touched.has(field)) {
                    touched.add(field);
                    check(field, doc);
                }
            });
            field.addEventListener('input', () => {
                if (field.getAttribute('aria-invalid') === 'true') check(field, doc);
            });
        });

        form.querySelector('[data-error-summary]')?.addEventListener('click', (event) => {
            const link = event.target.closest('a[href^="#"]');
            if (!link) return;
            event.preventDefault();
            doc.getElementById(link.hash.slice(1))?.focus();
        });

        form.addEventListener('submit', (event) => {
            if (submit?.getAttribute('aria-busy') === 'true') {
                event.preventDefault();
                return;
            }
            const problems = fields.map((field) => {
                touched.add(field);
                const message = check(field, doc);
                return message ? [field, message] : null;
            }).filter(Boolean);
            if (problems.length) {
                event.preventDefault();
                if (renderSummary(form, problems, doc)) form.querySelector('[data-error-summary]').focus();
                else problems[0][0].focus();
                return;
            }
            renderSummary(form, [], doc);
            setBusy(submit, true);
        });

        // Back/forward cache restores the page as it was: make the button usable again.
        win.addEventListener('pageshow', () => setBusy(submit, false));
    });
}
