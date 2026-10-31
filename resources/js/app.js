import './bootstrap';
document.querySelector('[data-menu-toggle]')?.addEventListener('click',function(){const open=this.getAttribute('aria-expanded')!=='true';this.setAttribute('aria-expanded',String(open));document.getElementById('navigation').classList.toggle('is-open',open);});
