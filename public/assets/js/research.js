'use strict';
(() => {
  const byId = id => document.getElementById(id);
  const lang = document.documentElement.lang;
  const t = (ru,uk,en) => ({ru,uk,en})[lang];
  const draft = byId('draft');
  if (draft) {
    const headline = byId('headline');
    const normalize = text => text.normalize('NFC').trim().toLowerCase().replace(/\s+/gu,' ');
    const target=byId('keyword')||document.createElement('input');
    if(!byId('editor')){
    target.id='draft-keyword';
    target.maxLength=160;
    target.value=draft.dataset.keyword;
    target.autocomplete='off';
    const label=document.createElement('label');
    label.append(t('Ваш поисковый запрос','Ваш пошуковий запит','Your target query'),target);
    headline.closest('label').before(label);
    const note=document.createElement('p');
    note.textContent=t('Проверка в этой вкладке. При смене запроса демоплан H2 отключается. Скопируйте текст перед уходом.',
      'Перевірка в цій вкладці. При зміні запиту демоплан H2 вимикається. Скопіюйте текст перед виходом.',
      'Checked in this tab. Changing the query disables the demo H2 outline. Copy your draft before leaving.');
    label.before(note);
    }
    const expected = byId('editor')?[]:[...byId('report-results').querySelectorAll('tbody tr')]
      .filter(row=>row.cells[0].textContent==='H2').map(row=>row.cells[1].textContent);
    function check() {
      const phrase = normalize(target.value);
      const escaped = phrase.replace(/[.*+?^${}()|[\]\\]/g,'\\$&');
      const exact = new RegExp('(?:^|[^\\p{L}\\p{M}\\p{N}_])'+escaped+'(?![\\p{L}\\p{M}\\p{N}_])','gu');
      const count = text => phrase && (normalize(text).match(exact)||[]).length;
      const outline=phrase===normalize(draft.dataset.keyword||"")?expected:[];
      const words = (draft.value.match(/[\p{L}\p{N}][\p{L}\p{N}\p{M}]*(?:['’‑-][\p{L}\p{N}\p{M}]+)*/gu)||[]).length;
      const headings = draft.value.split(/\r?\n/).map(normalize).filter(line=>line.startsWith('## ')).map(line=>line.slice(3));
      const unique = new Set(headings);
      const missing = outline.filter(title=>!unique.has(normalize(title)));
      const mentions = count(draft.value);
      const tips = [words+' '+t('слов','слів','words'), 'H2 × '+headings.length, phrase?phrase+' × '+mentions:t('Введите запрос','Введіть запит','Enter a query')];
      if(phrase&&!count(headline.value)) tips.push(t('Проверьте тему H1','Перевірте тему H1','Check H1 relevance'));
      if(!headings.length) tips.push(t('Добавьте подзаголовки','Додайте підзаголовки','Add headings'));
      if(phrase&&!mentions) tips.push(t('Раскройте тему запроса','Розкрийте тему запиту','Address the target query'));
      if(outline.length) tips.push(t('Совпадения H2 с ТЗ','Збіги H2 з ТЗ','Matching brief headings')+' '+(outline.length-missing.length)+'/'+outline.length);
      if(missing.length) tips.push(t('Сверьте с планом','Звірте з планом','Check against outline')+' — '+missing.join(', '));
      if(unique.size<headings.length) tips.push(t('Проверьте повторяющиеся H2','Перевірте повтори H2','Review duplicate headings'));
      byId('feedback').textContent = tips.join(' · ');
    }
    for(const node of [draft,headline,target]) node.addEventListener('input',check);
    check();
  }
  if(byId('editor'))return;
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
    const notes = [[about.getAttribute('aria-label')||about.querySelector('summary')?.textContent||'', about.querySelector('p').textContent]];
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
  const question = byId('question');
  if(question) {
    const notice=document.createElement('p');
    notice.id='chat-scope';
    notice.textContent=t('Демо по четырём темам ниже. Ответы берутся из примера. Вопросы не отправляются в ИИ.',
      'Демо за чотирма темами нижче. Відповіді з прикладу. Запитання не надсилаються до ШІ.',
      'Four demo topics below. Answers use sample data. Questions are not sent to an AI model.');
    byId('dialog').before(notice);
    question.setAttribute('aria-describedby',notice.id);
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

(() => {
  const root = document.getElementById('keywords');
  if (!root) return;
  const field = id => root.querySelector('#'+id);
  const t = (ru,uk,en) => ({ru,uk,en})[document.documentElement.lang];
  const cards = [...root.querySelectorAll('[data-key]')];
  const catalog = new Set(cards.map(c=>c.dataset.key));
  let version=0;
  function refresh(){
    const terms=new Set(field('batch').value.toLowerCase().split(/\r?\n/).map(x=>x.trim().replace(/\s+/g,' ')).filter(Boolean));
    const unknown=[...terms].filter(x=>!catalog.has(x));
    const intent=field('intent').value;
    const pages=new Map();
    const rows=[];
    for(const c of cards){
      const {key,volume,clicks}=c.dataset;
      c.hidden=terms.size>100 || (terms.size>0&&!terms.has(key)) ||
        key.split(' ').length<Number(field('min-words').value) ||
        (Number(field('min-demand').value)>0 && (!volume||Number(volume)<Number(field('min-demand').value))) ||
        (intent!==''&&intent!==c.dataset.intent);
      if(c.hidden) continue;
      const url=c.querySelector('select').value;
      rows.push([key,url,volume,clicks]);
      if(!pages.has(url)) pages.set(url,{n:0,sum:0});
      const p=pages.get(url);
      p.n++;
      p.sum=clicks===''||p.sum===null?null:p.sum+Number(clicks);
    }
    field('export-list').disabled=field('keep-list').disabled=!rows.length;
    const totals=[...pages].map(([url,p])=>url+' ≈ '+(p.sum??'—')+(p.n>1?' ⚠ '+p.n+' '+t('фраз','фраз','terms'):''));
    field('demand-status').textContent=terms.size>100?t('Лимит 100','Ліміт 100','Limit 100'):
      rows.length+' / '+cards.length+' · '+t('Вне каталога','Поза каталогом','Outside catalog')+' '+unknown.length+' · '+totals.join(' · ');
    return rows;
  }
  function record(text){
    const item=document.createElement('li');
    item.textContent=text;
    field('versions').prepend(item);
  }
  for(const c of cards){
    const select=c.querySelector('select');
    let last=select.value;
    select.addEventListener('change',()=>{
      record(c.dataset.key+' · '+last+' → '+select.value);
      last=select.value;
      refresh();
    });
  }
  root.addEventListener('input',refresh);
  const save=field('save-keywords');
  if(save) save.addEventListener('submit',event=>{
    const rows=refresh();
    if(!rows.length){event.preventDefault();return;}
    save.elements.namedItem('label').value=field('list-tag').value.trim()||'SEO';
    save.elements.namedItem('selection').value=JSON.stringify(rows.map(([keyword,target,volume])=>({keyword,target,volume})));
  });
  else field('keep-list').onclick=()=>{
    const rows=refresh();
    record('v'+(++version)+' · '+field('list-tag').value+' · '+rows.map(r=>r[0]+' → '+r[1]).join(', '));
  };
  field('export-list').onclick=()=>{
    const data=[['DEMO keyword','target','volume','estimated_clicks'],...refresh()];
    const csv=data.map(row=>row.map(v=>'"'+v.replaceAll('"','""')+'"').join(',')).join('\r\n');
    const link=document.createElement('a');
    link.href=URL.createObjectURL(new Blob([csv],{type:'text/csv;charset=utf-8'}));
    link.download='demo-keywords.csv';
    link.click();
    setTimeout(()=>URL.revokeObjectURL(link.href),1000);
  };
  refresh();
})();

(() => {
  const geo=document.getElementById('geo');
  if (!geo) return;
  const days=geo.querySelector('#geo-days');
  if (!days) return;
  const update=()=>{
    const date=new Date(Date.UTC(2026,10,28+Number(days.value)));
    const count=geo.querySelectorAll('.review-claim:checked').length;
    const label={ru:'На проверку',uk:'На перевірку',en:'For review'}[document.documentElement.lang];
    geo.querySelector('#geo-plan').textContent='v1 · 6 × 4 · '+date.toISOString().slice(0,10)+' UTC · '+label+' '+count;
  };
  geo.addEventListener('change',update);
  update();
})();
