// One project inventory. Selecting a row only changes the workspace draft.
export function mountPages(service,t){
  const by=id=>document.getElementById(id);
  const config=JSON.parse(by('workspace-config').textContent);
  if(!config.project||by('service-pages-shared'))return;
  const panel=document.createElement('details');
  panel.id='service-pages-shared';
  const add=(parent,tag,text='')=>{
    const el=document.createElement(tag);el.textContent=text;parent.append(el);return el;
  };
  add(panel,'summary',t('Страницы проекта','Сторінки проєкту','Project pages'));
  add(panel,'p',t('Добавьте URL один раз для всех сервисов. Анализ запускается вручную.',
    'Додайте URL один раз для всіх сервісів. Аналіз запускається вручну.',
    'Add a URL once for all services. Start each analysis manually.'));
  const form=add(panel,'form');
  const input=add(form,'input');
  const host=config.host||by('project-selector')?.querySelector('option[value="'+config.project+'"]')?.textContent.trim()||'';
  input.placeholder=host?'https://'+host+'/':'/';
  input.required=true;input.maxLength=2048;input.setAttribute('aria-label',t('Адрес страницы','Адреса сторінки','Page URL'));
  const save=add(form,'button',t('+ Добавить URL','+ Додати URL','+ Add URL'));
  save.type='submit';
  // This AJAX form has no navigation method. Include even a collapsed URL
  // draft in the project picker's existing confirmation flow.
  document.addEventListener('aiv:before-project-switch',event=>{
    if(input.value.trim()||save.disabled)event.preventDefault();
  });
  const note=add(panel,'div');note.setAttribute('role','status');
  note.id='shared-url-status';
  function clearInvalid(){
    if(!input.hasAttribute('aria-invalid'))return;
    input.removeAttribute('aria-invalid');
    input.removeAttribute('aria-describedby');
    note.textContent='';
  }
  input.addEventListener('input',clearInvalid);
  const controls=add(panel,'div');controls.className='shared-filters';
  const search=add(controls,'input');
  search.type='search';search.maxLength=2048;
  search.placeholder=t('Поиск по URL','Пошук за URL','Find a URL');
  search.setAttribute('aria-label',search.placeholder);
  const sort=add(controls,'select');
  sort.setAttribute('aria-label',t('Порядок добавления','Порядок додавання','Date added'));
  add(sort,'option',t('Сначала новые','Спочатку нові','Newest first')).value='new';
  add(sort,'option',t('Сначала старые','Спочатку старі','Oldest first')).value='old';
  const reset=add(controls,'button',t('Все страницы','Усі сторінки','All pages'));
  reset.type='button';reset.className='secondary';reset.hidden=true;
  const title=add(panel,'strong');
  const state=add(panel,'div');state.setAttribute('role','status');
  const retry=add(panel,'button',t('Обновить список','Оновити список','Refresh list'));
  retry.type='button';retry.hidden=true;retry.className='secondary';
  const refreshLabel=retry.textContent;
  const resumeLabel=t('Повторить загрузку','Повторити завантаження','Retry loading');
  let failedBatch;
  function offerRetry(cursor=0){
    failedBatch=cursor?{cursor,key:filterKey()}:null;
    retry.textContent=cursor?resumeLabel:refreshLabel;
    retry.disabled=false;
    retry.hidden=false;
  }
  retry.onclick=()=>{
    // Retry only the failed read, never an insert or a cursor from a different filter.
    if(failedBatch&&failedBatch.key===filterKey()&&failedBatch.cursor===next)load(next);
    else load(0,true);
  };
  const login=add(panel,'a',t('Войти снова','Увійти знову','Sign in again'));
  login.hidden=true;login.target='_blank';login.rel='noopener noreferrer';
  login.href='/aivisiory/login?'+new URLSearchParams({lang:config.lang});
  const guide=add(panel,'div');
  guide.className='av-first-page';
  guide.hidden=true;
  const benefit=add(guide,'p');
  const start=add(guide,'button',t('Добавить страницу','Додати сторінку','Add a page'));
  start.type='button';
  start.onclick=()=>input.focus();
  const list=add(panel,'ul');
  list.id='shared-page-results';
  for(const el of [search,sort,retry,reset])el.setAttribute('aria-controls',list.id);
  function returnFocus(trigger,destination){
    if(!trigger||!panel.open)return;
    if(document.activeElement===trigger||document.activeElement===document.body)
      destination?.focus();
  }
  const more=add(panel,'button',t('↓ Показать ещё','↓ Показати ще','↓ Show more'));
  more.setAttribute('aria-controls',list.id);
  more.type='button';more.className='secondary';more.hidden=true;
  by('service-form').before(panel);
  revealFieldError(by('service-form'),by('service-message'));
  const error=t('Не удалось загрузить список.','Не вдалося завантажити список.','Could not load the list.');
  const loading=t('Загрузка…','Завантаження…','Loading…');
  const selected=by('selected-url-id');
  mountCheckWait(selected,by,t,request);
  let generation=0,next=null,timer,controller,displayed;
  async function request(data,signal){
    const body=new URLSearchParams({...data,project_id:config.project,csrf:by('intake-form').elements.csrf.value});
    const response=await fetch('/aivisiory/url-intake',{method:'POST',credentials:'same-origin',body,signal});
    if(response.status===401)throw Error('SESSION_EXPIRED');
    if(response.status===403)throw Error('ACCESS_DENIED');
    const result=await response.json();
    if(!response.ok)throw Error(result.error||'failed');
    return result;
  }
  // SQL pages use strict keyset ordering, including across refresh batches.
  function validateBatch(data,after,limit){
    if(!Array.isArray(data?.rows)||data.rows.length>limit)throw Error();
    let last=Number(after);
    for(const row of data.rows){
      const id=row?.id;
      if(!Number.isSafeInteger(id)||id<1||typeof row.url!=='string'||!row.url||
         (row.report_id!==null&&(!Number.isSafeInteger(row.report_id)||row.report_id<1))||
         (last&&(sort.value==='new'?id>=last:id<=last)))throw Error();
      last=id;
    }
    if(data.next!==null&&(data.rows.length!==limit||data.next!==last))throw Error();
  }
  function denied(e){
    if(!['SESSION_EXPIRED','ACCESS_DENIED'].includes(e.message))return false;
    ++generation;controller?.abort();clearTimeout(timer);clearTimeout(refreshTimer);
    refreshPending=false;more.disabled=false;
    guide.hidden=true;
    list.replaceChildren();next=null;more.hidden=true;applied=null;
    clearInvalid();
    note.textContent='';
    if(e.message==='SESSION_EXPIRED')login.hidden=false;
    retry.hidden=true;
    state.textContent=!login.hidden?t(
      'Сессия истекла. Скопируйте черновик и войдите в новой вкладке.',
      'Сеанс завершено. Скопіюйте чернетку й увійдіть у новій вкладці.',
      'Your session expired. Copy your draft and sign in in a new tab.'):
      t('Нет доступа к списку страниц.','Немає доступу до списку сторінок.','Access to the page list was denied.');
    return true;
  }
  function mark(){
    for(const button of list.querySelectorAll('button'))
      button.setAttribute('aria-pressed',String(button.dataset.urlId===selected.value));
  }
  function append(row){
    const item=add(list,'li');
    const pick=add(item,'button',row.url);
    pick.type='button';pick.className='select-url secondary';
    pick.dataset.urlId=row.id;pick.dataset.url=row.url;
    report(item,row);
    return item;
  }
  function report(item,row){
    item.dataset.report=String(row.report_id||'');
    if(row.report_id){
      const link=item.querySelector('a')||add(item,'a',t('Открыть отчёт','Відкрити звіт','View report'));
      link.setAttribute('aria-label',link.textContent+' · '+row.url);
      link.href='/aivisiory/analysis-workspace?'+new URLSearchParams({
        project_id:config.project,service_report_id:row.report_id,lang:config.lang})+'#service-heading';
    }else{
      const status=add(item,'small',t('Ожидает анализа','Очікує аналізу','Awaiting analysis'));
      status.id='shared-awaiting-'+row.id;
      item.firstElementChild.setAttribute('aria-describedby',status.id);
    }
  }
  // Re-read the visible window only. Keep the active button and draft when a
  // neighbouring tab inserts a URL or a newer report replaces a waiting label.
  function reconcile(rows){
    const current=new Map(Array.from(list.children,item=>[item.firstElementChild.dataset.urlId,item]));
    let at=list.firstElementChild;
    for(const row of rows){
      const key=String(row.id);
      let item=current.get(key);
      if(!item)item=append(row);
      else if(item.dataset.report!==String(row.report_id||'')){
        if(!row.report_id||!item.querySelector('a'))item.lastElementChild.remove();
        item.firstElementChild.removeAttribute('aria-describedby');
        report(item,row);
      }
      current.delete(key);
      if(item!==at)list.insertBefore(item,at);
      at=item.nextElementSibling;
    }
    for(const stale of current.values())stale.remove();
  }
  let exact=false;
  const filterKey=()=>JSON.stringify([service.value,search.value,sort.value,exact]);
  let applied,refreshTimer,refreshPending=false;
  async function load(cursor=0,reconcileExisting=false){
    if(!cursor){
      clearTimeout(refreshTimer);
      refreshPending=false;
    }
    clearTimeout(timer);
    failedBatch=null;
    const token=++generation;
    controller?.abort();
    if(!panel.open)return;
    const task=new AbortController();
    controller=task;
    const deadline=setTimeout(()=>task.abort(),15000);
    guide.hidden=true;
    displayed=service.value;
    title.textContent=service.selectedOptions[0]?.textContent||'';
    const key=filterKey();
    reconcileExisting=reconcileExisting&&applied===key;
    if(!cursor&&!reconcileExisting){list.replaceChildren();next=null;more.hidden=true;}
    const visible=reconcileExisting?Math.max(10,Math.ceil(list.children.length/10)*10):10;
    const trigger=cursor&&document.activeElement===more?more:
      document.activeElement===retry?retry:null;
    const offset=cursor?list.children.length:0;
    more.disabled=true;retry.disabled=true;state.textContent=loading;
    try{
      const rows=[];
      let result;
      do{
        const limit=Math.min(100,visible-rows.length);
        const after=result?result.next:cursor;
        result=await request({mode:'service_pages',service:service.value,q:search.value,sort:sort.value,exact:exact?'1':'0',
          cursor:after,limit},task.signal);
        if(token!==generation)return;
        validateBatch(result,after,limit);
        rows.push(...result.rows);
      }while(result.next&&rows.length<visible);
      login.hidden=true;retry.hidden=true;
      if(reconcileExisting)reconcile(rows);
      else rows.forEach(append);
      applied=key;
      mark();
      next=result.next;
      more.hidden=!next;
      returnFocus(trigger,list.children[offset]?.firstElementChild||search);
      if(!list.children.length&&!search.value.trim()){
        benefit.textContent=config.service_page_copy?.[service.value]?.purpose||
          t('Добавьте страницу, чтобы увидеть результаты проверки и рекомендации.',
            'Додайте сторінку, щоб побачити результати перевірки й рекомендації.',
            'Add a page to see check results and recommendations.');
        guide.hidden=false;
      }
      state.textContent=list.children.length?'':t('Нет страниц','Немає сторінок','No pages found');
    }catch(e){
      if(token!==generation)return;
      if(denied(e)){
        returnFocus(trigger,login.hidden?search:login);
        return;
      }
      offerRetry(cursor);
      returnFocus(trigger,retry);
      state.textContent=error;
    }finally{
      clearTimeout(deadline);
      if(token===generation){
        more.disabled=false;retry.disabled=false;
        if(refreshPending)refresh();
      }
    }
  }
  function refresh(){
    if(!panel.open)return;
    clearTimeout(refreshTimer);
    refreshTimer=setTimeout(()=>{
      // A notification must not cancel a search or a user-initiated next page.
      if(more.disabled)refreshPending=true;
      else load(0,true);
    },100);
  }
  // Exchange only invalidations. The server checks access on every read.
  let channel;
  try{
    channel=new BroadcastChannel('aivisiory-project-pages-'+config.project);
    channel.onmessage=refresh;
  }catch{/* Restricted browser storage: recheck on focus instead. */}
  const notify=()=>channel?.postMessage('changed');
  panel.addEventListener('toggle',()=>load(0,true));
  if(!Number(selected.value)&&new URLSearchParams(location.search).has('focus_service'))panel.open=true;
  more.onclick=()=>load(next);
  sort.onchange=()=>load();
  reset.onclick=()=>{
    exact=false;reset.hidden=true;search.value='';search.focus();load();
  };
  search.oninput=()=>{
    retry.hidden=true;
    exact=false;reset.hidden=true;
    guide.hidden=true;
    ++generation;controller?.abort();clearTimeout(timer);more.disabled=true;
    timer=setTimeout(()=>load(),250);
  };
  service.addEventListener('change',()=>load());
  selected.addEventListener('change',()=>{
    mark();
    // Switching pages may restore the last service used on that page.
    queueMicrotask(()=>{if(service.value!==displayed)load();});
  });
  // Existing single and bulk intake update the same project inventory.
  document.addEventListener('aiv:urls-saved',()=>{notify();refresh();});
  document.addEventListener('workbench-saved',()=>{notify();refresh();});
  window.addEventListener('focus',refresh);
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)refresh();});
  form.onsubmit=async event=>{
    event.preventDefault();
    if(save.disabled)return;
    clearInvalid();
    const url=input.value,submitted=filterKey();
    const trigger=document.activeElement===save?save:null;
    const task=new AbortController();
    const deadline=setTimeout(()=>task.abort(),15000);
    save.disabled=true;form.setAttribute('aria-busy','true');note.textContent=loading;
    try{
      const data=await request({mode:'save_page',url},task.signal);
      // A successful HTTP status alone cannot confirm that the page was saved.
      if(typeof data?.added!=='boolean'||data.charged!==false||typeof data.url!=='string')throw Error();
      const saved=new URL(data.url);
      if(saved.protocol!=='https:'||saved.username||saved.password||saved.port||saved.hash||
         (host&&saved.hostname!==host&&!saved.hostname.endsWith('.'+host)))throw Error();
      if(data.added)notify();
      if(input.value===url)input.value='';
      note.textContent=data.added?t('Добавлено во все сервисы.','Додано до всіх сервісів.','Added to all services.'):
        t('Страница уже есть в проекте.','Сторінка вже є в проєкті.','Page already saved.');
      by('url-filter')?.requestSubmit();
      if(filterKey()!==submitted){refresh();return;}
      // A duplicate may be far below the first batch or share its prefix with many child URLs.
      exact=!data.added;
      reset.hidden=!exact;
      search.value=exact?data.url:'';
      if(!exact)sort.value='new';
      load();
    }catch(e){
      if(denied(e))return;
      if(['WRONG_DOMAIN','INVALID_URL'].includes(e.message)){
        // A late refusal belongs to the submitted URL, not a newer draft.
        if(input.value!==url){note.textContent='';return;}
        input.setAttribute('aria-invalid','true');
        input.setAttribute('aria-describedby',note.id);
        const example=input.placeholder;
        note.textContent=e.message==='WRONG_DOMAIN'
          ?t('Укажите адрес страницы на сайте '+host+'.',
             'Укажіть адресу сторінки на сайті '+host+'.',
             'Enter the URL of a page on '+host+'.')
          :t('Проверьте адрес. Удалите пробелы и фрагмент, который начинается с #. Пример — '+example,
             'Перевірте адресу. Видаліть пробіли та фрагмент, що починається з #. Приклад — '+example,
             'Check the URL. Remove spaces and any fragment starting with #. Example — '+example);
      }else{
        note.textContent=t('Нет подтверждения сохранения. Проверьте адрес в списке перед повтором.',
          'Немає підтвердження збереження. Перевірте адресу в списку перед повтором.',
          'Save not confirmed. Check the list for the URL before trying again.');
        offerRetry();
      }
    }finally{
      clearTimeout(deadline);
      save.disabled=false;form.removeAttribute('aria-busy');
      returnFocus(trigger,login.hidden?input:login);
    }
  };
}

