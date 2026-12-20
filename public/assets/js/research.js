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
    const rows = Array.from(document.querySelectorAll('table tr'), row =>
      Array.from(row.cells, td => cell(td.textContent)).join(','));
    const csv = ['DEMO,'+cell(document.querySelector('h1').textContent)+',2026-11-28', ...rows].join('\r\n');
    const url = URL.createObjectURL(new Blob(['\ufeff', csv],{type:'text/csv;charset=utf-8'}));
    const link = document.createElement('a');
    link.href = url;
    link.download = button.dataset.file+'.csv';
    link.click();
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
