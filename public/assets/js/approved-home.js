'use strict';
(() => {
  const lang = document.getElementById('lang');
  lang?.addEventListener('change', () => {
    if (['en', 'ru', 'ua'].includes(lang.value)) {
      const prefix = lang.value === 'en' ? '' : '/' + lang.value;
      window.location.assign(`${document.body.dataset.base}${prefix}/${document.body.dataset.publicPath||''}`);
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
    if (e.key === 'Escape') { const opened=drop?.classList.contains('open'); const mobile=menu?.classList.contains('show'); closeMenu(); drop?.classList.remove('open'); feature?.setAttribute('aria-expanded', 'false'); if(opened)feature?.focus();else if(mobile)toggle?.focus(); }
  });
  document.addEventListener('click',e=>{if(drop&&!drop.contains(e.target)){drop.classList.remove('open');feature?.setAttribute('aria-expanded','false');}});
  drop?.addEventListener('focusout',()=>setTimeout(()=>{if(!drop.contains(document.activeElement)){drop.classList.remove('open');feature?.setAttribute('aria-expanded','false');}},0));
  document.getElementById('backToTop')?.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
})();
