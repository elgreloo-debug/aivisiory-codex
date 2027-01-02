(() => {
  'use strict';
  const form = document.getElementById('project-comparison-form');
  const grid = document.getElementById('pick_rows');
  if (!form || !grid) return;
  const target = document.getElementById('comparison-target');
  const check = document.getElementById('comparison-check-id');
  const ids = document.getElementById('comparison-ids');
  const current = document.getElementById('comparison-current');
  const count = document.getElementById('comparison-count');
  const selected = document.getElementById('comparison-pages');
  const issue = document.getElementById('comparison-issue');
  const submit = form.querySelector('button[type="submit"]');
  const pages = new Map();
  let review = JSON.parse(form.dataset.review || 'null');
  delete form.dataset.review;
  let goal = review?.[0] || null;
  for (const page of review?.slice(1) || []) {
    if (page) pages.set(page.id,page);
  }
  let changed = false;

  function read(row) {
    const {rowId: id, checkId} = row.dataset;
    const url = row.querySelector('.comparison-url')?.textContent;
    if (!/^[1-9]\d{0,18}$/.test(id) || !/^[1-9]\d{0,18}$/.test(checkId) || !url) return null;
    return {id, checkId, url};
  }

  function warn(message = '') {
    issue.textContent = message;
    issue.hidden = !message;
  }

  function sync(message = '', selectionChanged = true) {
    for (const row of grid.querySelectorAll('tbody tr[data-row-id]')) {
      const page = read(row);
      if (!page) continue;
      if (!goal && !review) goal = page;
      const radio = row.querySelector('[data-pick-target]');
      const box = row.querySelector('[data-pick-page]');
      radio.checked = goal?.id === page.id;
      radio.disabled = false;
      box.checked = pages.has(page.id);
      box.disabled = radio.checked;
      const pinned = radio.checked ? goal : pages.get(page.id);
      if (pinned && (pinned.checkId !== page.checkId || pinned.url !== page.url)) changed = true;
    }
    target.value = goal?.id || '';
    check.value = goal?.checkId || '';
    current.textContent = goal?.url || '—';
    // The endpoint expects a JSON array of integers. Keep decimal IDs exact, even above 2^53.
    const ordered = [...pages.keys()].sort((a,b) => b.length - a.length || (a === b ? 0 : a < b ? 1 : -1));
    ids.value = '[' + ordered.join(',') + ']';
    document.getElementById('comparison-checks').value =
      '[' + ordered.map(id => pages.get(id).checkId).join(',') + ']';
    count.textContent = pages.size + ' / 25';
    // A grid response only changes the available rows. Rebuilding an unchanged
    // selection would detach the focused remove button during a slow request.
    if (selectionChanged) renderSelection();
    submit.disabled = changed || !goal || !pages.size;
    warn(changed ? form.dataset.changed : message);
  }

  function renderSelection() {
    const list = document.createDocumentFragment();
    for (const page of pages.values()) {
      const li = document.createElement('li');
      li.dataset.pageId = page.id;
      const remove = document.createElement('button');
      remove.type = 'button';
      remove.dataset.pickRemove = page.id;
      remove.setAttribute('aria-label',form.dataset.remove + ' · ' + page.url);
      remove.textContent = '×';
      li.append(page.url + ' ',remove);
      list.append(li);
    }
    selected.replaceChildren(list);
    selected.hidden = pages.size === 0;
  }

  grid.addEventListener('change',event => {
    const control = event.target;
    const row = control.closest('tbody tr[data-row-id]');
    if (!row) return;
    const page = read(row);
    if (!page) return;
    if (control.matches('[data-pick-target]') && control.checked) {
      goal = page;
      pages.delete(page.id);
    } else if (control.matches('[data-pick-page]')) {
      if (!control.checked) pages.delete(page.id);
      else if (goal?.id !== page.id) {
        if (!pages.has(page.id) && pages.size >= 25) return sync(form.dataset.maxMessage);
        pages.set(page.id,page);
      }
    } else return;
    sync();
  });
  selected.addEventListener('click',event => {
    const button = event.target.closest('button[data-pick-remove]');
    if (!button) return;
    const index = [...selected.children].indexOf(button.parentElement);
    pages.delete(button.dataset.pickRemove);
    sync();
    const next = selected.children[Math.min(index,pages.size-1)]?.querySelector('button');
    (next || grid.querySelector('input[type="search"]'))?.focus({preventScroll:true});
  });
  grid.addEventListener('aiv-grid-updated',() => sync('',false));
  // On 401/403 the shared grid clears its result without emitting an update.
  new MutationObserver(() => {
    if (grid.querySelector('[data-grid-count]')) return;
    document.getElementById('comparison-review')?.remove();
    review = null;
    pages.clear();
    goal = null;
    sync();
  }).observe(grid,{childList:true,subtree:true});
  form.addEventListener('submit',event => {
    if (changed || !goal || !pages.size || pages.size > 25 || pages.has(goal.id)) {
      event.preventDefault();
      warn(changed ? form.dataset.changed : form.dataset.minMessage);
    }
  });
  sync();
})();
