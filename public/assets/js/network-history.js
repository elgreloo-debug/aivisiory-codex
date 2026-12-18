'use strict';
(()=>{
 const cfg=document.getElementById('workspace-config'),nav=document.getElementById('network-pages'),list=document.getElementById('network-report-list');if(!cfg||!nav||!list)return;
 const filter=document.getElementById('network-filter');
 const c=JSON.parse(cfg.textContent),t=c.text,nt=c.network_text;let busy=false;
 nav.setAttribute('aria-label',nt.history);
 const historyMessage=document.createElement('p');
 historyMessage.id='network-history-message';historyMessage.setAttribute('role','status');filter.after(historyMessage);
 let requestedFilters=new URLSearchParams(new FormData(filter)),appliedFilters=requestedFilters,queuedFilter=false;
 const add=(parent,tag,text)=>{const node=document.createElement(tag);node.textContent=String(text);parent.append(node);return node;};
 async function load(button,filters=appliedFilters){if(!button||busy)return;busy=true;list.setAttribute('aria-busy','true');
  try{const response=await fetch('/aivisiory/api/local-reports?'+new URLSearchParams({...Object.fromEntries(filters),project_id:c.project,report_kind:'network',page:button.dataset.page}),{credentials:'same-origin'});if(!response.ok)throw Error('REQUEST_FAILED');const data=await response.json();if(queuedFilter)return;if(!Array.isArray(data.items))throw Error('INVALID_HISTORY');const restoreFocus=nav.contains(document.activeElement);
   appliedFilters=filters;historyMessage.setAttribute('role','status');
   historyMessage.textContent=data.total?t.total+': '+data.total+' · '+data.page+' / '+data.pages:t.empty;
   if(!button.dataset.append)list.replaceChildren();for(const empty of list.querySelectorAll('.empty'))empty.remove();const existing=new Set([...list.querySelectorAll('[data-row]')].map(n=>n.dataset.row));
   let firstNew;
   for(const row of data.items){if(existing.has(String(row.id)))continue;const item=add(list,'li','');item.dataset.row=String(row.id);add(item,'strong',row.url);add(item,'small',row.created_at+' · '+row.source+' · '+t.issues+': '+row.issues);const link=add(item,'a',nt.open);firstNew ||= link;link.href='/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:c.project,lang:c.lang,network_report_id:row.id});}
   if(!list.children.length)add(list,'li',t.empty).className='empty';nav.replaceChildren();add(nav,'span',t.total+': '+data.total);
   for(const p of [...new Set([1,data.page-1,data.page,data.page+1,data.pages].filter(p=>p>0&&p<=data.pages))].sort((a,b)=>a-b)){const b=add(nav,'button',p);b.type='button';b.className='secondary';b.dataset.page=String(p);if(p===data.page)b.setAttribute('aria-current','page');}
   if(data.page<data.pages){const b=add(nav,'button',t.more);b.type='button';b.className='secondary';b.dataset.page=String(data.page+1);b.dataset.append='1';}
   if(restoreFocus){
    const current=nav.querySelector('[aria-current=page]');
    (button.dataset.append && firstNew ? firstNew : current)?.focus();
   }
  }catch(_){if(!queuedFilter){historyMessage.setAttribute('role','alert');historyMessage.textContent=t.error;}}finally{busy=false;list.removeAttribute('aria-busy');if(queuedFilter){queuedFilter=false;load({dataset:{page:'1'}},requestedFilters);}}
 }
 nav.addEventListener('click',event=>load(event.target.closest('button[data-page]')));
 filter.addEventListener('submit',event=>{event.preventDefault();requestedFilters=new URLSearchParams(new FormData(filter));if(busy)queuedFilter=true;else load({dataset:{page:'1'}},requestedFilters);});
})();
