// Keep the native select and its existing draft, cancellation and submit handlers.
export function projectSearch(fields,{dash,lang,t,node,icon}){
  if(!window.HTMLDialogElement||document.getElementById('av-project-dialog'))return;
  const css=document.createElement('link');
  css.rel='stylesheet';
  css.href='/aivisiory/assets/css/project-picker.css';
  document.head.append(css);

  const title=t('Найти проект','Знайти проєкт','Find project');
  const dialog=node('dialog');
  dialog.id='av-project-dialog';
  const head=node('div','av-project-head');
  const label=node('label','',title);
  label.id='av-project-label';
  dialog.setAttribute('aria-labelledby',label.id);
  const close=node('button','','×');
  close.type='button';
  close.setAttribute('aria-label',t('Закрыть','Закрити','Close'));
  close.addEventListener('click',()=>dialog.close());
  head.append(label,close);
  const input=node('input');
  input.type='search';
  input.id=label.htmlFor='av-project-term';
  input.autocomplete='off';
  input.autofocus=true;
  input.placeholder=t('Домен или URL','Домен або URL','Domain or URL');
  input.maxLength=2048;
  const state=node('div','av-project-status');
  state.setAttribute('role','status');
  const list=node('div','av-project-hits');
  const more=node('button','av-project-next');
  more.type='button';
  more.hidden=true;
  const next=t('Показать ещё','Показати ще','Show more');
  dialog.append(head,input,state,list,more);
  document.body.append(dialog);
  let picker,pinned,term,timer,request,page;
  const seen=new Set();
  const stop=()=>{
    clearTimeout(timer);
    request?.abort();
    request=null;
  };
  // iOS can leave dvh unchanged while the keyboard covers the bottom of the list.
  const viewport=window.visualViewport;
  function fitDialog(){
    const usable=viewport && viewport.scale===1 && viewport.height>0;
    dialog.toggleAttribute('data-short',Boolean(usable && viewport.height<300));
    if(usable){
      dialog.style.setProperty('--av-picker-height',viewport.height+'px');
    }else{
      dialog.style.removeProperty('--av-picker-height');
    }
  }
  dialog.addEventListener('close',()=>{
    if(dialog.open)return;
    stop();
    viewport?.removeEventListener('resize',fitDialog);
  });

  function choose(id,hostname){
    const options=Array.from(picker.options).filter(option=>option.value);
    if(!options.some(option=>option.value===id)){
      const spare=options.reverse().find(option=>!option.defaultSelected&&!option.selected);
      if(options.length>=20)spare?.remove();
      picker.add(new Option(hostname,id));
    }
    dialog.close();
    picker.value=id;
    picker.focus();
    picker.dispatchEvent(new Event('input',{bubbles:true}));
    picker.dispatchEvent(new Event('change',{bubbles:true}));
  }

  async function load(){
    const current=request=new AbortController();
    const timeout=setTimeout(()=>current.abort(),15000);
    more.disabled=true;
    state.textContent=t('Поиск…','Пошук…','Searching…');
    const query=new URLSearchParams({project_menu:'1',projects_only:'1',lang,
      project_id:pinned,project_search:term,search_page:String(page)});
    try{
      const response=await fetch(dash+'?'+query,{cache:'no-store',redirect:'error',signal:current.signal});
      if(request!==current||!dialog.open)return;
      if(response.status===401||response.status===403){
        list.replaceChildren();
        more.hidden=true;
        state.textContent=t('Проверьте доступ и войдите снова','Перевірте доступ і ввійдіть знову','Check your access and sign in again');
        return;
      }
      if(!response.ok)throw Error();
      const batch=await response.json();
      if(request!==current||!dialog.open)return;
      if(batch.page!==page||!Array.isArray(batch.projects)||typeof batch.more!=='boolean')throw Error();
      // Keep retryable batches atomic. No IDs are committed before the whole page is valid.
      const pending=new Set();
      const fragment=document.createDocumentFragment();
      for(const {id,hostname} of batch.projects){
        if(typeof hostname!=='string'||!hostname.trim()||typeof id!=='string'||!/^[1-9]\d*$/.test(id))throw Error();
        if(seen.has(id)||pending.has(id))continue;
        pending.add(id);
        const button=node('button','',hostname);
        button.type='button';
        button.dataset.projectId=id;
        if(id===picker.value)button.setAttribute('aria-current','true');
        button.addEventListener('click',()=>choose(id,hostname));
        fragment.append(button);
      }
      const first=fragment.firstChild;
      list.append(fragment);
      for(const id of pending)seen.add(id);
      state.textContent=seen.size?
        t('Показано проектов','Показано проєктів','Projects shown')+' · '+seen.size:
        t('Проекты не найдены','Проєктів не знайдено','No projects found');
      // A disabled button can leave focus on the body. Respect any new focus inside the dialog.
      if(page>1&&[more,document.body,dialog].includes(document.activeElement))first?.focus();
      page++;
      more.textContent='＋ '+next;
      more.hidden=!batch.more;
    }catch{
      if(request!==current||!dialog.open)return;
      state.textContent=t('Не удалось загрузить проекты','Не вдалося завантажити проєкти','Could not load projects');
      more.textContent=t('Повторить','Повторити','Retry');
      more.hidden=false;
    }finally{
      clearTimeout(timeout);
      if(request===current)more.disabled=false;
    }
  }
  function refresh(delay){
    stop();
    list.replaceChildren();
    seen.clear();
    page=1;
    state.textContent='';
    more.hidden=true;
    // A pasted URL can contain private query parameters. Only send its host.
    term=input.value.trim().replace(/^(?:https?:)?\/\//i,'').split(/[/?#]/,1)[0].split('@').pop().replace(/:\d+$/,'');
    timer=setTimeout(load,delay);
  }
  input.addEventListener('input',()=>refresh(200));
  more.addEventListener('click',load);
  for(const field of fields){
    const trigger=node('a','av-project-find');
    trigger.href='#'+dialog.id;
    trigger.setAttribute('role','button');
    trigger.setAttribute('aria-haspopup','dialog');
    trigger.setAttribute('aria-controls',dialog.id);
    trigger.setAttribute('aria-label',title);
    trigger.title=title;
    trigger.append(icon('search'));
    trigger.addEventListener('keydown',e=>{
      if(e.key===' '){e.preventDefault();trigger.click();}
    });
    trigger.addEventListener('click',e=>{
      e.preventDefault();
      picker=field;
      pinned=picker.value||'0';
      input.value='';
      fitDialog();
      viewport?.addEventListener('resize',fitDialog);
      dialog.showModal();
      input.focus();
      refresh(0);
    });
    let holder=field.closest('.av-switch');
    if(!holder){
      holder=node('div','av-project-field');
      field.before(holder);
      holder.append(field);
    }
    holder.prepend(trigger);
  }
}
