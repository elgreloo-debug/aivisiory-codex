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
  // File previews stay separate from typed text until the client explicitly appends them.
  const file=by('pk-file'),fileStatus=by('pk-file-status'),preview=by('pk-preview');
  const column=by('pk-column'),header=by('pk-header'),find=by('pk-find');
  const candidates=by('pk-candidates'),append=by('pk-append'),toggle=by('pk-toggle');
  const back=by('pk-back'),next=by('pk-next'),position=by('pk-position');
  const pageSize=24;
  let upload=null,selection=null;
  function fileMessage(text='',state='idle'){
    fileStatus.textContent=text;
    fileStatus.dataset.state=state;
  }
  function closePreview(clearFile=true){
    if(upload)upload.abort();
    upload=null;
    selection=null;
    preview.hidden=true;
    candidates.replaceChildren();
    column.replaceChildren();
    fileMessage();
    file.removeAttribute('aria-busy');
    if(clearFile)file.value='';
  }
  function choices(){
    if(!selection||selection.owner!==active||!current(active))return;
    const s=selection,room=s.room-s.chosen.size;
    const rows=s.filtered.slice(s.start,s.start+pageSize);
    const disabled=!!active.busy||!!active.conflict||!!upload;
    for(const item of candidates.querySelectorAll('input'))item.disabled=disabled||(!item.checked&&room<=0);
    append.disabled=disabled||!s.chosen.size;
    toggle.disabled=disabled||!s.room||!s.items.length||(!s.chosen.size&&!s.filtered.length);
    toggle.textContent=s.chosen.size?t('Снять выбор','Зняти вибір','Clear selection'):t('Выбрать первые','Вибрати перші','Select first')+' '+Math.min(s.room,s.filtered.length);
    by('pk-summary').textContent=[
      t('Выбрано','Вибрано','Selected')+' '+s.chosen.size+' / '+s.room,
      t('Новых','Нових','New')+' '+s.items.length,
      t('Повторов','Повторів','Duplicates')+' '+s.repeats,
      t('Пропущено','Пропущено','Skipped')+' '+s.data.invalid
    ].join(' · ');
    back.disabled=s.start===0;
    next.disabled=s.start+pageSize>=s.filtered.length;
    position.textContent=rows.length?(s.start+1)+'–'+(s.start+rows.length)+' / '+s.filtered.length:'0';
    position.parentElement.hidden=s.filtered.length<=pageSize;
  }
  function drawChoices(){
    if(!selection)return;
    const s=selection;
    candidates.replaceChildren();
    for(const term of s.filtered.slice(s.start,s.start+pageSize)){
      const label=add(candidates,'label','');
      const box=document.createElement('input');
      box.type='checkbox';
      box.checked=s.chosen.has(term);
      label.append(box,document.createTextNode(term));
      box.addEventListener('change',()=>{
        if(box.checked&&s.chosen.size<s.room)s.chosen.add(term);
        else s.chosen.delete(term);
        box.checked=s.chosen.has(term);
        choices();
      });
    }
    if(!s.filtered.length)add(candidates,'p',t('Нет новых фраз. Проверьте столбец и фильтр.','Немає нових фраз. Перевірте стовпець і фільтр.','No new phrases. Check the column and filter.'));
    choices();
  }
  function prepareChoices(data){
    const existing=new Set(field.value.split('\n').map(canonical).filter(Boolean));
    const room=Math.max(0,50-existing.size);
    const items=data.terms.filter(term=>!existing.has(canonical(term)));
    const previous=selection?.data===data?selection:null;
    if(!previous)find.value='';
    const search=canonical(find.value);
    const filtered=search?items.filter(term=>canonical(term).includes(search)):items;
    const chosen=previous?items.filter(term=>previous.chosen.has(term)):data.project_queries?[]:items;
    selection={owner:active,items,filtered,data,room,start:previous&&previous.start<filtered.length?previous.start:0,
      repeats:data.duplicates+data.terms.length-items.length,chosen:new Set(chosen.slice(0,room))};
    header.checked=data.header;
    column.replaceChildren();
    data.columns.forEach((label,i)=>{
      const name=String.fromCharCode(65+(i%26));
      const prefix=(i>=26?'A':'')+name;
      const option=add(column,'option',prefix+(label?' · '+label:''));
      option.value=String(i);
    });
    column.value=String(data.column);
    column.closest('.pk-tools').hidden=!!data.project_queries;
    preview.hidden=false;
    drawChoices();
    const note=room===0?t('Лимит в 50 фраз достигнут. Освободите место в списке.','Ліміт у 50 фраз досягнуто. Звільніть місце в списку.','The list already has 50 phrases. Remove some first.'):
      !previous&&items.length>room?t('Отмечены первые доступные фразы. Выбор можно изменить.','Позначено перші доступні фрази. Вибір можна змінити.','The first available phrases are selected. Adjust the selection below.'):
      t('Проверьте выбор перед добавлением.','Перевірте вибір перед додаванням.','Review your selection before adding it.');
    const projectNotice=t('Запросы всего проекта по убыванию показов. Отметьте только подходящие этой странице.',
      'Запити всього проєкту за спаданням показів. Позначте лише доречні для цієї сторінки.',
      'Project queries sorted by impressions. Select only those relevant to this page.');
    fileMessage(file.files[0].name+' · '+(data.project_queries&&room?projectNotice:note));
  }
  async function previewFile(reselect=false){
    const page=active,source=file.files[0];
    if(!source||!page?.data||page.busy||page.conflict||!current(page))return;
    const body=new FormData();
    body.set('csrf',form.elements.namedItem('csrf').value);
    body.set('preview','1');
    body.set('keyword_file',source);
    if(reselect){
      body.set('column',column.value);
      body.set('header',header.checked?'1':'0');
    }
    closePreview(false);
    const errors={
      LIMIT:t('До 2 МБ, 10 000 строк, 32 столбцов и 100 000 ячеек.','До 2 МБ, 10 000 рядків, 32 стовпців і 100 000 клітинок.','Limit 2 MB, 10,000 rows, 32 columns and 100,000 cells.'),
      FORMAT:t('Выберите TXT, CSV, TSV, XLSX или ZIP Search Console.','Виберіть TXT, CSV, TSV, XLSX або ZIP Search Console.','Choose TXT, CSV, TSV, XLSX or Search Console ZIP.'),
      ENCODING:t('Сохраните текстовый файл в UTF-8.','Збережіть текстовий файл у UTF-8.','Save the text file as UTF-8.'),
      INVALID:t('Не удалось разобрать файл. Проверьте формат и строки.','Не вдалося прочитати файл. Перевірте формат і рядки.','Could not read the file. Check the format and rows.')
    };
    if(source.size>2000000){
      file.value='';
      fileMessage(errors.LIMIT,'error');
      return;
    }
    const task=upload=new AbortController();
    fileMessage(t('Проверяем файл…','Перевіряємо файл…','Reading file…'),'busy');
    file.setAttribute('aria-busy','true');
    const params=new URLSearchParams({project_id:root.dataset.project,url_id:page.id,lang,page_keywords:'1'});
    try{
      const response=await fetch('/aivisiory/analysis-workspace?'+params,
        {method:'POST',body,credentials:'same-origin',cache:'no-store',redirect:'error',signal:task.signal});
      const data=await response.json();
      if(task!==upload||!current(page))return;
      if(!response.ok)throw Error(Object.hasOwn(errors,data.error)?data.error:'REQUEST');
      if(data.url_id!==Number(page.id)||!Array.isArray(data.terms)||!Array.isArray(data.columns))throw Error('INVALID');
      upload=null;
      prepareChoices(data);
    }catch(error){
      if(task!==upload||!current(page))return;
      file.value='';
      fileMessage(errors[error.message]||failure,'error');
    }finally{
      if(task===upload)upload=null;
      if(!upload)file.removeAttribute('aria-busy');
    }
  }
  file.addEventListener('change',()=>{if(file.files.length)previewFile();else closePreview();});
  column.addEventListener('change',()=>previewFile(true));
  header.addEventListener('change',()=>previewFile(true));
  find.addEventListener('input',()=>{
    if(!selection)return;
    selection.filtered=selection.items.filter(term=>canonical(term).includes(canonical(find.value)));
    selection.start=0;
    drawChoices();
  });
  toggle.addEventListener('click',()=>{
    if(!selection)return;
    selection.chosen=selection.chosen.size?new Set():new Set(selection.filtered.slice(0,selection.room));
    drawChoices();
  });
  for(const [button,delta] of [[next,pageSize],[back,-pageSize]])button.addEventListener('click',()=>{
    if(!selection||button.disabled)return;
    selection.start+=delta;
    drawChoices();
    candidates.scrollTop=0;
  });
  by('pk-cancel').addEventListener('click',()=>{closePreview();file.focus();});
  append.addEventListener('click',()=>{
    if(!selection||append.disabled||active!==selection.owner||!current(active))return;
    const terms=selection.items.filter(item=>selection.chosen.has(item));
    const unique=new Map();
    for(const line of field.value.split('\n')){
      const key=canonical(line);
      if(key&&!unique.has(key))unique.set(key,line);
    }
    closePreview();
    field.value=[...unique.values(),...terms].join('\n');
    field.dispatchEvent(new Event('input',{bubbles:true}));
    field.focus();
    field.setSelectionRange(field.value.length,field.value.length);
  });
  function controls(){
    const busy=!!active?.busy;
    form.setAttribute('aria-busy',String(busy));
    save.setAttribute('aria-busy',String(active?.busy==='save'));
    // A same-page analysis refresh must not interrupt typing or drop the caret.
    field.disabled=!active?.data||(busy&&active.busy!=='load');
    save.disabled=busy||field.disabled||active.conflict;
    file.disabled=save.disabled;
    if(selection)choices();
    reload.disabled=busy||!active;
    const words=new Set(field.value.split('\n').map(canonical).filter(Boolean));
    by('pk-count').textContent=String(words.size);
    for(const button of suggestions.querySelectorAll('.pk-chip')){
      const chosen=words.has(canonical(button.textContent));
      button.disabled=busy||field.disabled||chosen;
      button.setAttribute('aria-pressed',String(chosen));
    }
  }
  function draw(page){
    if(!current(page))return;
    const data=page.data;
    const value=page.edit?.value??data.keywords.map(row=>row.term).join('\n');
    if(field.value!==value){
      field.value=value;
      // Another tab may have changed the saved list while this preview was open.
      if(selection)prepareChoices(selection.data);
    }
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
    if(action!=='load')closePreview();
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
            closePreview();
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
    closePreview();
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
    if(!active?.data||!current(active)||field.disabled)return;
    if(selection)prepareChoices(selection.data);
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
