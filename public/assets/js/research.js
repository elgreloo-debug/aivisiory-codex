'use strict';
(() => {
  const byId = id => document.getElementById(id);
  const lang = document.documentElement.lang;
  const t = (ru,uk,en) => ({ru,uk,en})[lang];
  const button = byId('download');
  button.addEventListener('click', () => {
    const cell = text => {
      const safe = /^[\s]*[=+@-]/.test(text) ? "'"+text : text;
      return '"'+safe.replaceAll('"','""')+'"';
    };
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
      notes.push([block.querySelector('h2').textContent, block.querySelector('p').textContent,
        block.querySelector('a')?.textContent || '']);
    }
    const width = Math.max(3,table[0].length);
    const csv = [...metadata, [], ...table, [], ...notes]
      .map(row => Array.from({length:width},(_,i) => cell(row[i] ?? '')).join(',')).join('\r\n');
    const url = URL.createObjectURL(new Blob(['\ufeff', csv],{type:'text/csv;charset=utf-8'}));
    const link = document.createElement('a');
    link.href = url;
    link.download = button.dataset.file+'.csv';
    link.hidden = true;
    document.body.append(link);
    link.click();
    link.remove();
    setTimeout(()=>URL.revokeObjectURL(url), 1000);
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
    const match = [/позици|позиці|место|місце|rank|position/i,/спрос|попит|частот|demand|volume/i,/конкур|competitor/i,/ссыл|посилан|links/i];
    function ask(text,index) {
      if (!text) return;
      const log = byId('dialog');
      const answer = buttons[index];
      const p = document.createElement('p');
      const b = document.createElement('b');
      b.textContent = text;
      p.append(b,document.createElement('br'));
      if(answer) {
        const a = document.createElement('a');
        a.href = answer.dataset.source;
        a.textContent = answer.dataset.answer+' ↗';
        p.append(a);
      } else p.append(t('Нет данных. Выберите тему ниже.','Даних немає. Виберіть тему нижче.','No data. Choose a topic below.'));
      log.append(p);
      if(log.childElementCount>10) log.firstElementChild.remove();
      question.value='';
    }
    buttons.forEach((button,i)=>button.addEventListener('click',()=>ask(button.textContent,i)));
    byId('ask').addEventListener('click',()=>{
      const value=question.value.trim();
      ask(value,/конкур|competitor/i.test(value)?2:match.findIndex(re=>re.test(value)));
    });
    question.addEventListener('keydown',event=>{if(event.key==='Enter')byId('ask').click();});
  }
})();
