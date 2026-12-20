'use strict';
(() => {
 const el = id => document.getElementById(id);
 const cfg = JSON.parse(el('report-config').textContent);
 const tr = (en,ru,uk) => ({en,ru,uk})[cfg.lang];
 const all = tr('Project','Проект','Проєкт')+' · '+cfg.host;
 const retry = tr('Check access and reconnect.','Проверьте доступ и подключитесь заново.','Перевірте доступ і підключіться знову.');
 const mismatch = tr('This resource does not cover this site or page.','Ресурс не охватывает этот сайт или страницу.','Ресурс не охоплює цей сайт або сторінку.');
 const denied = tr('Google access was not granted.','Google не предоставил доступ.','Google не надав доступу.');
 const page = el('target');
 const metricFormat = new Intl.NumberFormat(cfg.lang,{maximumFractionDigits:2});
 const sources = [];
 const endpoint = '/aivisiory/analysis-workspace?'+new URLSearchParams({google:1,project_id:cfg.project,lang:cfg.lang});
 let targetId = String(cfg.page), url = cfg.url, current = 1, listVersion = 0;
 el('intro').textContent=tr(
  'Choose each Google account and grant read access. Only your resource choices are saved. Reloading ends access in this tab.',
  'Выберите аккаунт Google для каждого источника и разрешите чтение. Сохраняется только выбор ресурсов. При перезагрузке вкладки доступ завершится.',
  'Оберіть акаунт Google для кожного джерела та дозвольте читання. Зберігається лише вибір ресурсів. Перезавантаження вкладки завершить доступ.');
 const add = (parent,tag,text='',cls='') => {
  const node=document.createElement(tag);
  node.textContent=text;
  node.className=cls;
  parent.append(node);
  return node;
 };
 function button(parent,text,fn,cls='secondary') {
  const b=add(parent,'button',text,cls);
  b.type='button';
  b.onclick=fn;
  return b;
 }
 async function request(path,opts={}) {
  const response=await fetch(path,{signal:AbortSignal.timeout(25000),...opts});
  if(!response.ok) {
   const reason=(await response.json().catch(()=>null))?.error?.status;
   const err=new Error('HTTP '+response.status+' '+(reason||'')+' · '+retry);
   err.status=response.status;
   throw err;
  }
  if(response.status!==204) return response.json();
 }
 function failure(err) {
  return err.status || err.message===mismatch ? err.message : tr('Request failed. Check your connection.','Ошибка запроса. Проверьте соединение.','Помилка запиту. Перевірте з’єднання.');
 }
 async function check(id) {
  const data=await request(endpoint+'&check=1&url_id='+encodeURIComponent(id),{headers:{'X-Report-Session':cfg.csrf}});
  if(data.host!==cfg.host || data.url!==url) throw Error(mismatch);
 }
 function options(rows) {
  page.replaceChildren(new Option(all,'0'));
  if(url && !rows.some(item=>String(item.id)===targetId)) page.add(new Option(url,targetId));
  for(const row of rows) page.add(new Option(row.url,row.id));
  page.value=targetId;
  el('scope').textContent=url||all;
 }
 async function list(n) {
  const version=++listVersion;
  try {
   const data=await request(endpoint+'&list=1&page='+n+'&q='+encodeURIComponent(el('find').elements.q.value));
   if(version!==listVersion) return;
   current=data.page;
   options(data.items);
   el('prev').disabled=current===1;
   el('next').disabled=current===data.pages;
   el('count').textContent=current+' / '+data.pages+' · '+data.total+' URL';
  } catch(e) { if(version===listVersion) el('scope').textContent=failure(e); }
 }
 el('prev').onclick=()=>list(current-1);
 el('next').onclick=()=>list(current+1);
 el('find').onsubmit=e=>{e.preventDefault();list(1);};
 page.onchange=()=>{
  targetId=page.value;
  url=targetId==='0'?'':page.selectedOptions[0].textContent;
  el('scope').textContent=url||all;
  history.replaceState(null,'',endpoint+'&url_id='+targetId);
  for(const s of sources) s.refresh();
 };
 const within=(host,base)=>host===base||host.endsWith('.'+base);
 function covers(site) {
  const host=url?new URL(url).hostname:cfg.host;
  if(site.startsWith('sc-domain:')) return within(host,site.slice(10));
  if(!site.startsWith('https://')) return false;
  try {
   return within(new URL(site).hostname,cfg.host) && (!url||url.startsWith(site));
  } catch { return false; }
 }
 const exact=(fieldName,value)=>({filter:{fieldName,stringFilter:{matchType:'EXACT',value,caseSensitive:true}}});
 function query(ga,key,days) {
  if(ga) {
   if(!/^properties\/[1-9]\d*$/.test(key)) throw Error(mismatch);
   const path=url?new URL(url):null;
   const filters=path?[exact('hostName',path.hostname),exact('pagePathPlusQueryString',path.pathname+path.search)]:
    [{filter:{fieldName:'hostName',stringFilter:{matchType:'FULL_REGEXP',value:'(.+\\.)?'+cfg.host.replaceAll('.','\\.'),caseSensitive:false}}}];
   return ['https://analyticsdata.googleapis.com/v1beta/'+key+':runReport',{
    dateRanges:[{startDate:days+'daysAgo',endDate:'yesterday'}],
    metrics:[{name:'sessions'},{name:'activeUsers'}],
    dimensionFilter:path?{andGroup:{expressions:filters}}:filters[0]
   }];
  }
  if(!covers(key)) throw Error(mismatch);
  const today=new Intl.DateTimeFormat('sv-SE',{timeZone:'America/Los_Angeles'}).format(new Date());
  const day=n=>new Date(Date.parse(today+'T00:00:00Z')-86400000*n).toISOString().slice(0,10);
  const filter=url?{operator:'equals',expression:url}:
   {operator:'includingRegex',expression:'^https?://([^/]+\\.)?'+cfg.host.replaceAll('.','\\.')+'/'};
  return ['https://www.googleapis.com/webmasters/v3/sites/'+encodeURIComponent(key)+'/searchAnalytics/query',{
   startDate:day(days),endDate:day(1),type:'web',dataState:'all',
   dimensionFilterGroups:[{filters:[{dimension:'page',...filter}]}]
  }];
 }
 function source(name) {
  const ga=name==='ga4', root=el(name);
  const scope='https://www.googleapis.com/auth/'+(ga?'analytics':'webmasters')+'.readonly';
  let token='', saved=cfg.choices[name]||'', key='', days=28, sequence=0, timer, generation=0;
  const selection=add(root,'p');
  const actions=add(root,'div','','line');
  const connect=button(actions,tr('Connect via Google','Подключить через Google','Підключити через Google'),authorize,'');
  const switchUser=button(actions,tr('Switch account','Сменить аккаунт','Змінити акаунт'),()=>{clear();authorize();});
  const forget=button(actions,tr('Disconnect','Отключить','Відключити'),()=>save(''));
  const chooser=add(root,'select');
  const placeholder=ga?tr('Choose GA4 property','Выбрать ресурс GA4','Вибрати ресурс GA4'):tr('Choose GSC site','Выбрать сайт GSC','Вибрати сайт GSC');
  chooser.setAttribute('aria-label',placeholder);
  chooser.onchange=()=>{if(chooser.value) save(chooser.value);};
  const status=add(root,'div');
  status.setAttribute('role','status');
  const output=add(root,'div');
  const periods=add(root,'div','','line');
  for(const n of [28,90]) button(periods,n+tr(' days',' дней',' днів'),()=>{days=n;refresh();});
  function render() {
   selection.textContent=saved?(token&&key?chooser.selectedOptions[0].textContent:tr('Saved','Сохранено','Збережено')+' · '+saved):'';
   connect.hidden=!!token;
   switchUser.hidden=!token;
   chooser.hidden=!token||!chooser.options.length;
   forget.hidden=!token&&!saved;
   periods.hidden=!key;
   for(const [i,b] of [...periods.children].entries()) b.setAttribute('aria-pressed',String(days===[28,90][i]));
  }
  function clear() {
   clearTimeout(timer);
   generation++; sequence++; token='';key='';
   output.replaceChildren(); chooser.replaceChildren(); status.textContent='';
   connect.disabled=false;
   render();
  }
  function authorize() {
   if(!window.google?.accounts?.oauth2) {status.textContent='Google Identity Services · '+retry;return;}
   const active=++generation;
   connect.disabled=true;
   const failed=()=>{
    if(active!==generation) return;
    clear();
    status.textContent=denied+' '+retry;
   };
   try {
    google.accounts.oauth2.initTokenClient({
     client_id:cfg.client,scope,include_granted_scopes:false,prompt:'select_account consent',
     error_callback:failed,
     callback:r=>{
      if(active!==generation) return;
      if(!r.access_token||!google.accounts.oauth2.hasGrantedAllScopes(r,scope)) return failed();
      token=r.access_token;
      timer=setTimeout(()=>{clear();status.textContent=retry;},Number(r.expires_in||3600)*1000);
      load(active);
     }
    }).requestAccessToken();
   } catch {failed();}
  }
  const api=(path,body)=>request(path,{
   method:body?'POST':'GET',credentials:'omit',redirect:'error',
   headers:{Authorization:'Bearer '+token,...(body?{'Content-Type':'application/json'}:{})},
   body:JSON.stringify(body)
  });
  async function load(active) {
   status.textContent=tr('Loading…','Загрузка…','Завантаження…');
   try {
    const items=[];
    if(ga) {
     let next='';
     do {
      const d=await api('https://analyticsadmin.googleapis.com/v1beta/accountSummaries?pageSize=200&pageToken='+encodeURIComponent(next));
      if(active!==generation) return;
      for(const a of d.accountSummaries||[]) for(const p of a.propertySummaries||[]) {
       if(/^properties\/[1-9]\d*$/.test(p.property)) items.push(new Option([a.displayName,p.displayName,p.property].join(' · '),p.property));
      }
      next=d.nextPageToken;
     } while(next);
    } else {
     const d=await api('https://www.googleapis.com/webmasters/v3/sites');
     for(const s of d.siteEntry||[]) if(s.permissionLevel!=='siteUnverifiedUser') items.push(new Option(s.siteUrl,s.siteUrl));
    }
    if(active!==generation) return;
    const blank=new Option(placeholder,'');blank.disabled=true;
    const previous=items.findIndex(opt=>opt.value===saved);
    if(previous>=0) items.unshift(...items.splice(previous,1));
    chooser.replaceChildren(blank,...items);chooser.value='';
    render();
    status.textContent=items.length?placeholder:tr('No resources.','Нет доступных ресурсов.','Немає доступних ресурсів.');
    updateSites();
   } catch(e) {if(active===generation){clear();status.textContent=failure(e);}}
  }
  function updateSites() {
   if(!ga) for(const opt of chooser.options) opt.disabled=!opt.value||!covers(opt.value);
   if(!key && chooser.options.length>1) status.textContent=[...chooser.options].some(opt=>!opt.disabled)?placeholder:mismatch;
  }
  async function save(value) {
   const active=generation;
   sequence++; output.replaceChildren();
   switchUser.disabled=forget.disabled=chooser.disabled=connect.disabled=true;
   periods.hidden=true;
   try {
    await request(endpoint,{method:'POST',body:new URLSearchParams({csrf:cfg.csrf,source:name,key:value})});
    saved=value;
    if(!value) {clear();return;}
    if(active!==generation) return;
    key=value;chooser.disabled=false;refresh();
   } catch(e) {
    chooser.value=key;
    status.textContent=failure(e);
   } finally {
    switchUser.disabled=forget.disabled=chooser.disabled=connect.disabled=false;
    render();
   }
  }
  async function refresh() {
   const version=++sequence;
   output.replaceChildren();
   updateSites(); render();
   if(!token||!key||chooser.disabled) return;
   status.textContent=tr('Loading…','Загрузка…','Завантаження…');
   try {
    const [path,body]=query(ga,key,days);
    await check(targetId);
    if(version!==sequence) return;
    const result=await api(path,body);
    if(version!==sequence) return;
    await check(targetId);
    if(version!==sequence) return;
    const row=result.rows?.[0];
    if(!row) {
     status.textContent=tr('No data.','Нет данных.','Немає даних.')+(days===28?tr(' Try 90 days.',' Попробуйте 90 дней.',' Спробуйте 90 днів.'):'');
     return;
    }
    const values=ga?row.metricValues.map(m=>m.value):[row.clicks,row.impressions,row.ctr*100,row.position];
    const labels=ga?[tr('Sessions','Сеансы','Сеанси'),tr('Active users','Активные пользователи','Активні користувачі')]:
     [tr('Clicks','Клики','Кліки'),tr('Impressions','Показы','Покази'),'CTR (%)',tr('Average position','Средняя позиция','Середня позиція')];
    if(labels.some((_,i)=>values[i]==null||!Number.isFinite(Number(values[i])))) throw Error();
    status.textContent=tr('Report received','Отчёт получен','Звіт отримано')+' · '+(ga?days+tr(' days through yesterday',' дней по вчера',' днів до вчора включно'):body.startDate+' — '+body.endDate+' PT');
    const dl=add(output,'dl');
    labels.forEach((label,i)=>{
     const box=add(dl,'div'); add(box,'dt',label); add(box,'dd',metricFormat.format(values[i]));
    });
   } catch(e) {
    if(version!==sequence) return;
    if(e.status===401) clear();
    status.textContent=failure(e);
   }
  }
  render();
  sources.push({refresh,clear});
 }
 options([]);list(1);source('gsc');source('ga4');
 const endSession=()=>sources.forEach(s=>s.clear());
 window.addEventListener('pagehide',endSession);
 document.addEventListener('visibilitychange',async()=>{
  if(document.hidden) return;
  const id=targetId;
  try { await check(id); }
  catch(e) {
   if(id!==targetId) return;
   endSession();
   el('scope').textContent=failure(e);
  }
 });
})();
