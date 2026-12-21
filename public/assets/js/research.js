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
    function check() {
      const phrase = draft.dataset.keyword.toLowerCase();
      const words = draft.value.trim().split(/\s+/).filter(Boolean).length;
      const headings = (draft.value.match(/^##\s+\S/gm)||[]).length;
      const mentions = draft.value.toLowerCase().split(phrase).length-1;
      const tips = [words+' '+t('слов','слів','words'), 'H2 × '+headings, phrase+' × '+mentions];
      if(!headline.value.toLowerCase().includes(phrase)) tips.push(t('Проверьте тему H1','Перевірте тему H1','Check H1 relevance'));
      if(!headings) tips.push(t('Добавьте подзаголовки','Додайте підзаголовки','Add headings'));
      if(!mentions) tips.push(t('Раскройте тему запроса','Розкрийте тему запиту','Address the target query'));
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
