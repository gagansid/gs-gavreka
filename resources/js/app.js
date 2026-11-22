import './turnstile';
import { initBackToTop } from './public/back-to-top';
import { initForms } from './public/forms';
import { initHeader } from './public/header';
import { initImageFallbacks } from './public/images';
import { initMediaViewer } from './public/media-viewer';
import { initMenu } from './public/menu';
import { initSearchClear } from './public/search';
import { initCopyButtons } from './public/share';
import { initToc } from './public/toc';

// The layout adds "js" inline before first paint; kept here as a fallback. Every feature degrades to plain links.
document.documentElement.classList.add('js');
initHeader();
initMenu();
initImageFallbacks();
initSearchClear();
initForms();
initMediaViewer();
initCopyButtons();
initBackToTop();
initToc();
