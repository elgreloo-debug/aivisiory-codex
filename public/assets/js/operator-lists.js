'use strict';
(()=>{
 if(!window.fetch||!window.AbortController||!window.DOMParser)return;
 const roots=[...document.querySelectorAll('[data-operator-list]')];
 const prefix=kind=>kind==='audit'?'audit_':'';
 const keys=kind=>['q','page','order','sort','through','after_id','before_id'].map(k=>prefix(kind)+k)
  .concat(kind==='refunds'?['state']:kind==='support'?['prev','next']:[]);
 const position=root=>new URLSearchParams(root.querySelector('[data-list-results]')?.dataset.position);
 function copy(target,source,kind){
  for(const name of keys(kind)){
   if(source.has(name))target.set(name,source.get(name));
   else target.delete(name);
  }
 }
 // Each list owns only its own query keys, including when both requests finish together.
 function remember(){
  const url=new URL(location.href);
  url.searchParams.delete('saved');
  for(const root of roots){
   const query=position(root);
   copy(url.searchParams,query,root.dataset.operatorList);
   for(const anchor of document.querySelectorAll('.locale-switch a[href]')){
    const destination=new URL(anchor.href);
    copy(destination.searchParams,query,root.dataset.operatorList);
    anchor.href=destination.href;
   }
  }
  history.replaceState(history.state,'',url);
 }
 for(const root of roots){
  const kind=root.dataset.operatorList,p=prefix(kind);
  const form=root.querySelector('.operator-search'),input=form.querySelector('input[type=search]');
  const status=root.querySelector('.aiv-grid-feedback');
  let result=root.querySelector('[data-list-results]');
  let revision=0,controller=null,timer=null;
  function cancel(){
   revision++;
   clearTimeout(timer);timer=null;
   controller?.abort();controller=null;
   root.removeAttribute('aria-busy');
   result.querySelector('[data-grid-more]')?.removeAttribute('aria-disabled');
   status.textContent='';
  }
  function setSort(query){
   let field=form.elements.namedItem(p+'sort');
   if(query.has(p+'sort')){
    if(!field){
     field=document.createElement('input');
     field.type='hidden';field.name=p+'sort';form.append(field);
    }
    field.value=query.get(field.name);
   }else field?.remove();
   form.elements.namedItem(p+'order').value=query.get(p+'order')||result.dataset.dir;
  }
  async function load(action=null){
   const append=action?.hasAttribute('data-grid-more');
   if(append&&(timer||controller))return;
   const current=new URLSearchParams(new FormData(form));
   const target=action?new URL(action.href):new URL(location.pathname,location.origin);
   if(target.origin!==location.origin||target.pathname!==location.pathname)return;
   if(!action)target.search=current;
   else{
    if(current.get(p+'q').trim()!==(target.searchParams.get(p+'q')||'')||
       current.get('state')!==target.searchParams.get('state')){
     if(!action.hasAttribute('data-grid-sort'))return load();
     target.searchParams.delete(p+'through');
    }
    target.searchParams.set(p+'q',input.value.trim());
    if(kind==='refunds')target.searchParams.set('state',current.get('state'));
   }
   for(const other of roots)if(other!==root)copy(target.searchParams,position(other),other.dataset.operatorList);
   target.searchParams.set('operator_fragment',kind);
   cancel();
   const token=revision,request=controller=new AbortController();
   const timeout=setTimeout(()=>request.abort(),15000);
   const focus=action===document.activeElement;
   root.setAttribute('aria-busy','true');
   result.querySelector('[data-grid-more]')?.setAttribute('aria-disabled','true');
   status.textContent=root.dataset.busy;
   try{
    const response=await fetch(target,{mode:'same-origin',credentials:'same-origin',redirect:'error',cache:'no-store',signal:request.signal});
    if(token!==revision)return;
    if(response.status===401||response.status===403)result.replaceChildren();
    if(!response.ok||!/^text\/html\b/i.test(response.headers.get('content-type')||''))throw Error();
    const doc=new DOMParser().parseFromString(await response.text(),'text/html');
    if(token!==revision)return;
    const next=doc.body.firstElementChild;
    if(doc.body.childElementCount!==1||next?.dataset.listResults!==kind||!next.querySelector('[data-grid-count]')||
       doc.querySelector('form,script,iframe,object,embed,base'))throw Error();
    const query=new URLSearchParams(next.dataset.position);
    if(query.get('lang')!==form.elements.namedItem('lang').value||
       query.get('operation_id')!==current.get('operation_id')||
       query.get('ticket_id')!==current.get('ticket_id'))throw Error();
    const left=result.querySelector('.table-scroll')?.scrollLeft||0;
    let first;
    if(append){
     const rows=result.querySelector('tbody'),batch=next.querySelector('tbody');
     if(!rows||!batch||Number(next.dataset.offset)!==Number(result.dataset.offset)+rows.rows.length||
       result.dataset.sort!==next.dataset.sort||result.dataset.dir!==next.dataset.dir||
       result.dataset.total!==next.dataset.total)return load();
     const seen=new Set([...rows.rows].map(row=>row.dataset.rowId));
     if([...batch.rows].some(row=>seen.has(row.dataset.rowId)))return load();
     first=batch.rows[0];
     rows.append(...batch.rows);
     next.querySelector('.table-scroll').replaceWith(result.querySelector('.table-scroll'));
     next.querySelector('[data-grid-start]').textContent=result.querySelector('[data-grid-start]').textContent;
     const prev=result.querySelector('[rel=prev]');
     if(prev)next.querySelector('[rel=prev]')?.replaceWith(prev);
     else next.querySelector('[rel=prev]')?.remove();
     next.dataset.offset=result.dataset.offset;
    }
    result.replaceWith(next);result=next;
    const scroll=result.querySelector('.table-scroll');
    if(scroll)scroll.scrollLeft=left;
    setSort(query);
    remember();
    if(focus){
     const node=first||[...result.querySelectorAll('[data-grid-sort]')].find(a=>a.dataset.gridSort===action.dataset.gridSort);
     if(node){node.tabIndex=first?-1:0;node.focus({preventScroll:true});}
    }
    status.textContent='';
   }catch{
    if(token===revision)status.textContent=root.dataset.failed;
   }finally{
    clearTimeout(timeout);
    if(token===revision){
     controller=null;root.removeAttribute('aria-busy');
     result.querySelector('[data-grid-more]')?.removeAttribute('aria-disabled');
    }
   }
  }
  function schedule(event){
   cancel();
   if(!event.isComposing)timer=setTimeout(()=>load(),260);
  }
  input.addEventListener('input',schedule);
  input.addEventListener('compositionend',schedule);
  form.addEventListener('submit',event=>{event.preventDefault();load();});
  form.addEventListener('change',event=>{
   if(!event.target.matches('select'))return;
   if(kind==='support'&&['default','stable'].includes(event.target.value))form.elements.namedItem('sort')?.remove();
   load();
  });
  root.addEventListener('click',event=>{
   const action=event.target.closest('a[data-grid-more],a[data-grid-sort],a[rel=next],a[rel=prev]');
   if(!action||!result.contains(action)||event.button!==0||event.ctrlKey||event.altKey||event.metaKey||event.shiftKey)return;
   event.preventDefault();load(action);
  });
  window.addEventListener('pagehide',cancel);
 }
})();
