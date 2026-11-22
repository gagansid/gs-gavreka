// Marks the table-of-contents entry for the section currently being read (aria-current="location").
export function initToc(doc = document, win = window) {
    const links = [...doc.querySelectorAll('[data-toc] a[href^="#"]')];
    if (!links.length || !('IntersectionObserver' in win)) return;
    const headings = [...new Set(links.map((link) => decodeURIComponent(link.hash.slice(1))))]
        .map((id) => doc.getElementById(id))
        .filter(Boolean);
    const visible = new Map();
    const activate = (id) => links.forEach((link) => {
        if (link.hash === `#${id}`) link.setAttribute('aria-current', 'location');
        else link.removeAttribute('aria-current');
    });
    const observer = new win.IntersectionObserver((entries) => {
        entries.forEach((entry) => visible.set(entry.target.id, entry.isIntersecting));
        const current = headings.find((heading) => visible.get(heading.id));
        if (current) activate(current.id);
    }, { rootMargin: '-96px 0px -60% 0px' });
    headings.forEach((heading) => observer.observe(heading));
}
