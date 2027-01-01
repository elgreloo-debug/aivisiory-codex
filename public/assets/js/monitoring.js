'use strict';
(()=>{
 const by=id=>document.getElementById(id), config=by('workspace-config'),form=by('monitor-form');
 if(!config||!form)return;
 const c=JSON.parse(config.textContent),t=c.monitor_text,api='/aivisiory/api/local-reports';
 const message=text=>{by('monitor-message').textContent=text;};
 const add=(parent,tag,text,cls)=>{
  const n=document.createElement(tag);
  if(cls)n.className=cls;
  n.textContent=text;parent.append(n);
  return n;
 };
 const utc=v=>v?String(v).replace('T',' ').replace(/Z$/,'')+' UTC':'—';
 const metric=key=>Object.hasOwn(t.metrics,key)?t.metrics[key]:key;
 const sign=op=>op==='lt'?'<':op==='gt'?'>':'—';
 const condition=r=>[metric(r.metric),sign(r.operator),r.threshold].join(' ');
 function metricsForSource(){
  const field=form.elements.metric,value=field.value;
  const keys=form.elements.source_service.value==='ga4'?['sessions','conversions']:['clicks','impressions'];
  field.replaceChildren();
  for(const key of keys)add(field,'option',metric(key)).value=key;
  field.value=keys.includes(value)?value:keys[0];
 }
 metricsForSource();
 form.elements.source_service.addEventListener('change',metricsForSource);
 async function request(body){
  const r=await fetch(api,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},
   body:JSON.stringify({csrf:c.csrf,project_id:c.project,report_kind:'service',...body})});
  if(!r.ok)throw Error('REQUEST');
  return r.json();
 }
 function reportLink(parent,id,owner=true){
  if(!id)return;
  const link=add(parent,owner?'a':'span',t.report+' #'+id+(owner?' →':''),'monitor-report');
  if(owner)link.href='/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:c.project,lang:c.lang,service_report_id:id});
 }
 function entry(parent,kind,row){
  const li=add(parent,'li','','monitor-entry');li.dataset.id=row.id;
  const info=add(li,'div','','monitor-summary'),tools=add(li,'div','','monitor-actions');
  if(kind==='rules'){
   const active=Number(row.is_active)===1;
   add(info,'strong',row.rule_key);
   add(info,'span',active?t.active:t.paused,active?'monitor-on':'monitor-off');
   add(info,'p',row.source_label+' · '+condition(row.rules[0]).replaceAll(' ',' '));
   if(row.rules.length>1){
    const details=add(info,'details','');
    add(details,'summary',t.show_conditions+' · '+row.rules.length);
    for(const r of row.rules)add(details,'p',r.id+' · '+condition(r));
   }
   add(info,'small','#'+row.id+' · '+t.every+' '+row.interval_seconds+' '+t.seconds+(active?' · '+t.next_check+' '+utc(row.next_due_at):''));
   const button=add(tools,'button',active?t.stop:t.resume,'secondary');
   button.type='button';button.dataset.toggle=row.id;button.dataset.enabled=active?'0':'1';
   button.setAttribute('aria-label',button.textContent+' · '+row.rule_key);
   reportLink(tools,row.last_source_run_id);
  }else{
   const r=row.evidence;
   add(info,'strong',metric(r.metric)+' · '+r.value);
   add(info,'span',t.threshold+' '+sign(r.operator)+' '+r.threshold,'monitor-threshold');
   add(info,'p',t.rule+' '+row.rule_name+' · '+t.measured+' '+utc(r.observed_at));
   add(info,'small','#'+row.id+' · '+t.created+' '+utc(row.created_at));
   reportLink(tools,row.run_id,row.can_open);
  }
 }
 function live(kind){
  const id='monitor-'+kind,list=by(id),count=by(id+'-count'),more=by(id+'-pages').querySelector('button');
  const search=by(id+'-q'),sort=by(id+'-sort'),dir=by(id+'-dir');
  let version=0,timer,controller,page=0,snapshot=null,total=0,hasMore=false;
  function busy(on){
   list.setAttribute('aria-busy',String(on));more.disabled=on;
   more.setAttribute('aria-busy',String(on));
   if(on)count.textContent=t.loading;
  }
  function invalidate(){
   clearTimeout(timer);version++;
   if(controller)controller.abort();
  }
  async function load(append=false){
   invalidate();
   const token=version, requested=append?page+1:1;
   controller=new AbortController();
   busy(true);
   if(!append){more.hidden=true;list.replaceChildren();hasMore=false;}
   const params=new URLSearchParams({project_id:c.project,report_kind:'service',monitor_action:kind,
    lang:c.lang,page:requested,q:search.value,sort:sort.value,dir:dir.value});
   if(append)params.set('snapshot',snapshot);
   try{
    const response=await fetch(api+'?'+params,{credentials:'same-origin',cache:'no-store',signal:controller.signal});
    if(!response.ok)throw Error('REQUEST');
    const data=await response.json();
    if(token!==version)return;
    const rows=document.createDocumentFragment();
    if(append&&(data.page!==requested||data.snapshot!==snapshot||data.total!==total||
       data.items.some(r=>list.querySelector('[data-id="'+Number(r.id)+'"]')))){
     count.textContent=t.stale;more.hidden=true;return;
    }
    for(const row of data.items)entry(rows,kind,row);
    const first=rows.firstElementChild,moveFocus=append&&document.activeElement===more;
    list.append(rows);
    page=data.page;total=data.total;snapshot=data.snapshot;hasMore=page<data.pages;
    more.hidden=!hasMore;
    count.textContent=total?t.shown+' '+list.children.length+' / '+total:t.empty;
    if(moveFocus&&first){first.tabIndex=-1;first.focus();}
   }catch(_){
    if(version===token){count.textContent=t.error;more.hidden=!hasMore;}
   }finally{if(version===token)busy(false);}
  }
  search.addEventListener('input',()=>{
   invalidate();busy(true);more.hidden=true;
   timer=setTimeout(()=>load(),250);
  });
  search.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();load();}});
  for(const field of [sort,dir])field.addEventListener('change',()=>load());
  more.addEventListener('click',()=>load(true));
  return ()=>load();
 }
 const rules=live('rules'),alerts=live('alerts'),panel=by('monitor-panel').querySelector('details');
 let opened=false,saving=false,pending=null;
 function refresh(){opened=true;message('');rules();alerts();}
 panel.addEventListener('toggle',()=>{if(panel.open&&!opened)refresh();});
 if(panel.open)refresh();
 by('monitor-refresh').addEventListener('click',refresh);
 form.addEventListener('submit',async e=>{e.preventDefault();if(saving||!form.reportValidity())return;const f=new FormData(form),threshold=Number(f.get('threshold')),interval=Number(f.get('interval_seconds'));if(!Number.isFinite(threshold)||threshold<0||!Number.isInteger(interval)||interval<60||interval>86400){message(t.error);return;}
  const data={schedule:{rule_key:f.get('rule_key'),source_service:f.get('source_service'),interval_seconds:interval},rules:[{id:'threshold',metric:f.get('metric'),operator:f.get('operator'),threshold}]},fingerprint=JSON.stringify(data);if(!pending||pending.fingerprint!==fingerprint){const bytes=new Uint8Array(16);crypto.getRandomValues(bytes);pending={fingerprint,key:[...bytes].map(v=>v.toString(16).padStart(2,'0')).join('')};}saving=true;by('monitor-save').disabled=true;
  try{await request({service:'monitoring',data,lang:c.lang,request_key:pending.key});pending=null;message(t.saved);await rules();}catch(_){message(t.error);}finally{saving=false;by('monitor-save').disabled=false;}
 });
 by('monitor-rules').addEventListener('click',async e=>{const b=e.target.closest('button[data-toggle]');if(!b||b.disabled)return;b.disabled=true;try{await request({monitor_action:'toggle',monitor_id:Number(b.dataset.toggle),enabled:b.dataset.enabled==='1'});message(t.saved);await rules();}catch(_){message(t.error);}finally{b.disabled=false;}});
})();
