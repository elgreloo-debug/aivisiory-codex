'use strict';
(() => {
  const lang = document.getElementById('lang');
  lang?.addEventListener('change', () => {
    if (['en', 'ru', 'ua'].includes(lang.value)) {
      const {base, publicPath} = document.body.dataset;
      if (publicPath === 'blog' || publicPath?.startsWith('blog/')) {
        // Slugs differ across languages. Use only published alternates from the server.
        const prefix = lang.value === 'en' ? '' : '/' + lang.value;
        const code = lang.value === 'ua' ? 'uk-UA' : lang.value;
        const root = prefix + '/blog';
        const alternate = document.head.querySelector(`link[rel="alternate"][hreflang="${code}"]`);
        let target = root;
        if (alternate) {
          const url = new URL(alternate.href);
          if (url.pathname === root && /^([?]page=[1-9][0-9]*)?$/.test(url.search)) {
            target += url.search;
          } else if (url.pathname.startsWith(root + '/') && /^[a-z0-9][a-z0-9-]{0,179}$/.test(url.pathname.slice(root.length + 1))) {
            target = url.pathname;
          }
        }
        window.location.assign(base + target);
        return;
      }
      const prefix = !base && lang.value === 'en' ? '' : '/' + lang.value;
      window.location.assign(base + prefix + '/' + (publicPath || ''));
    }
  });
  const menu = document.getElementById('navlinks');
  const toggle = document.getElementById('hamb');
  toggle?.setAttribute('aria-expanded', 'false');
  toggle?.setAttribute('aria-controls', 'navlinks');
  const closeMenu = () => { menu?.classList.remove('show'); toggle?.setAttribute('aria-expanded', 'false'); };
  toggle?.addEventListener('click', () => {
    const expanded = menu?.classList.toggle('show') ?? false;
    toggle.setAttribute('aria-expanded', String(expanded));
  });
  const drop = document.getElementById('featureDrop');
  const feature = document.getElementById('featureBtn');
  feature?.setAttribute('aria-expanded', 'false');
  if (feature?.nextElementSibling) { feature.nextElementSibling.id = 'approved-feature-menu'; feature.setAttribute('aria-controls', 'approved-feature-menu'); }
  feature?.addEventListener('click', () => {
    const open = drop?.classList.toggle('open') ?? false;
    feature.setAttribute('aria-expanded', String(open));
  });
  document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    if (drop?.classList.contains('open')) {
      drop.classList.remove('open');
      feature?.setAttribute('aria-expanded', 'false');
      feature?.focus();
    } else if (menu?.classList.contains('show')) {
      closeMenu();
      toggle?.focus();
    }
  });
  document.addEventListener('click',e=>{if(drop&&!drop.contains(e.target)){drop.classList.remove('open');feature?.setAttribute('aria-expanded','false');}});
  drop?.addEventListener('focusout',()=>setTimeout(()=>{if(!drop.contains(document.activeElement)){drop.classList.remove('open');feature?.setAttribute('aria-expanded','false');}},0));
  document.getElementById('backToTop')?.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
})();
