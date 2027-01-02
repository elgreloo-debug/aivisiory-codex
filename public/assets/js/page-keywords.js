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
  const uncertain=t('Сохранение не подтверждено. Фразы остались в форме. Повторите сохранение после восстановления связи.',
    'Збереження не підтверджено. Фрази залишилися у формі. Повторіть збереження після відновлення зв’язку.',
    'Save not confirmed. Your phrases are still in the form. Save again when reconnected.');
  const auth=t('Проверьте доступ к проекту и войдите снова.','Перевірте доступ до проєкту й увійдіть знову.','Check your project access and sign in again.');
  const conflict=t('Список изменился. Сравните версии перед сохранением.','Список змінився. Порівняйте версії перед збереженням.','The list changed. Compare versions before saving.');
  const draft=t('Есть изменения. Сохраните список для проверки.','Є зміни. Збережіть список для перевірки.','Save your edits to check the phrases.');
  const caption=t('Точное совпадение фразы. Прочерк означает, что нет данных.','Точний збіг фрази. Риска означає, що даних немає.','Exact phrase matches. A dash means no data.');
  const message=(text='',state='idle')=>{
    field.removeAttribute('aria-invalid');
    field.setAttribute('aria-describedby','pk-limit');
    status.textContent=text;
    status.dataset.state=state;
  };
  function add(parent,tag,text){
    const el=document.createElement(tag);
    el.textContent=text;
    parent.append(el);
    return el;
  }
  // Only the editor can replace a list. Filters update a separate, read-only window.
  const results=by('pk-results'),search=by('pk-search'),more=by('pk-more'),note=by('pk-review-note');
  const edit=by('pk-edit'),collapsed=by('pk-collapsed'),matched=by('pk-matched');
  const columns={term:t('Фраза','Фраза','Phrase'),title:sources.title,h1:'H1',description:t('Описание','Опис','Description')};
  const labels={...columns,title:t('Заголовок','Заголовок','Title')};
  const yes=t('Да','Так','Yes'),no=t('Нет','Ні','No');
  const empty=t('Совпадений нет. Измените запрос.','Збігів немає. Змініть запит.','No matches. Try another search.');
  const changed=t('Данные изменились. Обновите список.','Дані змінилися. Оновіть список.','The data changed. Reload the list.');
  let listing=null,delayed,reading;
  function cancelRead(){
    clearTimeout(delayed);
    if(reading)reading.abort();
    reading=null;
    results.setAttribute('aria-busy','false');
    more.disabled=false;
  }
  function validRows(rows){
    return Array.isArray(rows)&&rows.every(row=>typeof row?.term==='string'&&
      ['title','h1','description'].every(k=>row[k]===null||typeof row[k]==='boolean'));
  }
  function validateReview(data,page){
    const r=data?.review;
    if(data?.url_id!==Number(page.id)||!Number.isSafeInteger(data.revision)||data.revision<0||
      !r||!Number.isInteger(r.page)||r.page<1||r.page>3||r.size!==20||
      !Number.isInteger(r.total)||r.total<0||r.total>50||!Number.isInteger(r.matched)||r.matched<0||r.matched>r.total||
      !['asc','desc'].includes(r.dir)||!['original',...Object.keys(columns)].includes(r.sort)||
      typeof r.q!=='string'||!/^[a-f0-9]{64}$/.test(r.snapshot)||!validRows(data.keywords)||
      data.keywords.length!==Math.min(r.size,r.matched-(r.page-1)*r.size))throw Error();
  }
  function drawWindow(rows,state,appendRows){
    const focusAfterAppend=appendRows&&[more,document.body].includes(document.activeElement);
    if(!appendRows){
      review.querySelector('tbody').replaceChildren();
      review.scrollTop=0;
    }
    const body=review.querySelector('tbody');
    for(const row of rows){
      const line=body.insertRow();
      add(line,'th',row.term).scope='row';
      for(const key of ['title','h1','description']){
        const value=row[key];
        const cell=add(line,'td',value===true?yes:value===false?no:'—');
        cell.dataset.field=labels[key];
        cell.className=value===true?'pk-yes':value===false?'pk-no':'pk-unknown';
      }
    }
    for(const btn of review.querySelectorAll('[data-pk-sort]')){
      const selected=btn.dataset.pkSort===state.sort;
      btn.lastChild.textContent=selected?(state.dir==='desc'?'↓':'↑'):'↕';
      if(selected)btn.parentElement.setAttribute('aria-sort',state.dir==='asc'?'ascending':'descending');
      else btn.parentElement.removeAttribute('aria-sort');
    }
    matched.textContent=body.rows.length+' / '+state.matched;
    note.textContent=state.matched?'':empty;
    more.hidden=body.rows.length>=state.matched;
    if(appendRows){
      const next=body.rows[(state.page-1)*state.size];
      const head=review.querySelector('thead');
      if(next)review.scrollTop+=next.getBoundingClientRect().top-review.getBoundingClientRect().top-head.offsetHeight-2;
      if(more.hidden&&focusAfterAppend)review.focus({preventScroll:true});
    }
    listing=state;
  }
  function readWindow(sort,dir,appendRows=false,delay=0){
    const page=active,state=listing;
    if(!page?.data||!current(page)||!state)return;
    cancelRead();
    const q=search.value.trim();
    const number=appendRows?state.page+1:1;
    more.disabled=true;
    results.setAttribute('aria-busy','true');
    const controller=reading=new AbortController();
    delayed=setTimeout(async()=>{
      const query=new URLSearchParams({project_id:root.dataset.project,url_id:page.id,lang,page_keywords:'1',
        pk_q:q,pk_sort:sort,pk_dir:dir,pk_page:String(number),pk_snapshot:state.snapshot});
      const stale=()=>reading!==controller||!current(page)||listing!==state;
      const timeout=setTimeout(()=>controller.abort(),15000);
      try{
        const response=await fetch('/aivisiory/analysis-workspace?'+query,{
          headers:{'X-AIV-Keyword-View':'review'},cache:'no-store',credentials:'same-origin',redirect:'error',signal:controller.signal});
        if(stale())return;
        if(response.status===403||response.status===401){
          clearDenied(page);
          controls();
          message(t('Проверьте доступ к проекту.','Перевірте доступ до проєкту.','Check your project access.'),'error');
          return;
        }
        if(response.status===409){
          more.hidden=true;
          note.textContent=changed;
          return;
        }
        if(!response.ok)throw Error();
        const data=await response.json();
        if(stale())return;
        validateReview(data,page);
        const next=data.review;
        if(data.revision!==page.data.revision||next.snapshot!==state.snapshot||next.page!==number||
           next.sort!==sort||next.dir!==dir||next.q!==q||next.total!==state.total||
           (appendRows&&(next.matched!==state.matched||state.q!==q)))throw Error();
        // Check the entire SQL window before modifying the table or its retry cursor.
        const known=new Set();
        if(appendRows){
          const previous=review.querySelectorAll('tbody th');
          if(previous.length!==(number-1)*state.size)throw Error();
          for(const term of previous)known.add(term.textContent);
        }
        for(const row of data.keywords){
          if(!row.term.trim()||known.has(row.term))throw Error();
          known.add(row.term);
        }
        drawWindow(data.keywords,next,appendRows);
      }catch{
        if(!stale()){
          note.textContent=failure;
          more.hidden=state.q!==q||state.page*state.size>=state.matched;
        }
      }finally{
        clearTimeout(timeout);
        if(reading===controller)cancelRead();
      }
    },delay);
  }
  search.addEventListener('input',()=>{if(listing)readWindow(listing.sort,listing.dir,false,240);});
  search.addEventListener('keydown',event=>{
    if(event.key==='Enter'&&listing){event.preventDefault();readWindow(listing.sort,listing.dir);}
  });
  more.addEventListener('click',()=>{
    if(listing&&!more.disabled&&!more.hidden)readWindow(listing.sort,listing.dir,true);
  });
  function table(rows,groups=[],state=null){
    cancelRead();
    listing=null;
    search.value='';
    results.hidden=!rows.length;
    const insights=by('pk-insights');
    insights.replaceChildren();
    insights.hidden=!rows.length;
    review.replaceChildren();
    review.hidden=!rows.length;
    if(!rows.length)return;
    if(!state.has_fields){
      add(insights,'span',t('Нет заголовков или описания для сравнения. ','Немає заголовків або опису для порівняння. ','No titles, headings or descriptions to compare. '));
      add(insights,'a',t('Проверить страницу','Перевірити сторінку','Check page')+' →').href='#check-page';
    }else if(state.unmatched){
      add(insights,'strong',t('Без совпадений в доступных полях','Без збігів у доступних полях','No match in available fields')+' · '+state.unmatched);
      add(insights,'div',state.examples.join(' · ')+(state.unmatched>3?' …':''));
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
    for(const [key,label] of Object.entries(columns)){
      const th=add(head,'th','');
      th.scope='col';
      const btn=add(th,'button',label);
      btn.type='button';
      btn.dataset.pkSort=key;
      add(btn,'span','↕').setAttribute('aria-hidden','true');
      btn.addEventListener('click',()=>{
        if(listing)readWindow(key,listing.sort===key&&listing.dir==='asc'?'desc':'asc');
      });
    }
    table.createTBody();
    drawWindow(rows,state,false);
  }

  // Hold drafts only in the current tab. Each draft keeps its original revision.
  const pages=new Map();
  // A single textarea serves every page. Consult the drafts at switch time,
  // including an empty edit that would remove all saved phrases.
  document.addEventListener('aiv:before-project-switch',event=>{
    if(file.files.length){event.preventDefault();return;}
    for(const page of pages.values()){
      if(page.edit||page.busy==='save'){event.preventDefault();return;}
    }
  });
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
    find.value='';
    preview.hidden=true;
    candidates.replaceChildren();
    column.replaceChildren();
    fileMessage();
    file.removeAttribute('aria-busy');
    if(clearFile)file.value='';
  }
  // Scope bulk changes to the search, across preview pages. At most 50
  // terms can be selected even if the file has thousands of candidates.
  function matchingChoices(s){
    const query=canonical(find.value);
    return [...s.chosen].filter(term=>canonical(term).includes(query));
  }
  function choices(){
    if(!selection||selection.owner!==active||!current(active))return;
    const s=selection,room=s.room-s.chosen.size;
    const rows=s.filtered.slice(s.start,s.start+pageSize);
    const disabled=!!active.busy||!!active.conflict||!!upload;
    for(const item of candidates.querySelectorAll('input'))item.disabled=disabled||(!item.checked&&room<=0);
    append.disabled=disabled||!s.chosen.size;
    const matching=matchingChoices(s).length;
    const hidden=s.chosen.size-matching;
    const available=Math.min(room,s.filtered.length);
    toggle.disabled=disabled||(!matching&&!available);
    toggle.textContent=matching
      ? (canonical(find.value)?t('Снять выбор с найденных фраз','Зняти вибір зі знайдених фраз','Clear matching selections'):t('Снять выбор','Зняти вибір','Clear selection'))
      : available?t('Выбрать первые','Вибрати перші','Select first')+' '+available:t('Выбрать','Вибрати','Select');
    const totals=[
      t('Выбрано','Вибрано','Selected')+' '+s.chosen.size+' / '+s.room,
      t('Новых','Нових','New')+' '+s.items.length,
      t('Повторов','Повторів','Duplicates')+' '+s.repeats,
      t('Пропущено','Пропущено','Skipped')+' '+s.data.invalid
    ];
    if(hidden)totals.push(t('Выбрано вне фильтра','Вибрано поза фільтром','Selected outside filter')+' '+hidden);
    by('pk-summary').textContent=totals.join(' · ');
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
    if(page.data.deferred){
      await request(page,'edit');
      if(!current(page)||page.data?.deferred!==false||file.files[0]!==source)return;
    }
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
    const timeout=setTimeout(()=>task.abort(),15000);
    fileMessage(t('Проверяем файл…','Перевіряємо файл…','Reading file…'),'busy');
    file.setAttribute('aria-busy','true');
    const params=new URLSearchParams({project_id:root.dataset.project,url_id:page.id,lang,page_keywords:'1'});
    try{
      const response=await fetch('/aivisiory/analysis-workspace?'+params,
        {method:'POST',body,credentials:'same-origin',cache:'no-store',redirect:'error',signal:task.signal});
      if(task!==upload||!current(page))return;
      if([401,403].includes(response.status)){
        clearDenied(page);
        controls();
        message(auth,'error');
        return;
      }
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
      clearTimeout(timeout);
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
    if(!selection||toggle.disabled||selection.owner!==active||!current(active))return;
    const matching=matchingChoices(selection);
    if(matching.length){
      for(const term of matching)selection.chosen.delete(term);
    }else{
      const room=selection.room-selection.chosen.size;
      for(const term of selection.filtered.slice(0,room))selection.chosen.add(term);
    }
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
  // The comparison is read-only. A merge rebases only the draft, never a write.
  const compare=add(reload.parentElement,'button',t('Сравнить версии','Порівняти версії','Compare versions'));
  compare.type='button';compare.id='pk-compare';compare.hidden=true;
  const comparison=add(form,'div','');
  comparison.id='pk-comparison';comparison.hidden=true;
  compare.setAttribute('aria-controls',comparison.id);
  const savedLabel=add(comparison,'label',t('Сохранённая версия','Збережена версія','Saved version'));
  const savedCopy=add(comparison,'textarea','');
  savedCopy.id=savedLabel.htmlFor='pk-saved-copy';
  savedCopy.readOnly=true;savedCopy.rows=4;
  const detail=add(comparison,'p','');
  detail.id='pk-merge-note';detail.setAttribute('role','status');
  const extra=add(comparison,'ul','');
  extra.id='pk-additions';
  const merge=add(comparison,'button',t('Перенести новые фразы','Перенести нові фрази','Add new phrases to saved version'));
  merge.type='button';merge.id='pk-merge';merge.setAttribute('aria-describedby',detail.id);
  function combined(page){
    const saved=originalTerms(page.data).split('\n').filter(Boolean);
    const known=new Set([...saved,...page.edit.base.split('\n')].map(canonical));
    const additions=[];
    for(const term of page.edit.value.split('\n')){
      const key=canonical(term);
      if(key&&!known.has(key)){
        known.add(key);
        additions.push(term.trim());
      }
    }
    return {additions,terms:[...saved,...additions]};
  }
  function showComparison(busy){
    compare.hidden=!active?.conflict||!active?.edit;
    compare.disabled=busy;
    comparison.hidden=compare.hidden||!active.compared||active.data.deferred;
    compare.setAttribute('aria-expanded',String(!comparison.hidden));
    extra.replaceChildren();
    if(comparison.hidden){savedCopy.value='';detail.textContent='';merge.disabled=true;return;}
    savedCopy.value=originalTerms(active.data);
    const {terms,additions}=combined(active);
    const overflow=terms.length>50;
    if(!overflow)for(const term of additions)add(extra,'li',term);
    extra.hidden=!extra.childElementCount;
    merge.disabled=busy||overflow||!additions.length;
    detail.textContent=overflow?t('Больше 50 фраз. Сократите черновик.','Понад 50 фраз. Скоротіть чернетку.','Over 50 phrases. Shorten your draft.'):
      !additions.length?t('Новых фраз нет.','Нових фраз немає.','No new phrases.'):
      t('В черновик войдут все сохранённые фразы и новые из вашего списка. Удаления не переносятся. Проверьте перед сохранением.',
        'У чернетку увійдуть усі збережені фрази та нові з вашого списку. Видалення не переносяться. Перевірте перед збереженням.',
        'The draft will include all saved phrases plus your additions. Deletions are skipped. Review before saving.')+' +'+additions.length+' · '+terms.length+'/50';
  }
  compare.addEventListener('click',async()=>{
    const page=active;
    if(!page?.conflict||page.busy)return;
    await request(page,'compare');
    if(current(page)&&!comparison.hidden)savedCopy.focus();
  });
  merge.addEventListener('click',()=>{
    if(!active?.edit||!current(active)||active.busy||merge.disabled||comparison.hidden)return;
    const {terms}=combined(active);
    if(terms.length>50)return;
    field.value=terms.join('\n');
    active.edit=null;active.conflict=false;active.compared=false;
    field.dispatchEvent(new Event('input',{bubbles:true}));
    field.focus();
  });
  function controls(){
    const busy=!!active?.busy;
    form.setAttribute('aria-busy',String(busy));
    save.setAttribute('aria-busy',String(active?.busy==='save'));
    // A same-page analysis refresh must not interrupt typing or drop the caret.
    const deferred=!!active?.data?.deferred&&!active.edit;
    collapsed.hidden=edit.hidden=!deferred;
    for(const el of [field,save,by('pk-limit'),form.querySelector('label')])el.hidden=deferred;
    field.disabled=deferred||!active?.data||(busy&&active.busy!=='load');
    edit.disabled=busy||!deferred;
    save.disabled=busy||field.disabled||active.conflict;
    file.disabled=busy||!active?.data||active.conflict;
    if(selection)choices();
    reload.disabled=busy||!active;
    showComparison(busy);
    const words=new Set(field.value.split('\n').map(canonical).filter(Boolean));
    by('pk-count').textContent=String(deferred?active.data.review.total:words.size);
    for(const button of suggestions.querySelectorAll('.pk-chip')){
      const chosen=words.has(canonical(button.textContent));
      button.disabled=busy||!active?.data||active.conflict||chosen;
      button.setAttribute('aria-pressed',String(chosen));
    }
  }
  // A partial or sorted review is never used to populate the editor.
  function originalTerms(data){
    if(data.deferred)return '';
    return (data.editor??data.keywords.map(row=>row.term)).join('\n');
  }
  function draw(page){
    if(!current(page))return;
    const data=page.data;
    const value=page.edit?.value??originalTerms(data);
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
      button.addEventListener('click',async()=>{
        if(!current(page)||page.busy||button.disabled)return;
        if(page.data.deferred)await request(page,'edit');
        if(!current(page)||field.disabled||page.conflict||!page.data)return;
        const value=field.value.trimEnd();
        if(value.split('\n').some(term=>canonical(term)===canonical(item.term)))return;
        field.value=(value?value+'\n':'')+item.term;
        field.dispatchEvent(new Event('input',{bubbles:true}));
        field.focus({preventScroll:true});
        field.setSelectionRange(field.value.length,field.value.length);
      });
    }
    if(!data.suggestions.length)add(suggestions,'p',t('Новых подсказок пока нет. Можно добавить свои фразы.','Нових підказок поки немає. Можна додати власні фрази.','No new suggestions yet. You can add your own phrases.'));
    table(data.keywords,data.groups,data.review);
  }
  function validate(data,page){
    validateReview(data,page);
    if(data.review.page!==1||data.review.sort!=='original'||data.review.q!==''||
        data.review.matched!==data.review.total||!Array.isArray(data.review.examples)||
        !Array.isArray(data.groups)||!data.groups.every(g=>Array.isArray(g)&&g.every(term=>typeof term==='string'))||
        !Array.isArray(data.suggestions)||
        !data.suggestions.every(row=>typeof row?.term==='string'&&Object.hasOwn(sources,row.source)))throw Error();
    const partial=data.review.total!==data.keywords.length;
    if(data.editor!==undefined&&(!Array.isArray(data.editor)||data.editor.length!==data.review.total||
        !data.editor.every(term=>typeof term==='string')))throw Error();
    if(data.deferred!==(partial&&!data.editor))throw Error();
  }
  function clearDenied(page){
    // Ignore any list refresh started before this denial.
    page.epoch=(page.epoch||0)+1;
    page.data=null;
    page.edit=null;
    page.compared=false;
    page.conflict=false;
    if(current(page)){
      closePreview();
      field.value='';
      suggestions.replaceChildren();
      table([]);
    }
  }
  async function request(page,action='load'){
    if(!page||!current(page))return;
    if(page.busy){
      if(action==='load')page.refresh=true;
      return;
    }
    const writing=action==='save';
    if(writing&&(!page.data||page.conflict))return;
    if(writing&&(upload||selection)){
      if(upload)file.focus();
      else{
        fileMessage(t('Сначала добавьте выбранные фразы в список или отмените импорт.',
          'Спочатку додайте вибрані фрази до списку або скасуйте імпорт.',
          'Add the selected phrases to the list or cancel the import before saving.'),'error');
        (append.disabled?by('pk-cancel'):append).focus();
      }
      return;
    }
    const epoch=page.epoch;
    if(writing||action==='reload')closePreview();
    cancelRead();
    page.restored=false;
    page.busy=action;
    controls();
    message(writing?t('Сохраняем…','Зберігаємо…','Saving…'):t('Загружаем…','Завантажуємо…','Loading…'),'busy');
    const params=new URLSearchParams({project_id:root.dataset.project,url_id:page.id,lang,page_keywords:'1'});
    const editing=action==='edit'||action==='compare'||(action==='load'&&(page.edit||page.data?.editor));
    const config={credentials:'same-origin',cache:'no-store',redirect:'error',
      headers:{'X-AIV-Keyword-View':editing?'edit':'compact'}};
    if(writing){
      // A cached read or receipt from another save cannot acknowledge this edit.
      config.headers['X-AIV-Keyword-Save']=Array.from(crypto.getRandomValues(new Uint8Array(16)),
        n=>n.toString(16).padStart(2,'0')).join('');
      config.method='POST';
      config.body=new URLSearchParams({
        csrf:form.elements.namedItem('csrf').value,
        revision:String(page.edit?.revision??page.data.revision),
        terms:field.value
      });
    }
    const controller=new AbortController();
    const timer=setTimeout(()=>controller.abort(),15000);
    config.signal=controller.signal;
    let ok=false,verify=false,rejected=null;
    try{
      const response=await fetch('/aivisiory/analysis-workspace?'+params,config);
      if(epoch!==page.epoch)return;
      if(writing&&response.status>=500)throw Error('SAVE_UNCONFIRMED');
      if(!response.ok){
        if(writing&&response.status===422){
          rejected=await response.json().catch(()=>({}));
          if(epoch!==page.epoch)return;
        }
        const denied=[401,403].includes(response.status);
        if(denied)clearDenied(page);
        if(response.status===409){page.conflict=true;page.compared=false;}
        if(current(page)){
          const errors={
            409:conflict,
            422:t('Проверьте фразы. До 50 строк по 120 символов без HTML.','Перевірте фрази. До 50 рядків по 120 символів без HTML.','Check your phrases. Use up to 50 lines of 120 characters each without HTML.')
          };
          if(rejected){
            const n=rejected.line;
            const prefix=Number.isInteger(n)&&n>0&&n<=field.value.split('\n').length?
              t('Строка ','Рядок ','Line ')+n+'. ':'';
            const hint=rejected.reason==='limit'?
              t('Оставьте до 50 фраз.','Залиште до 50 фраз.','Keep up to 50 phrases.'):
              t('Введите фразу до 120 символов с буквами или цифрами, без ссылок и HTML.',
                'Введіть фразу до 120 символів із літерами або цифрами, без посилань і HTML.',
                'Use up to 120 characters, including letters or numbers. Remove links and HTML.');
            message(prefix+(prefix?hint:errors[422]),'error');
            field.setAttribute('aria-invalid','true');
            field.setAttribute('aria-describedby','pk-limit pk-status');
          }else message(denied?auth:errors[response.status]||failure,'error');
        }
        return;
      }
      const data=await response.json();
      if(epoch!==page.epoch)return;
      validate(data,page);
      if(writing&&data.save_id!==config.headers['X-AIV-Keyword-Save'])throw Error('SAVE_UNCONFIRMED');
      // Restoring the pre-save text is an edit if a newer revision arrives.
      if(page.restored&&page.data&&!page.edit&&page.data.revision!==data.revision){
        const value=originalTerms(page.data);
        if(data.deferred||value!==originalTerms(data))page.edit={value,base:value,revision:page.data.revision};
      }
      page.data=data;
      // Only a complete read can confirm a lost response. A keystroke while
      // waiting replaces page.edit and must never be cleared by this read.
      const checking=action==='load'&&page.edit?.unconfirmed;
      const confirmed=checking&&Array.isArray(data.editor)&&data.editor.join('\n')===page.edit.value;
      if(writing||confirmed||action==='reload')page.edit=null;
      if(checking&&page.edit)delete page.edit.unconfirmed;
      page.conflict=!!page.edit&&data.revision!==page.edit.revision;
      page.compared=page.conflict&&action==='compare';
      ok=true;
      if(!current(page))return;
      draw(page);
      if(page.conflict)message(conflict,'error');
      else if(checking&&!confirmed)message(uncertain,'error');
      else if(page.edit)message(draft,'draft');
      else if(writing||confirmed)message(t('Список сохранён.','Список збережено.','List saved.'),'success');
      else message();
    }catch{
      if(epoch===page.epoch){
        if(writing&&page.edit){
          page.edit.unconfirmed=true;
          verify=navigator.onLine!==false;
        }
        if(current(page))message(page.edit?.unconfirmed?uncertain:failure,'error');
      }
    }finally{
      clearTimeout(timer);
      page.busy=false;
      const refresh=page.refresh;
      page.refresh=false;
      if(current(page)){
        controls();
        if(rejected&&root.open&&!field.disabled&&[document.body,save,field].includes(document.activeElement)){
          field.focus();
          const lines=field.value.split('\n');
          const n=rejected.line;
          if(Number.isInteger(n)&&n>0&&n<=lines.length){
            const start=lines.slice(0,n-1).join('\n').length+(n>1?1:0);
            field.setSelectionRange(start,start+lines[n-1].length);
          }
        }
        if((verify||(ok&&refresh))&&root.open)request(page);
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
    const original=originalTerms(active.data);
    active.restored=active.busy==='load'&&field.value===original;
    active.edit=field.value===original?null:{value:field.value,base:active.edit?.base??original,revision:active.edit?.revision??active.data.revision};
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
  edit.addEventListener('click',async()=>{
    const page=active;
    if(!page||edit.disabled)return;
    await request(page,'edit');
    if(current(page)&&!field.disabled)field.focus({preventScroll:true});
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
