// Use the production report observer. No external requests or real project data.
(async () => {
  const lang = document.documentElement.lang;
  const root = document.querySelector('#service-content');
  const menu = document.querySelector('#service-filter select');
  const errors = [];
  let count = 0;
  try {
    const reports = await (await fetch(lang + '.json')).json();
    await document.fonts.ready;
    for (const [id, fragment] of Object.entries(reports)) {
      root.innerHTML = fragment;
      const title = root.querySelector('h3').textContent.split(' · ').slice(1).join(' · ');
      menu.add(new Option(title, id));
      for (const item of root.querySelectorAll('details')) item.open = true;
      await new Promise(done => requestAnimationFrame(() => requestAnimationFrame(done)));
      for (const note of root.querySelectorAll('dl.metrics dd > small')) {
        const parts = note.textContent.split(' · ');
        if (parts.length === 3 && parts[0] === parts[2]) errors.push(id + ' repeated notice');
      }
      if (!title || !root.querySelector('h3').offsetHeight) errors.push(id + ' heading');
      if (document.documentElement.scrollWidth > innerWidth + 1) errors.push(id + ' overflow');
      if (['keyword_research','seo_copilot','revenue_attribution','cannibalization'].includes(id)) {
        const link = root.querySelector('.service-next a[href="#service-measures"]');
        if (!link) errors.push(id + ' link');
        else {
          const target = root.querySelector('#service-measures');
          const label = document.getElementById(target?.getAttribute('aria-labelledby'));
          if (!label?.textContent.trim() || label !== target.previousElementSibling) errors.push(id + ' metrics label');
          history.replaceState(null, '', location.pathname);
          link.click();
          await new Promise(done => requestAnimationFrame(done));
          if (document.activeElement.id !== 'service-measures') errors.push(id + ' focus');
        }
      }
      count++;
    }
  } catch (error) {
    errors.push(String(error).slice(0, 150));
  }
  const response = await fetch('/result', {method:'POST', body:JSON.stringify([lang, count, errors])});
  const next = {ru: 'uk', uk: 'en'}[lang];
  if (response.ok && next && count === 39 && !errors.length) location.replace(next + '.html');
})();
