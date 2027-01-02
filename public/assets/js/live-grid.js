(() => {
  'use strict';
  if (!window.fetch || !window.AbortController || !window.DOMParser) return;
  for (const root of document.querySelectorAll('.aiv-live-grid[data-grid]')) {
    if (root.dataset.ready) continue;
    const p = root.dataset.grid;
    const form = root.querySelector('form.aiv-grid-search');
    const input = form.querySelector('input[type="search"]');
    const feedback = root.querySelector('.aiv-grid-feedback');
    let result = root.querySelector('[data-grid-result]');
    let request, delay, revision = 0;
    let activeQuery = input.value.trim();
    root.dataset.ready = '1';

    // Report tables share their summary, history and downloads. Leave the user's draft intact.
    const report = root.closest('#service-content');
    if (report) root.addEventListener('aiv-grid-denied', event => {
      const lang = document.documentElement.lang;
      const [expired, denied, back] = {
        ru: ['Сеанс завершён. Войдите снова.', 'Доступ к отчёту закрыт.', 'Вернуться в кабинет'],
        uk: ['Сеанс завершено. Увійдіть знову.', 'Доступ до звіту закрито.', 'Повернутися до кабінету'],
        en: ['Your session has expired. Sign in again.', 'Access to this report has ended.', 'Back to dashboard']
      }[lang];
      const alert = document.createElement('p');
      alert.id = 'service-access';
      alert.tabIndex = -1;
      alert.setAttribute('role', 'alert');
      alert.textContent = event.detail.status === 401 ? expired : denied;
      const link = document.createElement('a');
      link.href = '/aivisiory/dashboard?lang=' + lang;
      link.textContent = back;
      for (const id of ['service-pdf','service-csv','service-permalink','dataset-comparison-pdf']) {
        const node = document.getElementById(id);
        if (!node) continue;
        node.hidden = true;
        node.removeAttribute('href');
      }
      for (const id of ['service-report-list','service-pages','dataset-comparison-result','dataset-comparison-pages']) {
        document.getElementById(id)?.replaceChildren();
      }
      report.replaceChildren(alert, link);
      alert.focus();
    }, {once:true});

    // Keep ordinary GET links as a non-JavaScript fallback, including rel="next".
    function enhanceMore() {
      // Reflow long rows without hiding any data or creating a second copy of the list.
      const table=result.querySelector('table');
      if (table && ['project_', 'archive_', 'urls_', 'changes_', 'saved_', 'versions_', 'geo_', 'alerts_', 'detail_', 'hosts_', 'overlap_', 'comparison_', 'notice_', 'tickets_', 'thread_', 'pick_'].includes(p)) {
        table.classList.add('aiv-responsive');
        table.setAttribute('role','table');
        const labels=[...table.tHead.rows[0].cells].map(th=>{
          th.setAttribute('role','columnheader');
          return th.textContent.replace(/[↑↓↕]$/u,'').trim();
        });
        for (const group of [table.tHead,table.tBodies[0]]) group.setAttribute('role','rowgroup');
        table.tHead.rows[0].setAttribute('role','row');
        for (const row of table.querySelectorAll('tbody tr:not([role])')) {
          row.setAttribute('role','row');
          for (const cell of row.cells) {
            cell.setAttribute('role','cell');
            cell.dataset.caption=labels[cell.cellIndex];
          }
        }
      }
      const link = result.querySelector('a[data-grid-more]');
      if (!link) return;
      const button = document.createElement('button');
      button.type = 'button';
      button.className = link.className;
      button.dataset.gridMore = link.href;
      button.append(...link.childNodes);
      link.replaceWith(button);
    }
    enhanceMore();
    function cancel() {
      ++revision;
      clearTimeout(delay);
      request?.abort();
      root.removeAttribute('aria-busy');
      feedback.textContent = '';
      feedback.classList.remove('aiv-grid-announcement');
      const more = result.querySelector('[data-grid-more]');
      if (more) more.disabled = false;
    }
    function query() {
      const url = new URL(location.pathname, location.origin);
      url.search = new URLSearchParams(new FormData(form)).toString();
      return url;
    }
    async function refresh(url, append = false, focusKey = '', switchTo = '') {
      if (url.origin !== location.origin || url.pathname !== location.pathname) return;
      if (append && activeQuery !== input.value.trim()) return refresh(query());
      cancel();
      const id = revision;
      const controller = request = new AbortController();
      const timeout = setTimeout(() => controller.abort(), 15000);
      const button = result.querySelector('[data-grid-more]');
      const retryFocus = append && button && document.activeElement === button;
      if (button) button.disabled = true;
      root.setAttribute('aria-busy', 'true');
      feedback.textContent = root.dataset.busy;
      url.searchParams.set(p + 'fragment', '1');
      url.searchParams.set(p + 'q', switchTo ? '' : input.value.trim());
      url.hash = '';
      try {
        const response = await fetch(url, {
          credentials: 'same-origin', mode: 'same-origin', redirect: 'error', cache: 'no-store',
          headers: {Accept:'text/html'}, signal:controller.signal
        });
        if (revision !== id || !root.isConnected) return;
        if (response.status === 401 || response.status === 403) {
          result.replaceChildren();
          root.dispatchEvent(new CustomEvent('aiv-grid-denied', {bubbles:true, detail:{status:response.status}}));
        }
        if (!response.ok || !/^text\/html\b/i.test(response.headers.get('content-type') || '')) throw Error();
        const body = new DOMParser().parseFromString(await response.text(), 'text/html').body;
        if (revision !== id || !root.isConnected) return;
        const next = body.firstElementChild;
        if (body.childElementCount !== 1 || next?.dataset.gridResult !== p ||
            !next.querySelector('[data-grid-count]') || next.querySelector('script,iframe,object,embed,base')) throw Error();
        const oldScroll = result.querySelector('.table-scroll')?.scrollLeft || 0;
        const setField = form.elements.namedItem(p + 'set');
        const activeSet = next.querySelector('[data-active-set]')?.dataset.activeSet;
        if (setField && activeSet !== (switchTo || setField.value)) throw Error();
        const modeField = form.elements.namedItem(p + 'mode');
        const activeMode = next.querySelector('[data-active-mode]')?.dataset.activeMode;
        if (modeField && (activeMode !== url.searchParams.get(p + 'mode') ||
            (append && activeMode !== modeField.value))) throw Error();
        // A disabled More button can leave focus on body. If the user has moved
        // to the search box or another widget, keep their new focus instead.
        const restoreFocus = document.activeElement === document.body || result.contains(document.activeElement);
        let firstAdded;
        if (append) {
          const currentRows = result.querySelector('tbody');
          const moreRows = next.querySelector('tbody');
          // Never splice pages from a changed list or a reset cursor into an older snapshot.
          if (!currentRows || !moreRows || next.dataset.total !== result.dataset.total ||
              +next.dataset.offset !== +result.dataset.offset + currentRows.rows.length ||
              next.dataset.sort !== result.dataset.sort || next.dataset.dir !== result.dataset.dir) {
            return refresh(query());
          }
          // Validate a complete chunk before moving any nodes out of the current table.
          const start = next.querySelector('[data-grid-start]');
          const incomingTable = next.querySelector('.table-scroll');
          const currentTable = result.querySelector('.table-scroll');
          if (!start || !incomingTable?.contains(moreRows) || !currentTable?.contains(currentRows) ||
              !moreRows.rows.length || +next.dataset.offset + moreRows.rows.length > +next.dataset.total) throw Error();
          const expected = Math.min(+next.dataset.gridLimit, +next.dataset.total - +next.dataset.offset);
          if (moreRows.rows.length !== expected) throw Error();
          const seen = new Set([...currentRows.rows].map(r => r.dataset.rowId).filter(Boolean));
          const incoming = new Set();
          for (const row of moreRows.rows) {
            const key = row.dataset.rowId;
            if (!key) continue;
            if (incoming.has(key)) throw Error();
            if (seen.has(key)) return refresh(query());
            incoming.add(key);
          }
          firstAdded = moreRows.rows[0];
          currentRows.append(...moreRows.children);
          start.textContent = result.querySelector('[data-grid-start]').textContent;
          const prev = result.querySelector('[data-grid-prev]');
          if (prev) next.querySelector('[data-grid-prev]')?.replaceWith(prev);
          else next.querySelector('[data-grid-prev]')?.remove();
          // Reuse the original table so interactive controls and keyboard state survive.
          incomingTable.replaceWith(currentTable);
          next.dataset.offset = result.dataset.offset;
        }
        result.replaceWith(next);
        result = next;
        enhanceMore();
        form.elements.namedItem(p + 'sort').value = result.dataset.sort;
        form.elements.namedItem(p + 'dir').value = result.dataset.dir;
        const scroll = result.querySelector('.table-scroll');
        if (scroll) scroll.scrollLeft = switchTo ? 0 : oldScroll;
        if (modeField) modeField.value = activeMode;
        if (switchTo) {
          input.value = '';
          setField.value = switchTo;
        }
        if (restoreFocus && switchTo) {
          result.querySelector('[data-grid-set][aria-current="true"]')?.focus({preventScroll:true});
        } else if (restoreFocus && focusKey.startsWith('mode:')) {
          [...result.querySelectorAll('[data-grid-mode]')].find(a => a.dataset.gridMode === focusKey.slice(5))?.focus({preventScroll:true});
        } else if (restoreFocus && focusKey) {
          const focus = [...result.querySelectorAll('[data-grid-sort]')].find(a => a.dataset.gridSort === focusKey);
          focus?.focus({preventScroll:true});
        } else if (restoreFocus && firstAdded) {
          firstAdded.tabIndex = -1;
          firstAdded.focus({preventScroll:true});
        }
        feedback.textContent = result.querySelector('[data-grid-count]').textContent;
        feedback.classList.add('aiv-grid-announcement');
        activeQuery = input.value.trim();
        root.dispatchEvent(new CustomEvent('aiv-grid-updated', {bubbles:true, detail:{append, prefix:p, result}}));
      } catch {
        if (revision === id) {
          feedback.classList.remove('aiv-grid-announcement');
          feedback.textContent = root.dataset.failed;
          if (retryFocus && button.isConnected && document.activeElement === document.body) {
            button.disabled = false;
            button.focus({preventScroll:true});
          }
        }
      } finally {
        clearTimeout(timeout);
        if (revision === id) {
          root.removeAttribute('aria-busy');
          if (button) button.disabled = false;
        }
      }
    }
    function schedule(event) {
      cancel();
      const more = result.querySelector('[data-grid-more]');
      if (more) more.disabled = true;
      if (!event.isComposing) delay = setTimeout(() => refresh(query()), 280);
    }
    input.addEventListener('input', schedule);
    input.addEventListener('compositionend', schedule);
    form.addEventListener('submit', event => {
      event.preventDefault();
      refresh(query());
    });
    root.addEventListener('click', event => {
      const clear = event.target.closest('a[data-grid-clear]');
      if (clear && result.contains(clear) && event.button === 0 && !event.ctrlKey &&
          !event.metaKey && !event.altKey && !event.shiftKey) {
        event.preventDefault();
        input.value = '';
        input.focus();
        refresh(query());
        return;
      }
      const tab = event.target.closest('a[data-grid-set]');
      if (tab && result.contains(tab) && form.elements.namedItem(p + 'set') &&
          event.button === 0 && !event.ctrlKey && !event.metaKey && !event.altKey && !event.shiftKey) {
        event.preventDefault();
        refresh(new URL(tab.href), false, '', tab.dataset.gridSet);
        return;
      }
      const mode = event.target.closest('a[data-grid-mode]');
      if (mode && result.contains(mode) && form.elements.namedItem(p + 'mode') &&
          event.button === 0 && !event.ctrlKey && !event.metaKey && !event.altKey && !event.shiftKey) {
        event.preventDefault();
        refresh(new URL(mode.href), false, 'mode:' + mode.dataset.gridMode);
        return;
      }
      const preset = event.target.closest('a[data-grid-preset]');
      if (preset && result.contains(preset) && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.altKey && !event.shiftKey) {
        event.preventDefault();
        input.value = preset.dataset.gridPreset;
        input.focus({preventScroll:true});
        refresh(query());
        return;
      }
      const host = p === 'hosts_' && event.target.closest('a[data-source-host]');
      if (host && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.altKey && !event.shiftKey) {
        const pages = root.closest('[data-report-detail]')?.querySelector('[data-grid="detail_"][data-ready="1"]');
        const field = pages?.querySelector('input[type="search"]');
        if (!field) return;
        event.preventDefault();
        field.value = host.dataset.sourceHost;
        field.dispatchEvent(new Event('input', {bubbles:true}));
        pages.scrollIntoView({block:'start'});
        field.focus({preventScroll:true});
        return;
      }
      const action = event.target.closest('[data-grid-sort],[data-grid-more],[data-grid-prev]');
      if (!action || !result.contains(action)) return;
      if (action.tagName === 'A' && (event.button !== 0 || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey)) return;
      event.preventDefault();
      refresh(new URL(action.href || action.dataset.gridMore), action.hasAttribute('data-grid-more'), action.dataset.gridSort);
    });
  }
})();
