import './turnstile';
import './bootstrap';

// Without JavaScript, navigation stays visible and all public routes remain usable.
document.documentElement.classList.add('js');
const menuToggle = document.querySelector('[data-menu-toggle]');
const navigation = document.getElementById('navigation');

if (menuToggle && navigation) {
    const mobileViewport = window.matchMedia('(max-width: 700px)');
    const setMenuOpen = (open, restoreFocus = false) => {
        const expanded = open && mobileViewport.matches;
        const hidden = mobileViewport.matches && !expanded;
        menuToggle.setAttribute('aria-expanded', String(expanded));
        navigation.classList.toggle('is-open', expanded);
        // Remove closed links from keyboard navigation immediately, even during the fade.
        navigation.inert = hidden;
        if (hidden) navigation.setAttribute('aria-hidden', 'true');
        else navigation.removeAttribute('aria-hidden');
        if (restoreFocus) menuToggle.focus();
    };
    const closeMenu = (restoreFocus = false) => setMenuOpen(false, restoreFocus);
    closeMenu();

    menuToggle.addEventListener('click', () => {
        setMenuOpen(menuToggle.getAttribute('aria-expanded') !== 'true');
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menuToggle.getAttribute('aria-expanded') === 'true') closeMenu(true);
    });
    document.addEventListener('click', (event) => {
        if (!event.target.closest('.site-header')) closeMenu();
    });
    navigation.addEventListener('click', (event) => {
        if (event.target.closest('a')) closeMenu();
    });
    mobileViewport.addEventListener('change', () => closeMenu());
}

const gallery = document.querySelector('[data-gallery-dialog]');
if (gallery) {
    // Keep all image navigation inside the native modal (focus trap and Escape included).
    const triggers = [...document.querySelectorAll('[data-gallery-src]')];
    const picture = gallery.querySelector('[data-gallery-image]');
    const caption = gallery.querySelector('[data-gallery-caption]');
    const previous = gallery.querySelector('[data-gallery-prev]');
    const next = gallery.querySelector('[data-gallery-next]');
    const error = gallery.querySelector('[data-gallery-error]');
    const stage = gallery.querySelector('.gallery-stage');
    const loading = gallery.querySelector('[data-gallery-loading]');
    const title = gallery.querySelector('[data-gallery-title]');
    const thumbnails = gallery.querySelector('[data-gallery-thumbnails]');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let index = 0;
    let opener;
    let closingTimer;
    const ready = () => {
        loading.hidden = true;
        stage.setAttribute('aria-busy', 'false');
        stage.classList.add('is-ready');
    };
    const show = (position) => {
        index = (position + triggers.length) % triggers.length;
        const trigger = triggers[index];
        stage.classList.remove('is-ready');
        stage.setAttribute('aria-busy', 'true');
        error.hidden = true;
        loading.hidden = false;
        picture.hidden = false;
        picture.src = trigger.dataset.gallerySrc;
        picture.alt = trigger.querySelector('img')?.alt || '';
        title.textContent = picture.alt || gallery.dataset.imageLabel.replace(':number', index + 1);
        caption.textContent = `${index + 1} / ${triggers.length}`;
        previous.disabled = next.disabled = triggers.length < 2;
        thumbnails.querySelectorAll('button').forEach((button, i) => button.setAttribute('aria-current', String(i === index)));
        if (picture.complete && picture.naturalWidth) ready();
    };
    const close = () => {
        if (closingTimer) return;
        gallery.classList.remove('is-visible');
        if (reducedMotion.matches) gallery.close();
        else closingTimer = window.setTimeout(() => gallery.close(), 200);
    };
    triggers.forEach((trigger, position) => {
        trigger.addEventListener('click', () => {
            opener = trigger;
            show(position);
            gallery.showModal();
            document.body.classList.add('gallery-open');
            requestAnimationFrame(() => gallery.classList.add('is-visible'));
        });
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'gallery-thumbnail';
        button.setAttribute('aria-label', gallery.dataset.imageLabel.replace(':number', position + 1));
        const thumbnail = document.createElement('img');
        thumbnail.src = trigger.querySelector('img')?.src || trigger.dataset.gallerySrc;
        thumbnail.alt = '';
        thumbnail.loading = 'lazy';
        button.append(thumbnail);
        button.addEventListener('click', () => show(position));
        thumbnails.append(button);
    });
    thumbnails.hidden = triggers.length < 2;
    picture.addEventListener('load', ready);
    picture.addEventListener('error', () => { ready(); picture.hidden = true; error.hidden = false; });
    previous.addEventListener('click', () => show(index - 1));
    next.addEventListener('click', () => show(index + 1));
    gallery.querySelector('[data-gallery-close]').addEventListener('click', close);
    gallery.addEventListener('cancel', (event) => { event.preventDefault(); close(); });
    gallery.addEventListener('close', () => {
        clearTimeout(closingTimer);
        closingTimer = undefined;
        gallery.classList.remove('is-visible');
        document.body.classList.remove('gallery-open');
        opener?.focus();
    });
    gallery.addEventListener('click', (event) => {
        const bounds = gallery.getBoundingClientRect();
        if (event.target === gallery && (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom)) close();
    });
    gallery.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            show(index + (event.key === 'ArrowLeft' ? -1 : 1));
        }
    });
    let touchStart;
    stage.addEventListener('touchstart', (event) => {
        touchStart = event.touches.length === 1 ? [event.touches[0].clientX, event.touches[0].clientY] : null;
    }, { passive: true });
    stage.addEventListener('touchend', (event) => {
        if (!touchStart || !event.changedTouches.length) return;
        const dx = event.changedTouches[0].clientX - touchStart[0];
        const dy = event.changedTouches[0].clientY - touchStart[1];
        if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy)) show(index + (dx < 0 ? 1 : -1));
        touchStart = null;
    }, { passive: true });
    stage.addEventListener('touchcancel', () => { touchStart = null; }, { passive: true });
}
