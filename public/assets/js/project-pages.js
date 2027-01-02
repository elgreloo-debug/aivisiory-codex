'use strict';
(() => {
  const form=document.getElementById('av-page-search');
  const list=document.getElementById('av-page-results');
  if(!form||!list)return;
  const notice=document.getElementById('av-page-notice');
  const field=name=>form.elements.namedItem(name);
  const search=field('queue_search'),project=field('project_id').value,lang=field('lang').value;
  const t=(ru,uk,en)=>lang==='ru'?ru:lang==='uk'?uk:en;
  const keys=['queue','queue_sort','queue_dir','queue_search'];
  const params=()=>new URLSearchParams(keys.map(key=>[key,field(key).value.trim()]));
  let shown=params().toString();
  let timer,active;

  let retired=false;
  function retire(status){
    if(retired)return;
    retired=true;
    cancel();
    const query=new URLSearchParams({lang});
    const expired=status===401;
    if(expired&&/^[a-f0-9]{32}$/.test(form.dataset.resume||''))query.set('resume',form.dataset.resume);
    // Do not retain the old project in the DOM or the back stack.
    document.title='AIVisiory';
    document.body.replaceChildren();
    location.replace('/aivisiory/'+(expired?'login':'dashboard')+'?'+query);
  }
  document.addEventListener('av-project-denied',event=>{
    if(![401,403].includes(event.detail))return;
    event.preventDefault();
    retire(event.detail);
  });

  // The directory is already rendered. Check only the project grant, without
  // refreshing the session lifetime or downloading a second copy of the links.
  const token=form.dataset.resume;
  if(/^[a-f0-9]{32}$/.test(token||'')){
    let pending=false;
    async function checkGrant(){
      if(pending||retired)return;
      pending=true;
      const controller=new AbortController();
      const timer=setTimeout(()=>controller.abort(),8000);
      try{
        const result=await fetch('/aivisiory/analysis-workspace',{
          headers:{'X-Workspace-Return':token},cache:'no-store',redirect:'error',
          credentials:'same-origin',signal:controller.signal
        });
        if(result.status===401||result.status===403)retire(result.status);
      }catch{
        // Offline is not a denial. Every destination checks access again.
      }finally{
        clearTimeout(timer);
        pending=false;
      }
    }
    document.addEventListener('toggle',event=>{
      if(event.target.id==='client-services'&&event.target.open)checkGrant();
    },true);
    window.addEventListener('pageshow',event=>{if(event.persisted)checkGrant();});
  }

  function cancel(){
    clearTimeout(timer);
    active?.abort();
    active=null;
    list.setAttribute('aria-busy','false');
    form.setAttribute('aria-busy','false');
    notice.textContent='';
    notice.removeAttribute('data-error');
  }

  // Change only this list's query. Keep other panels' filters, the URL fragment and the user's focus.
  function remember(query){
    const update=url=>{
      for(const [key,value] of Object.entries(query))url.searchParams.set(key,value);
      return url;
    };
    const current=update(new URL(location.href));
    history.replaceState(history.state,'',current);
    for(const a of document.querySelectorAll('.locale-switch a[lang]')){
      const url=new URL(a.href);
      if(url.pathname===current.pathname&&url.searchParams.get('project_id')===project)a.href=update(url);
    }
    // Keep opening a filter in a separate tab equivalent to inline navigation.
    for(const a of list.querySelectorAll('a[data-queue-nav]')){
      const target=new URL(a.href);
      for(const [name,value] of new FormData(form)){
        if(!target.searchParams.has(name))target.searchParams.set(name,value);
      }
      a.href=target;
    }
  }

  function render(next,append,trigger,refreshed){
    const rows=next.querySelector('.av-page-rows');
    const total=Number(next.dataset.total);
    if(!rows||!Number.isSafeInteger(total)||total<0||!next.querySelector('.av-page-range'))throw Error();
    // Check the complete response before changing the list or consuming the next link.
    const first=Number(next.dataset.first);
    const last=first+rows.children.length-1;
    const more=next.querySelector('.av-page-more');
    const current=list.querySelector('.av-page-rows');
    const ids=new Set();
    if(append){
      if(!total||total!==Number(list.dataset.total)||first!==Number(list.dataset.first)+current.children.length)throw Error();
      for(const row of current.children)ids.add(row.dataset.pageId);
    }
    if(total){
      if(!Number.isSafeInteger(first)||first<1||!rows.children.length||last>total||
         !!more!==(last<total)||next.querySelector('.av-page-range').textContent!==first+'–'+last+' / '+total)throw Error();
      for(const row of rows.children){
        const id=row.dataset.pageId;
        if(!row.matches('.av-url')||!row.querySelector('a[href]')||!(/^[1-9]\d*$/).test(id)||ids.has(id))throw Error();
        ids.add(id);
      }
    }else if(first!==0||more||rows.querySelector('.av-url'))throw Error();
    let focus;
    if(append){
      focus=rows.querySelector('a');
      current.append(...rows.children);
      for(const a of list.querySelectorAll('[data-queue-nav="filter"]')){
        const count=next.querySelector('[data-key="'+a.dataset.key+'"] b');
        if(count)a.querySelector('b').textContent=count.textContent;
      }
      if(more)trigger.href=more.href;
      else trigger.remove();
      const start=Number(list.dataset.first);
      list.querySelector('.av-page-range').textContent=start+'–'+(start+ids.size-1)+' / '+total;
    }else{
      list.replaceChildren(...next.childNodes);
      list.dataset.first=next.dataset.first;
      // The Issues filter and sort share a key. Restore the same control.
      if(refreshed)focus=list.querySelector('.av-url > a');
      else if(trigger?.dataset.key)focus=Array.from(list.querySelectorAll('[data-queue-nav]')).find(
        a=>a.dataset.queueNav===trigger.dataset.queueNav&&a.dataset.key===trigger.dataset.key
      );
    }
    list.dataset.revision=next.dataset.revision;
    list.dataset.page=next.dataset.page;
    list.dataset.total=String(total);
    if(trigger&&(!document.activeElement||document.activeElement===document.body||document.activeElement===trigger)){
      (focus||search).focus({preventScroll:!refreshed});
    }
    const label=refreshed?t('Список изменился. Показываем с начала.','Список змінився. Показуємо з початку.','The list changed. Showing the first page.'):t('Страницы','Сторінки','Pages');
    notice.textContent=label+' · '+list.querySelector('.av-page-range').textContent;
  }

  async function load(trigger=null){
    cancel();
    const request=params();
    // Only commit hidden parameters after MySQL has returned the matching rows.
    if(trigger?.dataset.queueNav==='filter')request.set('queue',trigger.dataset.key);
    if(trigger?.dataset.queueNav==='sort'){
      request.set('queue_sort',trigger.dataset.key);
      request.set('queue_dir',new URL(trigger.href).searchParams.get('queue_dir'));
    }
    const append=trigger?.dataset.queueNav==='more'&&shown===request.toString();
    const page=append?Number(list.dataset.page)+1:trigger?.dataset.queueNav==='back'&&shown===request.toString()?
      Number(new URL(trigger.href).searchParams.get('queue_page')):1;
    const task=active=new AbortController();
    const timeout=setTimeout(()=>task.abort(),20000);
    list.setAttribute('aria-busy','true');
    form.setAttribute('aria-busy','true');
    notice.textContent=t('Загружаем страницы…','Завантажуємо сторінки…','Loading pages…');
    const url=new URL(form.action);
    url.hash='';
    url.search=new URLSearchParams({project_id:project,lang,queue_fragment:'1',queue_page:String(page),...Object.fromEntries(request)});
    if(append&&list.dataset.revision)url.searchParams.set('queue_revision',list.dataset.revision);
    try{
      const response=await fetch(url,{cache:'no-store',credentials:'same-origin',redirect:'error',signal:task.signal});
      if(task!==active)return;
      if(response.status===401||response.status===403)return retire(response.status);
      if(!response.ok)throw Error();
      const data=await response.json();
      if(task!==active)return;
      if(data.project!==project||data.lang!==lang||typeof data.html!=='string'||
         keys.some(key=>data.query?.[key]!==request.get(key)))throw Error();
      const next=new DOMParser().parseFromString(data.html,'text/html').getElementById('av-page-results');
      if(!next||Number(next.dataset.page)!==data.query.queue_page)throw Error();
      if(!/^[0-9a-f]{64}$/.test(next.dataset.revision||''))throw Error();
      const refreshed=append&&list.dataset.revision!==next.dataset.revision;
      if(append&&data.query.queue_page!==(refreshed?1:page))throw Error();
      render(next,append&&!refreshed,trigger,refreshed);
      for(const key of ['queue','queue_sort','queue_dir'])field(key).value=request.get(key);
      shown=request.toString();
      remember(data.query);
    }catch{
      if(task!==active)return;
      notice.dataset.error='true';
      notice.textContent=t('Не удалось обновить страницы. Список остался прежним.',
        'Не вдалося оновити сторінки. Список залишився без змін.',
        'Could not refresh pages. The previous list is still shown.');
      const retry=document.createElement('button');
      retry.type='button';
      retry.textContent=t('Повторить','Повторити','Retry');
      retry.setAttribute('aria-controls',list.id);
      retry.addEventListener('click',()=>{
        (trigger||search).focus({preventScroll:true});
        load(trigger);
      },{once:true});
      notice.append(' ',retry);
    }finally{
      clearTimeout(timeout);
      if(task===active){
        active=null;
        list.setAttribute('aria-busy','false');
        form.setAttribute('aria-busy','false');
      }
    }
  }
  function debounce(event){
    cancel();
    if(!event.isComposing)timer=setTimeout(()=>load(),250);
  }
  search.addEventListener('input',debounce);
  search.addEventListener('compositionend',debounce);
  form.addEventListener('submit',event=>{event.preventDefault();load();});
  list.addEventListener('click',event=>{
    const a=event.target.closest('a[data-queue-nav]');
    if(!a||event.defaultPrevented||event.button!==0||event.ctrlKey||event.metaKey||event.shiftKey||event.altKey)return;
    event.preventDefault();
    const action=a.dataset.queueNav;
    if(active&&(action==='more'||action==='back'))return;
    load(a);
  });
  window.addEventListener('pagehide',cancel);
})();