function mountCheckWait(selected,by,t,request){
  const live=by('check-published'),batch=by('check-with-batch'),feedback=by('check-feedback');
  if(!selected || !live || !feedback)return;
  const buttons=[live,batch].filter(Boolean);
  const wait=document.createElement('p');
  wait.id='live-check-wait';
  wait.hidden=true;
  wait.setAttribute('role','status');
  const label=document.createElement('span'),clock=document.createElement('strong');
  clock.setAttribute('role','timer');
  clock.setAttribute('aria-live','off');
  wait.append(label,clock);
  live.before(wait);
  let version=0,deadline=0,timer,pending;
  const clear=()=>{
    clearTimeout(timer);
    deadline=0;
    wait.hidden=true;
    for(const button of buttons){
      button.removeAttribute('aria-disabled');
      button.removeAttribute('aria-describedby');
    }
  };
  function tick(){
    clearTimeout(timer);
    const left=Math.ceil((deadline-Date.now())/1000);
    if(left<=0){clear();return;}
    clock.textContent=Math.floor(left/60)+':'+String(left%60).padStart(2,'0');
    timer=setTimeout(tick,Math.min(1000,deadline-Date.now()));
  }
  function refresh(){
    if(document.documentElement.dataset.resumingReport)return;
    const id=selected.value,current=++version;
    pending?.abort();
    clear();
    if(!Number(id))return;
    timer=setTimeout(async()=>{
      if(document.documentElement.dataset.resumingReport)return;
      const controller=pending=new AbortController();
      const timeout=setTimeout(()=>controller.abort(),5000);
      try{
        const {scope,retry_after:seconds}=await request({mode:'check_availability',url_id:id},controller.signal);
        if(current!==version || id!==selected.value || !['page','account'].includes(scope)
          || !Number.isInteger(seconds) || seconds<1 || seconds>(scope==='page'?60:900))return;
        deadline=Date.now()+seconds*1000;
        label.textContent=scope==='page'
          ?t('Эту страницу можно проверить через ','Цю сторінку можна перевірити через ','This page can be checked again in ')
          :t('Лимит проверок исчерпан. Повторите через ','Ліміт перевірок вичерпано. Повторіть через ','Limit reached. Try again in ');
        // Replace the generic fifteen-minute fallback only when we have a measured window.
        if(!feedback.querySelector('a') && /15 (минут|хвилин|minutes)/.test(feedback.textContent))feedback.textContent='';
        wait.hidden=false;
        for(const button of buttons){
          button.setAttribute('aria-disabled','true');
          button.setAttribute('aria-describedby',wait.id);
        }
        tick();
      }catch{/* A missing estimate must not prevent a server-authorized check. */}
      finally{clearTimeout(timeout);}
    },120);
  }
  for(const button of buttons){
    button.addEventListener('click',event=>{
      if(!deadline)return;
      if(Date.now()>=deadline){clear();return;}
      event.preventDefault();
      event.stopImmediatePropagation();
    },true);
    new MutationObserver(()=>{
      if(button.getAttribute('aria-busy')==='false')refresh();
    }).observe(button,{attributes:true,attributeFilter:['aria-busy']});
  }
  document.addEventListener('aiv:report-resume-ready',refresh,{once:true});
  selected.addEventListener('change',refresh);
  // A report can be closed during the debounce or while the estimate is in flight.
  // Only cancel this optional read. Never interrupt a save or a published check.
  function cancelEstimate(){
    ++version;
    clearTimeout(timer);
    pending?.abort();
  }
  window.addEventListener('pagehide',cancelEstimate);
  // WebKit can tear down fetches before pagehide on a same-tab return.
  window.addEventListener('click',event=>{
    const link=event.target.closest?.('a[href]');
    if(!link||event.defaultPrevented||event.button!==0||event.metaKey||event.ctrlKey||
       event.shiftKey||event.altKey||link.hasAttribute('download')||
       (link.target&&link.target!=='_self'))return;
    const target=new URL(link.href,location.href);
    if(target.origin===location.origin&&target.pathname==='/aivisiory/dashboard'&&!deadline)
      cancelEstimate();
  });
  window.addEventListener('pageshow',event=>{if(event.persisted)refresh();});
  document.addEventListener('visibilitychange',()=>{if(!document.hidden && deadline)tick();});
  refresh();
}

// Native focus scrolling only accounts for the input. Include the associated
// service error if both fit, without moving focus or reacting to later typing.
function revealFieldError(form,message){
  if(!form||!message)return;
  let frame;
  function schedule(){
    cancelAnimationFrame(frame);
    const field=document.activeElement;
    if(!form.contains(field)||!field.matches('[aria-invalid="true"][aria-describedby~="service-message"]'))return;
    frame=requestAnimationFrame(()=>{
      if(field!==document.activeElement||!message.textContent||!field.matches('[aria-invalid="true"]'))return;
      const view=window.visualViewport;
      const top=(view?.offsetTop??0)+8;
      const bottom=top+(view?.height??innerHeight)-16;
      const input=field.getBoundingClientRect(),error=message.getBoundingClientRect();
      if(!input.height||!error.height||error.bottom-input.top>bottom-top)return;
      if(error.bottom>bottom)window.scrollBy({top:Math.ceil(error.bottom-bottom),behavior:'instant'});
    });
  }
  form.addEventListener('focusin',schedule);
  new MutationObserver(schedule).observe(message,{childList:true,subtree:true,characterData:true});
}
