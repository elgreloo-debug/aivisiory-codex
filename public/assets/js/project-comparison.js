(() => {
  'use strict';
  const form = document.getElementById('project-comparison-form');
  const target = document.getElementById('comparison-target');
  const pages = document.getElementById('comparison-pages');
  const check = document.getElementById('comparison-check-id');
  const ids = document.getElementById('comparison-ids');
  if (!form || !target || !pages || !check || !ids) return;
  const sync = () => {
    const selected = target.selectedOptions[0];
    check.value = selected ? (selected.dataset.checkId || '') : '';
    for (const option of pages.options) {
      if (option.value === target.value) option.selected = false;
    }
    ids.value = JSON.stringify(Array.from(pages.selectedOptions)
      .map(option => Number(option.value))
      .filter(id => Number.isSafeInteger(id) && id > 0 && id !== Number(target.value)));
  };
  target.addEventListener('change', sync);
  pages.addEventListener('change', sync);
  form.addEventListener('submit', event => {
    sync();
    let selection;
    try { selection = JSON.parse(ids.value); } catch (_) { selection = []; }
    if (!check.value || selection.length < 1 || selection.length > 25) {
      event.preventDefault();
      pages.setCustomValidity(selection.length > 25 ? (pages.dataset.maxMessage || '') : (pages.dataset.minMessage || ''));
      pages.reportValidity();
      return;
    }
    pages.setCustomValidity('');
  });
  sync();
})();
