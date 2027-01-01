'use strict';
// Shared controls for the page directory and the evidence on a particular immutable check.
window.AivFactorList = function({panel, input, status, list, count, endpoint, row, describe, directory=false}) {
  const lang=document.documentElement.lang;
  const [sortLabel,priority,code,name,source,up,down,moreLabel,loading,failed,retry,shown,empty]=({
    ru:['Сортировка','Сначала требуют проверки','Код','Название','Источник','По возрастанию','По убыванию','Показать ещё','Загрузка…','Не удалось обновить список.','Повторить','Показано','Ничего не найдено. Измените поиск или фильтр.'],
    uk:['Сортування','Спочатку потребують перевірки','Код','Назва','Джерело','За зростанням','За спаданням','Показати ще','Завантаження…','Не вдалося оновити перелік.','Повторити','Показано','Нічого не знайдено. Змініть запит або фільтр.'],
    en:['Sort by','Review first','Code','Name','Source','Ascending','Descending','Show more','Loading…','Could not update the list.','Retry','Showing','No matches. Change the search or filter.']
  })[lang==='ua'?'uk':lang];
  const sort=document.createElement('select');
  sort.className='status';
  sort.id=input.id+'-sort';
  const toolbar=document.createElement('div');
  toolbar.className='av-factor-sort';
  const label=document.createElement('label');
  label.htmlFor=sort.id;
  label.textContent=sortLabel;
  sort.add(new Option(priority,'priority-asc'));
  for(const [field,title] of [['id',code],['name',name],['source',source]]){
    sort.add(new Option(title+' ↑ · '+up,field+'-asc'));
    sort.add(new Option(title+' ↓ · '+down,field+'-desc'));
  }
  toolbar.append(label,sort);
  const [choice,hint,applied]=({
    ru:['Сайт без интернет-магазина','Для этого списка не применяются','Сохранённые результаты не изменены.'],
    uk:['Сайт без інтернет-магазину','Для цього списку не застосовуються','Збережені результати не змінено.'],
    en:['Site without an online store','Not applicable to this list','Saved results are unchanged.']
  })[lang==='ua'?'uk':lang];
  const site=document.createElement('input'),option=document.createElement('label'),note=document.createElement('p');
  site.type='checkbox';site.id=input.id+'-non-store';
  option.className='av-factor-site';option.htmlFor=site.id;option.append(site,choice);
  note.className='av-factor-note';note.hidden=true;note.setAttribute('role','status');
  // Remember the view for this project in this tab only. Private browsing may disable storage.
  const project=new URL(endpoint(),location.origin).searchParams.get('project_id');
  const preference='av.factor.non-store.'+project;
  try{site.checked=!!project&&sessionStorage.getItem(preference)==='1';}catch{}
  toolbar.append(option);
  count.before(toolbar,note);
  const more=document.createElement('button');
  more.type='button';more.className='av-factor-more';more.id=input.id+'-more';
  more.setAttribute('aria-controls',list.id);
  more.hidden=true;
  const icon=document.createElement('span');
  icon.setAttribute('aria-hidden','true');icon.textContent='↓ ';
  more.append(icon,moreLabel);
  list.after(more);
  const seen=new Set();
  let controller,timer,pinned=null,page=0,revision=0,repeat=null;
  const cancel=()=>{
    revision++;
    controller?.abort();
    clearTimeout(timer);
    list.removeAttribute('aria-busy');
    more.disabled=false;
  };
  const clear=()=>{
    note.hidden=true;cancel();pinned=null;page=0;repeat=null;
    seen.clear();list.replaceChildren();more.hidden=true;count.textContent='';
    count.removeAttribute('data-total');
  };
  const load=async (append=false,target=null)=>{
    if(!panel.open)return;
    cancel();
    const id=revision;
    const handle=controller=new AbortController();
    const timeout=setTimeout(()=>handle.abort(),15000);
    const uri=new URL(endpoint(),location.origin);
    const [key,dir]=sort.value.split('-');
    const next=append?page+1:1;
    const params=uri.searchParams;
    note.hidden=true;
    // A direct link to a specific factor must always open, even in the narrower view.
    if(target&&/^factor-M(11|18|22)$/.test(target))site.checked=false;
    if(site.checked)params.set('factor_site','non_store');
    if(pinned)params.set('check_id',pinned);
    for(const [k,v] of Object.entries({factor_state:status.disabled?'all':status.value,
       factor_page:next,factor_q:input.value.trim(),factor_sort:key,factor_dir:dir}))params.set(k,v);
    list.setAttribute('aria-busy','true');
    count.textContent=loading;
    more.disabled=true;repeat=null;
    try{
      const r=await fetch(uri,{credentials:'same-origin',cache:'no-store',redirect:'error',mode:'same-origin',signal:handle.signal});
      if(id!==revision)return;
      if(!r.ok||!/^application\/json\b/i.test(r.headers.get('Content-Type')||'')){
        if([401,403,404].includes(r.status)){
          list.replaceChildren();seen.clear();page=0;append=false;describe?.(null);
        }
        throw Error();
      }
      const data=await r.json();
      if(id!==revision)return;
      if(data.status!=='OK'||String(data.project_id)!==params.get('project_id')||
         String(data.url_id)!==(params.get('url_id')||'0')||
         (params.has('check_id')&&String(data.check_id)!==params.get('check_id'))||
         !Number.isInteger(data.total)||data.total<0||data.total>349||
         data.offset!==(append?seen.size:0)||!Array.isArray(data.items)||
         data.items.length!==Math.min(25,data.total-data.offset)||
         data.more!==(data.total>data.offset+data.items.length))throw Error();
      // A URL may have received its first saved check since the unscored directory opened.
      if(append&&directory&&!pinned&&data.check_id)return load(false);
      const fragment=document.createDocumentFragment(),ids=new Set();
      for(const item of data.items){
        if(!/^[A-P]\d\d$/.test(item.factor_id)||ids.has(item.factor_id)||(append&&seen.has(item.factor_id)))throw Error();
        ids.add(item.factor_id);
        fragment.append(row(item,data));
      }
      if(!append){seen.clear();list.replaceChildren();list.scrollTop=0;}
      describe?.(data);
      const first=fragment.firstElementChild;
      list.append(fragment);
      for(const k of ids)seen.add(k);
      pinned=data.check_id||null;
      page=next;
      count.textContent=data.total?shown+' '+seen.size+' / '+data.total:empty;
      count.dataset.total=String(data.total);
      if(site.checked && Array.isArray(data.excluded_store) && data.excluded_store.length){
        note.textContent=hint+' · '+data.excluded_store.join(', ')+'. '+applied;
        note.hidden=false;
      }
      more.hidden=!data.more;more.replaceChildren(icon,moreLabel);
      if(target&&first?.id===target){
        first.open=true;first.querySelector('summary')?.focus({preventScroll:true});first.scrollIntoView({block:'start'});
      }else if(append&&first){
        const focus=first.querySelector('summary,a')||first;
        if(focus===first)focus.tabIndex=-1;
        focus.focus({preventScroll:true});
        first.scrollIntoView({block:'nearest'});
      }
    }catch{
      if(id===revision){
        if(!append){list.replaceChildren();seen.clear();count.removeAttribute('data-total');}
        count.textContent=failed;repeat=()=>load(append,target);
        more.textContent=retry;more.hidden=false;
      }
    }finally{
      clearTimeout(timeout);
      if(id===revision){list.removeAttribute('aria-busy');more.disabled=false;}
    }
  };
  const change=event=>{
    cancel();page=0;more.hidden=true;count.textContent=loading;
    if(!event.isComposing)timer=setTimeout(()=>load(),250);
  };
  input.addEventListener('input',change);
  input.addEventListener('compositionend',change);
  input.addEventListener('keydown',e=>{if(e.key==='Enter'&&!e.isComposing){e.preventDefault();load();}});
  site.addEventListener('change',()=>{
    try{if(project)sessionStorage.setItem(preference,site.checked?'1':'0');}catch{}
    load();
  });
  for(const select of [status,sort])select.addEventListener('change',()=>load());
  more.onclick=()=>repeat?repeat():load(true);
  panel.addEventListener('toggle',()=>{
    if(!panel.open){
      if(list.hasAttribute('aria-busy'))page=0;
      cancel();return;
    }
    if(!list.hasAttribute('aria-busy')&&!page)load();
  });
  return {clear,load};
};
