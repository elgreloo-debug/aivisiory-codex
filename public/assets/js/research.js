'use strict';
(() => {
  const byId = id => document.getElementById(id);
  const lang = document.documentElement.lang;
  const t = (ru,uk,en) => ({ru,uk,en})[lang];
  const menu = byId('research-menu');
  if (menu) {
    const small = window.matchMedia('(max-width:820px)');
    const resize = () => {
      if (!small.matches) menu.open=true;
      else if (!menu.contains(document.activeElement)) menu.open=false;
    };
    resize();
    small.addEventListener('change',resize);
  }
  const filters=byId('report-filters');
  const status=byId('filter-status');
  const undo=byId('undo-filters');
  const changed=()=>[...filters.querySelectorAll('select')].filter(select =>
    !select.selectedOptions[0]?.defaultSelected);
  function describeFilters() {
    const pending=changed().length>0;
    undo.hidden=!pending;
    status.textContent=pending?t(
      'Фильтры изменены. Таблица и CSV пока показывают прежние данные. Нажмите «Показать», чтобы применить изменения.',
      'Фільтри змінено. Таблиця й CSV поки містять попередні дані. Натисніть «Показати», щоб застосувати зміни.',
      'Filters changed. The table and CSV still use the previous selection. Choose Show to apply the changes.'
    ):'';
  }
  filters.addEventListener('submit',event=>{
    if(navigator.onLine!==false)return;
    event.preventDefault();
    status.textContent=t(
      'Нет сети. Таблица и CSV не изменились. Когда связь вернётся, нажмите «Показать».',
      'Немає мережі. Таблиця й CSV не змінилися. Коли зв’язок відновиться, натисніть «Показати».',
      'Offline. The table and CSV are unchanged. Choose Show when you reconnect.'
    );
  });
  window.addEventListener('online',describeFilters);
  filters.addEventListener('change',describeFilters);
  window.addEventListener('pageshow',describeFilters);
  undo.addEventListener('click',()=>{
    const target=changed()[0]||filters.querySelector('select');
    filters.reset();
    target.focus();
    describeFilters();
    status.textContent=t('Фильтры восстановлены.','Фільтри відновлено.','Filters restored.');
  });
  describeFilters();
  const region = byId('report-results')?.querySelector('.scroll');
  region?.addEventListener('keydown', event => {
    if (event.target !== region || event.defaultPrevented || event.metaKey ||
        event.ctrlKey || event.altKey || event.shiftKey) return;
    const end = region.scrollWidth - region.clientWidth;
    if (end <= 0) return;
    const step = Math.max(40, Math.floor(region.clientWidth / 3));
    const targets = new Map([
      ['ArrowLeft', region.scrollLeft - step], ['ArrowRight', region.scrollLeft + step],
      ['Home', 0], ['End', end]
    ]);
    if (!targets.has(event.key)) return;
    event.preventDefault();
    region.scrollLeft = targets.get(event.key);
  });
  const button = byId('download');
  button.addEventListener('click', () => {
    const context = byId('report-context');
    const results = byId('report-results');
    const about = byId('report-about');
    const table = Array.from(results.querySelectorAll('table tr'), row =>
      Array.from(row.cells, td => td.textContent));
    const metadata = [
      ['DEMO', document.querySelector('h1').textContent, context.dataset.date],
      [t('Проект','Проєкт','Project'), context.dataset.project, context.querySelector('b').textContent],
      [t('Источник','Джерело','Source'), byId('report-source').textContent]
    ];
    // Selects can contain unsent edits. Export the original rendered parameters.
    for (const select of byId('report-filters').querySelectorAll('select')) {
      const original = Array.from(select.options).find(option => option.defaultSelected);
      if (original) metadata.push([select.labels[0].firstChild.textContent, original.textContent]);
    }
    const notes = [[about.querySelector('summary').textContent, about.querySelector('p').textContent]];
    for (const p of results.querySelectorAll(':scope > p')) notes.push([p.textContent]);
    for (const block of document.querySelectorAll('main > .remedy')) {
      for (const note of block.querySelectorAll('p')) {
        notes.push([block.querySelector('h2').textContent,note.textContent,
          block.querySelector(':scope > a')?.textContent || '']);
      }
    }
    const width = Math.max(3,table[0].length);
    window.downloadReportCsv(button.dataset.file,[...metadata, [], ...table, [], ...notes],width);
  });
  const draft = byId('draft');
  if (draft) {
    const headline = byId('headline');
    const normalize = text => text.normalize('NFC').trim().toLowerCase().replace(/\s+/gu,' ');
    const phrase = normalize(draft.dataset.keyword);
    const escaped = phrase.replace(/[.*+?^${}()|[\]\\]/g,'\\$&');
    const exact = new RegExp('(?:^|[^\\p{L}\\p{M}\\p{N}_])'+escaped+'(?![\\p{L}\\p{M}\\p{N}_])','gu');
    const count = text => (normalize(text).match(exact)||[]).length;
    const expected = [...byId('report-results').querySelectorAll('tbody tr')]
      .filter(row=>row.cells[0].textContent==='H2').map(row=>row.cells[1].textContent);
    function check() {
      const words = (draft.value.match(/[\p{L}\p{N}][\p{L}\p{N}\p{M}]*(?:['’‑-][\p{L}\p{N}\p{M}]+)*/gu)||[]).length;
      const headings = draft.value.split(/\r?\n/).map(normalize).filter(line=>line.startsWith('## ')).map(line=>line.slice(3));
      const unique = new Set(headings);
      const missing = expected.filter(title=>!unique.has(normalize(title)));
      const mentions = count(draft.value);
      const tips = [words+' '+t('слов','слів','words'), 'H2 × '+headings.length, phrase+' × '+mentions];
      if(!count(headline.value)) tips.push(t('Проверьте тему H1','Перевірте тему H1','Check H1 relevance'));
      if(!headings.length) tips.push(t('Добавьте подзаголовки','Додайте підзаголовки','Add headings'));
      if(!mentions) tips.push(t('Раскройте тему запроса','Розкрийте тему запиту','Address the target query'));
      if(expected.length) tips.push(t('Совпадения H2 с ТЗ','Збіги H2 з ТЗ','Matching brief headings')+' '+(expected.length-missing.length)+'/'+expected.length);
      if(missing.length) tips.push(t('Сверьте с планом','Звірте з планом','Check against outline')+' — '+missing.join(', '));
      if(unique.size<headings.length) tips.push(t('Проверьте повторяющиеся H2','Перевірте повтори H2','Review duplicate headings'));
      byId('feedback').textContent = tips.join(' · ');
    }
    for(const node of [draft,headline]) node.addEventListener('input',check);
    check();
  }
  const question = byId('question');
  if(question) {
    const buttons = [...document.querySelectorAll('[data-answer]')];
    // This offline demo knows one query, one competitor position and project links.
    // Refuse unsupported scope instead of extracting an unrelated number from a sentence.
    const topics = [
      /^(?:позици[яию]|позиці[яїю]|мест[ое]|місц[еі]|ranking|rank|position)$/,
      /^(?:спрос|попит|частотность|частотність|demand|volume)$/,
      /^(?:конкурент[ау]?|competitor)$/,
      /^(?:ссылк[иа]|ссылок|посилань|посилання|backlinks?|links?)$/
    ];
    const filler = new Set(('какая какой какое сколько где у на нас наша наш нашего проекта сайта в покажи по запросу запрос '+
      'яка який яке скільки де наша нашого проєкту сайту покажіть за запитом запит '+
      'what is the how many does have are our my for of project website site show me search query s').split(' '));
    function topic(text) {
      if (/[\p{L}\p{N}]\.[\p{L}\p{N}]|[/:@]/u.test(text)) return -1;
      const words=text.toLowerCase().match(/[\p{L}\p{N}]+/gu)||[];
      const found=new Set();
      for (const word of words) {
        if (filler.has(word)) continue;
        const index=topics.findIndex(pattern=>pattern.test(word));
        if (index<0) return -1;
        found.add(index);
      }
      if (found.size===1) return [...found][0];
      return found.size===2 && found.has(0) && found.has(2) ? 2 : -1;
    }
    function ask(text,index) {
      if (!text) return;
      const log = byId('dialog');
      const answer = buttons[index];
      const p = document.createElement('p');
      const b = document.createElement('b');
      b.textContent = text;
      p.append(b,document.createElement('br'));
      if (changed().length) {
        p.append(t('Сначала примените изменения фильтров.','Спочатку застосуйте зміни фільтрів.',
          'Apply your filter changes first.'));
      } else if(answer) {
        const a = document.createElement('a');
        a.href = answer.dataset.source;
        a.textContent = answer.dataset.answer+' ↗';
        p.append(a);
      } else p.append(t('Нет данных. Выберите одну из четырёх тем выше.','Даних немає. Виберіть одну з чотирьох тем вище.','No data. Choose one of the four topics above.'));
      log.append(p);
      if(log.childElementCount>10) log.firstElementChild.remove();
      question.value='';
    }
    buttons.forEach((button,i)=>button.addEventListener('click',()=>ask(button.textContent,i)));
    byId('ask').addEventListener('click',()=>{
      const value=question.value.trim();
      ask(value,topic(value));
    });
    question.addEventListener('keydown',event=>{if(event.key==='Enter')byId('ask').click();});
  }
})();
