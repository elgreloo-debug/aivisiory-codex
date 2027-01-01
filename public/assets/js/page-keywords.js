'use strict';
(() => {
  const by=id=>document.getElementById(id);
  const root=by('page-keywords'), selected=by('selected-url-id'), url=by('selected-url');
  if(!root||!selected||!url)return;
  const form=by('pk-form'), field=by('pk-terms'), save=by('pk-save'), reload=by('pk-reload');
  const status=by('pk-status'), suggestions=by('pk-suggestions'), review=by('pk-review');
  const lang=root.dataset.lang==='ua'?'uk':root.dataset.lang;
  const t=(ru,uk,en)=>lang==='ru'?ru:lang==='uk'?uk:en;
  const sources={
    query:t('Поисковый запрос','Пошуковий запит','Search query'),
    title:t('Заголовок вкладки','Заголовок вкладки','Page title'),
    h1:'H1',
    description:t('Метаописание','Метаопис','Meta description'),
    heading:t('Заголовок раздела','Заголовок розділу','Section heading'),
    path:t('Адрес страницы','Адреса сторінки','Page URL')
  };
  const failure=t('Не удалось обновить список. Повторите попытку.','Не вдалося оновити список. Спробуйте ще раз.','Could not refresh the list. Try again.');
  const conflict=t('Список изменился. Скопируйте свои фразы и обновите список.','Список змінився. Скопіюйте свої фрази й оновіть список.','The list changed. Copy your edits and reload the list.');
  const draft=t('Есть изменения. Сохраните список для проверки.','Є зміни. Збережіть список для перевірки.','Save your edits to check the phrases.');
  const caption=t('Точное совпадение фразы. Прочерк означает, что нет данных.','Точний збіг фрази. Риска означає, що даних немає.','Exact phrase matches. A dash means no data.');
  const message=(text='',state='idle')=>{
    status.textContent=text;
    status.dataset.state=state;
  };
  function add(parent,tag,text){
    const el=document.createElement(tag);
    el.textContent=text;
    parent.append(el);
    return el;
  }
  function table(rows,groups=[]){
    const insights=by('pk-insights');
    insights.replaceChildren();
    insights.hidden=!rows.length;
    review.replaceChildren();
    review.hidden=!rows.length;
    if(!rows.length)return;
    const unseen=rows.filter(row=>[row.title,row.h1,row.description].includes(false)&&![row.title,row.h1,row.description].includes(true));
    if(rows.every(row=>row.title===null&&row.h1===null&&row.description===null)){
      add(insights,'span',t('Нет заголовков или описания для сравнения. ','Немає заголовків або опису для порівняння. ','No titles, headings or descriptions to compare. '));
      add(insights,'a',t('Проверить страницу','Перевірити сторінку','Check page')+' →').href='#check-page';
    }else if(unseen.length){
      add(insights,'strong',t('Без совпадений в доступных полях','Без збігів у доступних полях','No match in available fields')+' · '+unseen.length);
      add(insights,'div',unseen.slice(0,3).map(r=>r.term).join(' · ')+(unseen.length>3?' …':''));
      add(insights,'span',t('Проверьте, соответствует ли страница этим запросам. Если да, уточните заголовок без лишних повторов.',
        'Перевірте, чи відповідає сторінка цим запитам. Якщо так, уточніть заголовок без зайвих повторів.',
        'Check whether this page answers these queries. If it does, clarify the title without repeating keywords.'));
    }else{
      add(insights,'span',t('Сверьте смысл заголовка с запросами посетителей в Search Console.',
        'Звірте зміст заголовка із запитами відвідувачів у Search Console.',
        'Compare your page title with visitor queries in Search Console.'));
    }
    if(groups.length){
      const box=add(insights,'details','');
      add(box,'summary',t('Группы фраз с общими словами','Групи фраз зі спільними словами','Groups with shared words')+' · '+groups.length);
      for(const group of groups)add(box,'div',group.join(' · '));
    }
    review.setAttribute('role','region');
    review.setAttribute('aria-label',caption);
    review.tabIndex=0;
    const table=add(review,'table','');
    table.className='pk-table';
    table.createCaption().textContent=caption;
    const head=table.createTHead().insertRow();
    for(const label of [t('Фраза','Фраза','Phrase'),sources.title,'H1',t('Описание','Опис','Description')])
      add(head,'th',label).scope='col';
    const labels={title:t('Заголовок','Заголовок','Title'),h1:'H1',description:t('Описание','Опис','Description')};
    const body=table.createTBody();
    for(const row of rows){
      const line=body.insertRow();
      add(line,'th',row.term).scope='row';
      for(const key of ['title','h1','description']){
        const value=row[key];
        const cell=add(line,'td',value===true?t('Да','Так','Yes'):value===false?t('Нет','Ні','No'):'—');
        cell.dataset.field=labels[key];
        cell.className=value===true?'pk-yes':value===false?'pk-no':'pk-unknown';
      }
    }
  }

  // Hold drafts only in the current tab. Each draft keeps its original revision.
  const pages=new Map();
  const key=()=>JSON.stringify([selected.value,url.textContent]);
  const current=page=>pages.get(key())===page;
  let active=null;
  function pageForSelection(){
    if(!/^[1-9]\d*$/.test(selected.value)||!Number.isSafeInteger(Number(selected.value)))return null;
    const id=key();
    if(!pages.has(id))pages.set(id,{id:selected.value,data:null,edit:null,busy:false,refresh:false,conflict:false});
    return pages.get(id);
  }
  const canonical=s=>s.normalize('NFC').trim().replace(/\s+/gu,' ').replace(/[’ʼ‘]/gu,"'").replace(/[‐‑]/gu,'-').toLowerCase();
  function controls(){
    const busy=!!active?.busy;
    form.setAttribute('aria-busy',String(busy));
    save.setAttribute('aria-busy',String(active?.busy==='save'));
    field.disabled=busy||!active?.data;
    save.disabled=field.disabled||active.conflict;
    reload.disabled=busy||!active;
    const words=new Set(field.value.split('\n').map(canonical).filter(Boolean));
    by('pk-count').textContent=String(words.size);
    for(const button of suggestions.querySelectorAll('.pk-chip')){
      const chosen=words.has(canonical(button.textContent));
      button.disabled=field.disabled||chosen;
      button.setAttribute('aria-pressed',String(chosen));
    }
  }
  function draw(page){
    if(!current(page))return;
    const data=page.data;
    field.value=page.edit?.value??data.keywords.map(row=>row.term).join('\n');
    suggestions.replaceChildren();
    for(const item of data.suggestions){
      const button=add(suggestions,'button',item.term);
      button.type='button';
      button.className='pk-chip';
      button.dataset.source=item.source;
      button.title=sources[item.source];
      button.setAttribute('aria-label',t('Добавить','Додати','Add')+' '+item.term+' · '+button.title);
      button.addEventListener('click',()=>{
        if(!current(page)||page.busy||button.disabled)return;
        const value=field.value.trimEnd();
        field.value=(value?value+'\n':'')+item.term;
        field.dispatchEvent(new Event('input',{bubbles:true}));
        field.focus({preventScroll:true});
        field.setSelectionRange(field.value.length,field.value.length);
      });
    }
    if(!data.suggestions.length)add(suggestions,'p',t('Новых подсказок пока нет. Можно добавить свои фразы.','Нових підказок поки немає. Можна додати власні фрази.','No new suggestions yet. You can add your own phrases.'));
    table(data.keywords,data.groups);
  }
  function validate(data,page){
    if(data?.url_id!==Number(page.id)||!Number.isSafeInteger(data.revision)||data.revision<0||
        !Array.isArray(data.groups)||!data.groups.every(g=>Array.isArray(g)&&g.every(term=>typeof term==='string'))||
        !Array.isArray(data.keywords)||!Array.isArray(data.suggestions)||
        !data.keywords.every(row=>typeof row?.term==='string'&&['title','h1','description'].every(k=>row[k]===null||typeof row[k]==='boolean'))||
        !data.suggestions.every(row=>typeof row?.term==='string'&&Object.hasOwn(sources,row.source)))throw Error();
  }
  async function request(page,action='load'){
    if(!page||!current(page))return;
    if(page.busy){
      if(action==='load')page.refresh=true;
      return;
    }
    const writing=action==='save';
    if(writing&&(!page.data||page.conflict))return;
    page.busy=action;
    controls();
    message(writing?t('Сохраняем…','Зберігаємо…','Saving…'):t('Загружаем…','Завантажуємо…','Loading…'),'busy');
    const params=new URLSearchParams({project_id:root.dataset.project,url_id:page.id,lang,page_keywords:'1'});
    const config={credentials:'same-origin',cache:'no-store',redirect:'error'};
    if(writing){
      config.method='POST';
      config.body=new URLSearchParams({
        csrf:form.elements.namedItem('csrf').value,
        revision:String(page.edit?.revision??page.data.revision),
        terms:field.value
      });
    }
    let ok=false;
    try{
      const response=await fetch('/aivisiory/analysis-workspace?'+params,config);
      if(!response.ok){
        const denied=[401,403].includes(response.status);
        if(denied){
          page.data=null;
          page.edit=null;
          if(current(page)){
            field.value='';
            suggestions.replaceChildren();
            table([]);
          }
        }
        if(response.status===409)page.conflict=true;
        if(current(page)){
          const errors={
            409:conflict,
            422:t('Проверьте фразы. До 50 строк по 120 символов без HTML.','Перевірте фрази. До 50 рядків по 120 символів без HTML.','Check your phrases. Use up to 50 lines of 120 characters each without HTML.')
          };
          const auth=t('Проверьте доступ к проекту и войдите снова.','Перевірте доступ до проєкту й увійдіть знову.','Check your project access and sign in again.');
          message(denied?auth:errors[response.status]||failure,'error');
        }
        return;
      }
      const data=await response.json();
      validate(data,page);
      page.data=data;
      if(writing||action==='reload')page.edit=null;
      page.conflict=!!page.edit&&data.revision!==page.edit.revision;
      ok=true;
      if(!current(page))return;
      draw(page);
      if(page.conflict)message(conflict,'error');
      else if(page.edit)message(draft,'draft');
      else if(writing)message(t('Список сохранён.','Список збережено.','List saved.'),'success');
      else message();
    }catch{
      if(current(page))message(failure,'error');
    }finally{
      page.busy=false;
      const refresh=page.refresh;
      page.refresh=false;
      if(current(page)){
        controls();
        if(ok&&refresh&&root.open)request(page);
      }
    }
  }
  function selectPage(){
    active=pageForSelection();
    by('pk-url').textContent=url.textContent;
    field.value='';
    suggestions.replaceChildren();
    table([]);
    message(active?'':t('Выберите страницу.','Виберіть сторінку.','Select a page.'));
    if(active?.data)draw(active);
    controls();
    if(root.open)request(active);
  }
  field.addEventListener('input',()=>{
    if(!active?.data||!current(active)||active.busy)return;
    const original=active.data.keywords.map(row=>row.term).join('\n');
    active.edit=field.value===original?null:{value:field.value,revision:active.edit?.revision??active.data.revision};
    if(!active.edit)active.conflict=false;
    if(active.conflict)message(conflict,'error');
    else if(active.edit)message(draft,'draft');
    else message();
    controls();
  });
  form.addEventListener('submit',event=>{
    event.preventDefault();
    if(active&&!save.disabled)request(active,'save');
  });
  reload.addEventListener('click',()=>{
    if(active?.edit&&!window.confirm(t('Заменить изменения сохранённым списком?','Замінити зміни збереженим списком?','Replace your edits with the saved list?')))return;
    request(active,'reload');
  });
  selected.addEventListener('change',selectPage);
  document.addEventListener('aiv:page-check-saved',()=>{if(root.open)request(active);});
  root.addEventListener('toggle',()=>{if(root.open&&!active?.busy)request(active);});
  function openHash(){
    if(location.hash==='#page-keywords')root.open=true;
  }
  window.addEventListener('hashchange',openHash);
  selectPage();
  openHash();
})();
