// The initial page is server rendered; this progressively enhances filters and pagination.
(() => {'use strict';
 const button=document.getElementById('blog-more'),list=document.getElementById('blog-list'),status=document.getElementById('blog-error'),form=document.getElementById('blog-filters');
 if(!button||!list||!status)return;
 const pages=document.getElementById('blog-pages');
 const defaults={more:button.textContent,loading:'Loading…',error:'Could not load articles. Please retry.',loaded:'New articles loaded.',end:'All articles loaded.',empty:'No articles found.'};
 let t=defaults;try{t={...defaults,...JSON.parse(document.getElementById('blog-text').textContent)};}catch{return;}
 let state={q:button.dataset.q||'',sort:button.dataset.sort||'newest',page:Number(button.dataset.page)||2,cursor:button.dataset.cursor||''},busy=false,sequence=0,controller;
 const say=(text,error=false)=>{status.textContent=text;status.setAttribute('role',error?'alert':'status');if(error)status.focus();};
 async function load(replace=false){
  if(busy&&!replace)return;
  const mine=++sequence;if(controller)controller.abort();controller=new AbortController();const active=controller;
  const request=replace?{q:form.elements.q.value,sort:form.elements.sort.value,page:1,cursor:''}:{...state};
  busy=true;button.disabled=true;button.setAttribute('aria-busy','true');list.setAttribute('aria-busy','true');button.textContent=t.loading;say(t.loading);
  const timeout=setTimeout(()=>active.abort(),15000);
  try{
   const params=new URLSearchParams({lang:button.dataset.lang,page:String(request.page),q:request.q,sort:request.sort});if(request.cursor)params.set('cursor',request.cursor);
   const res=await fetch('/aivisiory/api/blog/more?'+params.toString(),{credentials:'same-origin',signal:active.signal,headers:{Accept:'application/json'}});
   if(!res.ok)throw Error('HTTP');const data=await res.json();if(mine!==sequence)return;
   if(typeof data.html!=='string'||typeof data.has_more!=='boolean'||!Number.isSafeInteger(data.next_page)||data.next_page!==request.page+1||(data.has_more&&(typeof data.next_cursor!=='string'||!/^[A-Za-z0-9_-]{1,2048}$/.test(data.next_cursor))))throw Error('RESPONSE');
   const template=document.createElement('template');template.innerHTML=data.html;
   const existing=new Set(replace?[]:[...list.querySelectorAll('h2 a')].map(a=>a.href)),added=[];
   for(const card of [...template.content.children]){
    if(!card.matches('article.blog-card'))throw Error('CARD');const link=card.querySelector('h2 a');if(!link)throw Error('LINK');const url=new URL(link.href,location.origin);
    if(url.origin!==location.origin||!/^\/aivisiory\/(?:ru\/|ua\/)?blog\/[a-z0-9-]+$/.test(url.pathname))throw Error('LINK');
    if(document.body.dataset.base===''){
      for(const a of card.querySelectorAll('a[href]')){
        if(a.href===url.href)a.href=url.pathname.slice('/aivisiory'.length);
      }
    }
    if(!existing.has(link.href)){existing.add(link.href);added.push(card);}
   }
   if(replace)list.replaceChildren();list.append(...added);
   state={...request,page:data.next_page,cursor:data.next_cursor||''};button.dataset.page=String(state.page);button.dataset.cursor=state.cursor;button.dataset.q=state.q;button.dataset.sort=state.sort;button.hidden=!data.has_more;
   say(!list.children.length?t.empty:data.has_more?t.loaded:t.end);
   if(button.hidden)(added.length?added[0].querySelector('h2 a'):status).focus();
   if(replace){
    if(pages)pages.hidden=true;
    const url=new URL(location.href);
    url.searchParams.delete('page');
    for(const key of ['q','sort'])state[key]?url.searchParams.set(key,state[key]):url.searchParams.delete(key);
    history.replaceState(null,'',url);
    let robots=document.head.querySelector('meta[name="robots"]');
    if(state.q.trim()||state.sort!=='newest'){
     if(!robots){robots=document.createElement('meta');robots.name='robots';document.head.append(robots);}
     robots.content='noindex,follow';
    }else if(robots?.content==='noindex,follow')robots.remove();
   }
  }catch(e){if(mine===sequence)say(t.error,true);}
  finally{clearTimeout(timeout);if(mine===sequence){busy=false;button.disabled=false;button.removeAttribute('aria-busy');list.removeAttribute('aria-busy');button.textContent=t.more;}}
 }
 button.addEventListener('click',()=>load());
 // A paginated landing needs new server metadata, localized links and a first-page title.
 if(form&&!new URL(location.href).searchParams.has('page'))form.addEventListener('submit',e=>{e.preventDefault();load(true);});
 if(button.dataset.hasMore!==undefined)button.hidden=button.dataset.hasMore!=='1';
 if(pages){
  const next=pages.querySelector('a[rel="next"]');
  if(next)next.hidden=true;
  pages.hidden=!pages.querySelector('a[rel="prev"]');
 }
})();
