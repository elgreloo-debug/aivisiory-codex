'use strict';
(()=>{
 const cfg=document.getElementById('workspace-config'),nav=document.getElementById('network-pages'),list=document.getElementById('network-report-list');if(!cfg||!nav||!list)return;
 const filter=document.getElementById('network-filter');
 const c=JSON.parse(cfg.textContent),t=c.text,nt=c.network_text;let busy=false;
 const add=(parent,tag,text)=>{const node=document.createElement(tag);node.textContent=String(text);parent.append(node);return node;};
 async function load(button){if(!button||busy)return;busy=true;
  try{const response=await fetch('/aivisiory/api/local-reports?'+new URLSearchParams({...Object.fromEntries(new FormData(filter)),project_id:c.project,report_kind:'network',page:button.dataset.page}),{credentials:'same-origin'});if(!response.ok)throw Error('REQUEST_FAILED');const data=await response.json();if(!button.dataset.append)list.replaceChildren();for(const empty of list.querySelectorAll('.empty'))empty.remove();const existing=new Set([...list.querySelectorAll('[data-row]')].map(n=>n.dataset.row));
   for(const row of data.items){if(existing.has(String(row.id)))continue;const item=add(list,'li','');item.dataset.row=String(row.id);add(item,'strong',row.url);add(item,'small',row.created_at+' · '+row.source+' · '+t.issues+': '+row.issues);const link=add(item,'a',nt.open);link.href='/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:c.project,lang:c.lang,network_report_id:row.id});}
   if(!list.children.length)add(list,'li',t.empty).className='empty';nav.replaceChildren();add(nav,'span',t.total+': '+data.total);
   for(const p of [...new Set([1,data.page-1,data.page,data.page+1,data.pages].filter(p=>p>0&&p<=data.pages))].sort((a,b)=>a-b)){const b=add(nav,'button',p);b.type='button';b.className='secondary';b.dataset.page=String(p);if(p===data.page)b.setAttribute('aria-current','page');}
   if(data.page<data.pages){const b=add(nav,'button',t.more);b.type='button';b.className='secondary';b.dataset.page=String(data.page+1);b.dataset.append='1';}
  }catch(_){const message=document.getElementById('workflow-message');message.textContent=t.error;message.className='error';}finally{busy=false;}
 }
 nav.addEventListener('click',event=>load(event.target.closest('button[data-page]')));
 filter.addEventListener('submit',event=>{event.preventDefault();load({dataset:{page:'1'}});});
})();
