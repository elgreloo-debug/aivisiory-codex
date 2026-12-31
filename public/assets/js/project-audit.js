'use strict';
(() => {
  const $=id=>document.getElementById(id);
  const root=$('project-audit');
  if(!root)return;
  const lang=document.documentElement.lang;
  const t=(ru,uk,en)=>({ru,uk,en})[lang];
  const selected=$('selected-url-id');
  const list=$('url-list');
  const start=$('project-start');
  const workflow=$('project-jump')?.previousElementSibling;
  const primary=workflow?.matches('nav.line') && workflow.querySelector('a.button');
  if(start && primary) workflow.before($('report-overview'));
  if(selected && list){
    const form=$('service-form');
    const context=document.createElement('p');
    context.id='service-page-context';
    context.setAttribute('aria-live','polite');
    form?.prepend(context);
    const updatePage=()=>{
      const picked=Number(selected.value)>0;
      for(const a of document.querySelectorAll('#seo-menu a[data-service]')){
        const u=new URL(a.getAttribute('href'),location.origin);
        if(picked)u.searchParams.set('url_id',selected.value);
        else u.searchParams.delete('url_id');
        a.setAttribute('href',u.pathname+u.search+u.hash);
      }
      const available=picked || Boolean(list.querySelector('.select-url'));
      const target=picked?'#check-page':available?'#project-pages':'#page-intake';
      if(primary && available){
        primary.href=target;
        primary.textContent=picked?t('Проверить страницу','Перевірити сторінку','Check a page')
          :t('Выбрать страницу','Вибрати сторінку','Choose a page');
      }
      if(start && start.dataset.stage==='empty' && available){
        start.dataset.stage='ready';
        start.querySelector('[data-step=empty]').hidden=true;
        start.querySelector('[data-step=ready]').hidden=false;
      }
      const link=document.createElement('a');
      link.href=target;
      link.textContent=picked?t('Сменить страницу','Змінити сторінку','Change page')
        :available?t('Выбрать страницу','Вибрати сторінку','Choose a page')
        :t('Добавить страницу','Додати сторінку','Add a page');
      if(picked){
        const address=document.createElement('bdi');
        address.textContent=$('selected-url').textContent;
        context.replaceChildren(t('Выбрана страница','Вибрано сторінку','Selected page')+' · ',address,' ',link);
      }else context.replaceChildren(link);
    };
    selected.addEventListener('change',updatePage);
    if(!Number(selected.value)){
      const observer=new MutationObserver(()=>{
        if(list.querySelector('.select-url')){
          observer.disconnect();
          updatePage();
        }
      });
      observer.observe(list,{childList:true});
    }
    updatePage();
  }
  // A successful save invalidates the server-rendered priority and counts.
  // Keep the draft and keyboard focus in place until the user follows a link.
  const overview=$('report-overview');
  if(overview){
    document.addEventListener('workbench-saved',event=>{
      const id=Number(event.detail?.report_id);
      if(!Number.isSafeInteger(id) || id<1)return;
      // The workbench replaces the current URL with the saved report permalink.
      // Return to the project so this is a new GET, not a hash-only navigation.
      const params=new URLSearchParams({project_id:root.dataset.project,lang});
      const heading=document.createElement('h2');
      heading.textContent=t('Отчёт сохранён','Звіт збережено','Report saved');
      const jump=document.createElement('a');
      jump.href='#service-content';
      jump.textContent=t('Перейти к результатам','Перейти до результатів','Go to results');
      const refresh=document.createElement('a');
      refresh.href='/aivisiory/analysis-workspace?'+params+'#report-overview';
      refresh.textContent=t('Обновить сводку проекта','Оновити зведення проєкту','Refresh project summary');
      const links=document.createElement('div');
      links.className='line';
      links.append(jump,refresh);
      overview.dataset.state='refresh-required';
      overview.replaceChildren(heading,links);
    });
  }
  if(start){
    const result=(href,label)=>{
      if(!start.isConnected)return;
      const link=document.createElement('a');
      link.href=href;
      link.textContent=label;
      start.dataset.stage='checked';
      start.replaceChildren(link);
    };
    const copy=$('report-permalink');
    if(copy)new MutationObserver(()=>{
      if(!copy.hidden && copy.search.includes('report_id=')){
        result(copy.href+'#saved-report',t('Открыть отчёт по копии HTML','Відкрити звіт за копією HTML','Open saved HTML report'));
      }
    }).observe(copy,{attributes:true,attributeFilter:['href']});
    const feedback=$('check-feedback');
    if(feedback)new MutationObserver(()=>{
      const link=feedback.querySelector('a[href]');
      if(link)result(link.href,link.textContent);
    }).observe(feedback,{childList:true});
  }
  const index=$('page-factor-index');
  if(index && selected){
    const names=JSON.parse($('factor-index-data').textContent);
    const guide=$('factor-input-guide'),routes=JSON.parse($('factor-input-data')?.textContent||'{}');
    const ids=Object.keys(names),lookup=$('factor-lookup'),state=$('factor-state');
    const note=$('factor-page-note'),open=$('factor-open'),list=$('factor-index-rows');
    const labels=Object.fromEntries([...state.options].map(o=>[o.value,o.textContent]));
    const rank={NEEDS_REVIEW:0,OBSERVED:1,NOT_MEASURED:2};
    let results=null,request=null;
    const draw=()=>{
      const query=lookup.value.trim().toLowerCase();
      const matches=ids.filter(id=>(state.value==='all'||results?.[id]?.status===state.value)
        &&(id+' '+names[id]).toLowerCase().includes(query));
      if(results)matches.sort((a,b)=>rank[results[a].status]-rank[results[b].status]);
      const items=document.createDocumentFragment();
      for(const id of matches){
        const item=document.createElement('li'),title=document.createElement(results?'a':'span');
        if(results)title.href=open.href.split('#')[0]+'#factor-'+id;
        const code=document.createElement('b');code.textContent=id;
        title.append(code,' ',names[id]);item.append(title);
        if(results){
          const pill=document.createElement('small');
          pill.dataset.result=results[id].status;pill.textContent=labels[pill.dataset.result];item.append(pill);
        }
        items.append(item);
      }
      if(guide){
        const route=matches.length===1?routes[matches[0]]:null;
        guide.hidden=!route;guide.replaceChildren();
        if(route){
          const link=document.createElement('a');
          const params=new URLSearchParams({project_id:root.dataset.project,lang,focus_service:route.service});
          if(route.page&&Number(selected.value)>0)params.set('url_id',selected.value);
          link.href='/aivisiory/analysis-workspace?'+params+'#service-workbench';
          link.textContent=route.title+' →';
          guide.append(route.input+' · ',link);
        }
      }
      list.replaceChildren(items);
      $('factor-matches').textContent=t('Показано','Показано','Showing')+' '+matches.length+' / '+ids.length;
    };
    const reset=()=>{
      request?.abort();request=null;results=null;state.disabled=true;state.value='all';
      open.hidden=true;open.removeAttribute('href');list.replaceChildren();
      $('factor-page-name').textContent=$('selected-url')?.textContent||'';
      $('factor-run').href=Number(selected.value)>0?'#check-page':'#page-intake';
      note.textContent=t('Выберите страницу для проверки.','Виберіть сторінку для перевірки.','Choose a page to check.');
      if(index.open)draw();
    };
    const load=async()=>{
      reset();
      const id=selected.value,url=$('factor-page-name').textContent;
      if(!index.open||!/^[1-9][0-9]*$/.test(id))return;
      const current=request=new AbortController();
      const params=new URLSearchParams({project_id:root.dataset.project,url_id:id});
      const get=async()=>{
        const response=await fetch('/aivisiory/page-check-history?'+params,{signal:current.signal,credentials:'same-origin',cache:'no-store'});
        if(!response.ok)throw Error();
        return response.json();
      };
      note.textContent=t('Загружаем последнюю проверку…','Завантажуємо останню перевірку…','Loading the latest check…');
      try{
        const {history}=await get();
        if(current!==request)return;
        if(!Array.isArray(history))throw Error();
        if(!history.length){
          note.textContent=t('Для этого URL ещё нет сохранённой проверки. Показаны все факторы без оценок.',
            'Для цієї сторінки ще немає збереженої перевірки. Показано всі фактори без оцінок.',
            'No saved check for this URL. All factors are listed without scores.');
          return;
        }
        const check=String(history[0].id);
        if(!/^[1-9][0-9]*$/.test(check))throw Error();
        params.set('check_id',check);
        const data=await get();
        if(current!==request)return;
        if(String(data.id)!==check||data.report?.url!==url)throw Error();
        const factors=data.report.canonical_factor_report?.factors;
        if(!factors||Object.keys(factors).length!==ids.length||
          !ids.every(key=>factors[key]?.factor_id===key&&Object.hasOwn(rank,factors[key].status)))throw Error();
        results=factors;state.disabled=false;
        params.set('lang',lang);
        open.href='/aivisiory/seo-action-workspace?'+params+'#factor-catalog';open.hidden=false;
        note.textContent=[data.checked_at,...Object.keys(rank).map(k=>labels[k]+' '+ids.filter(key=>results[key].status===k).length)].join(' · ');
        draw();
      }catch{
        if(current!==request)return;
        reset();
        note.textContent=t('Результаты недоступны. Список показан без оценок.','Результати недоступні. Список показано без оцінок.',
          'Results unavailable. The catalog is shown without scores.');
      }
    };
    index.querySelector('.factor-tools').hidden=false;
    lookup.addEventListener('input',draw);state.addEventListener('change',draw);
    selected.addEventListener('change',load);
    index.addEventListener('toggle',load);
    document.addEventListener('aiv:page-check-saved',()=>{if(index.open)load();});
    if(location.hash==='#page-factor-index')index.open=true;
  }
  const search=$('service-search');
  if(search){
    for(const link of $('seo-menu').querySelectorAll('a[data-demo]')){
      const href=link.getAttribute('href');
      if(!href.includes('&view='))link.setAttribute('href',href+'&view=site');
      const tag=link.querySelector('small');
      if(tag) tag.textContent=t('Проект','Проєкт','Project');
    }
    search.parentElement.hidden=false;
    const groups=[...$('seo-menu').querySelectorAll('.seo-groups > div')];
    const normalize=value=>value.toLowerCase().replace(/[_-]+/g,' ').trim();
    const steps=$('menu-steps'),kind=$('menu-kind');
    let tier='0';
    const filter=()=>{
      const words=normalize(search.value).split(/\s+/);
      let count=0;
      for(const group of groups){
        const title=group.querySelector('h3').textContent;
        let visible=0;
        for(const link of group.querySelectorAll('a')){
          const extra=link.dataset.demo==='50'?'keywords семантика ключевые слова ключові слова':
            link.dataset.demo==='73'?'geo ai overview чатгпт chatgpt':'';
          const text=normalize([title,link.textContent,link.dataset.service,link.dataset.demo,extra].join(' '));
          link.hidden=(tier!=='0'&&group.dataset.groupTier!==tier)
            ||(kind&&kind.value!=='all'&&kind.value!==link.dataset.kind)
            ||!words.every(word=>text.includes(word));
          if(!link.hidden)visible++;
        }
        group.hidden=!visible;
        count+=visible;
      }
      $('service-count').textContent=count?t('Найдено','Знайдено','Found')+' · '+count:
        t('Нет совпадений. Сократите запрос.','Немає збігів. Скоротіть запит.','No matches. Try a shorter search.');
    };
    const choose=value=>{
      tier=value;
      for(const b of steps.querySelectorAll('button'))b.setAttribute('aria-pressed',String(b.dataset.tier===tier));
      filter();
    };
    if(steps&&kind){
      steps.hidden=false;kind.parentElement.hidden=false;
      kind.addEventListener('change',filter);
      for(const b of steps.querySelectorAll('button'))b.addEventListener('click',()=>choose(b.dataset.tier));
    }
    search.addEventListener('input',filter);
    search.addEventListener('keydown',event=>{
      if(event.key==='Escape'){event.preventDefault();search.value='';if(kind&&steps){kind.value='all';choose('0');}else filter();}
    });
    filter();
  }
  // The selector is a GET form. Until submit the server context still belongs to the loaded project.
  const selector=$('project-selector');
  const main=root.closest('main');
  if(main && selector?.form && selector.closest('main')===main){
    const form=selector.form;
    const notice=document.createElement('p');
    notice.id='project-switch-status';
    notice.setAttribute('role','status');
    const cancel=document.createElement('button');
    cancel.id='project-switch-cancel';
    cancel.type='button';
    cancel.textContent=t('Вернуться к ','Повернутися до ','Return to ')+root.dataset.host;
    form.after(notice,cancel);
    const syncProject=()=>{
      const pending=selector.value!==root.dataset.project;
      main.toggleAttribute('data-project-pending',pending);
      cancel.hidden=!pending;
      const target=selector.selectedOptions[0]?.textContent||'';
      const message=pending?t(
        'Чтобы открыть '+target+', подтвердите выбор. До перехода можно вернуться к текущему проекту без потери черновика.',
        'Щоб відкрити '+target+', підтвердьте вибір. До переходу можна повернутися до поточного проєкту без втрати чернетки.',
        'Confirm to open '+target+'. You can return to the current project before switching without losing your draft.'):'';
      if(notice.textContent!==message)notice.textContent=message;
    };
    cancel.addEventListener('click',()=>{
      selector.value=root.dataset.project;
      syncProject();
      selector.focus();
    });
    form.addEventListener('submit',event=>{
      if(navigator.onLine!==false)return;
      event.preventDefault();
      syncProject();
      notice.textContent=t(
        'Нет сети. Проект не изменён. Повторите выбор после восстановления связи.',
        'Немає мережі. Проєкт не змінено. Повторіть вибір після відновлення зв’язку.',
        'Offline. The project has not changed. Try again when you reconnect.'
      );
    });
    window.addEventListener('online',syncProject);
    selector.addEventListener('change',syncProject);
    selector.addEventListener('input',syncProject);
    window.addEventListener('pageshow',syncProject);
    syncProject();
  }
  const content=$('audit-content');
  const sample={
    demo:true,domain:root.dataset.host,project:root.dataset.project,date:'2026-11-28',
    market:'Google · Seattle · mobile',days:28,
    da:[24,24,25,25,26,26,27,28,27,28,29,29,30],spam:2,propensity:.07,domains:1469,links:200701,
    impressions:312000,clicks:12480,sessions:15260,keyEvents:214,convertedSessions:168,
    top3:68,top10:212,top20:387,top100:712,tracked:846,average:17.8,overviews:128,inOverview:23,
    indexed:803,submitted:846,broken:7,lcp:3.1,inp:185,cls:.08,referrals:138,
    geo:{ChatGPT:[40,16,9],Gemini:[40,13,7],Perplexity:[40,21,15]}
  };
  const allowed=[...Object.keys(sample),'conversions'];
  // Match AttributedCount for GA4 metric values and older audit exports.
  function attributed(value){
    if(value==null)return null;
    if(typeof value==='string'){
      if(!/^(0|[1-9]\d{0,15})(?:\.\d{1,20})?$/.test(value))throw Error();
      const [whole,fraction='']=value.split('.');
      const fixed=whole+'.'+fraction.replace(/0+$/,'').padEnd(6,'0');
      value=Number(value);
      if(value.toFixed(6)!==fixed)throw Error();
    }
    if(!Number.isFinite(value)||value<0||value>1e12||Number(value.toFixed(6))!==value)throw Error();
    return value;
  }
  const decimal=['spam','propensity','lcp','cls','average'];
  const bounded=(v,max=1e12)=>Number.isSafeInteger(v)&&v>=0&&v<=max;
  function validate(d){
    if(!d||d.project!==sample.project||d.domain!==sample.domain||typeof d.demo!=='boolean'
      ||Object.keys(d).some(k=>!allowed.includes(k))||!bounded(d.days,366)||!d.days
      ||typeof d.date!=='string'||!/^\d{4}-\d\d-\d\d$/.test(d.date)||new Date(d.date).toISOString().slice(0,10)!==d.date
      ||typeof d.market!=='string'||!d.market.trim()||d.market.length>100||/[\x00-\x1f\x7f]/.test(d.market))throw Error();
    const events=attributed(d.keyEvents),legacy=attributed(d.conversions);
    if(events!=null&&legacy!=null&&events!==legacy)throw Error();
    for(const [k,v] of Object.entries(d)){
      if(v===null||['project','domain','demo','date','market','days','conversions','keyEvents'].includes(k))continue;
      if(k==='da'){
        if(!Array.isArray(v)||v.length!==13||!v.every(x=>x===null||bounded(x,100)))throw Error();
      }else if(k==='geo'){
        if(typeof v!=='object'||Array.isArray(v)||Object.keys(v).length>12)throw Error();
        for(const [name,row] of Object.entries(v)){
          if(!name.trim()||!/^[\p{L}\d ._-]{1,40}$/u.test(name)||!Array.isArray(row)||row.length!==3||
            !row.every(x=>bounded(x))||row[1]>row[0]||row[2]>row[0])throw Error();
        }
      }else if(decimal.includes(k)){
        if(!Number.isFinite(v)||(k==='average'&&v<1)||v<0||v>(['spam','propensity'].includes(k)?100:1e6))throw Error();
      }else if(!bounded(v))throw Error();
    }
    for(const keys of [['clicks','impressions'],['top3','top10','top20','top100','tracked'],['inOverview','overviews','tracked'],['domains','links'],['indexed','submitted'],['referrals','sessions'],['convertedSessions','sessions']]){
      const values=keys.map(k=>d[k]).filter(v=>v!=null);
      if(values.some((v,i)=>i&&values[i-1]>v))throw Error();
    }
    return events??legacy;
  }
  const fmt=new Intl.NumberFormat(lang,{maximumFractionDigits:2,useGrouping:true});
  const measured=new Intl.NumberFormat(lang,{maximumSignificantDigits:17,useGrouping:true});
  const n=(x,unit='')=>x==null?'—':measured.format(x)+unit;
  function pct(a,b){
    if(a==null||!b)return '—';
    const value=100*a/b;
    if(value>0&&value<0.01)return '<'+fmt.format(0.01)+'%';
    if(value>99.99&&value<100)return '>'+fmt.format(99.99)+'%';
    return fmt.format(value)+'%';
  }
  function add(parent,tag,text){
    const el=document.createElement(tag);
    if(text!=null)el.textContent=text;
    parent.append(el);
    return el;
  }
  function cards(title,fields){
    add(content,'h3',title);
    const dl=add(content,'dl');
    for(const [label,value] of fields){
      const item=add(dl,'div');
      add(item,'dt',label);add(item,'dd',value);
    }
  }
  function show(d){
    const events=validate(d);
    content.replaceChildren();
    $('audit-error').textContent='';
    const source=d.demo?'DEMO':t('Импорт JSON','Імпорт JSON','JSON import');
    $('audit-source').textContent=source+' · '+d.date+' · '+n(d.days,t(' дн.',' дн.',' days'));
    const da=d.da?.[12],base=d.da?.[0],diff=da!=null&&base!=null?da-base:null;
    const change=diff==null?'—':(diff>0?'+':'')+n(diff)+(base?' ('+(diff>0?'+':'')+pct(diff,base)+')':'');
    cards(t('Домен и ссылки','Домен і посилання','Domain & links'),[
      ['Domain Authority',n(da,'/100')],[t('DA за 12 месяцев','DA за 12 місяців','12-month DA trend'),change],
      ['Spam Score',n(d.spam,'%')],['Link propensity',n(d.propensity,'%')],
      [t('Ссылающиеся домены','Домени-донори','Referring domains'),n(d.domains)],[t('Обратные ссылки','Зворотні посилання','Total backlinks'),n(d.links)]
    ]);
    if(d.da){
      const bars=add(content,'div');
      bars.className='audit-bars';
      bars.setAttribute('aria-hidden','true');
      const months=add(content,'details');
      months.id='audit-months';
      add(months,'summary',t('DA по месяцам','DA за місяцями','DA by month'));
      const dates=add(months,'ol');
      const axis=add(content,'div');
      axis.className='audit-axis';
      axis.setAttribute('aria-hidden','true');
      const start=new Date(d.date);
      d.da.forEach((v,i)=>{
        const month=new Date(Date.UTC(start.getUTCFullYear(),start.getUTCMonth()-12+i,1)).toISOString().slice(0,7);
        if(i%6===0) add(axis,'span',month);
        const el=add(bars,'span',n(v));
        el.title=month+' · DA '+n(v);
        add(dates,'li',el.title);
        const bar=add(el,'i');
        bar.style.height=(v==null?0:v*.58)+'px';
      });
    }
    const measures=(title,fields)=>{
      cards(title,fields);
      content.lastElementChild.dataset.rates='true';
    };
    cards('Google Search Console · GA4',[
      [t('Показы','Покази','Impressions'),n(d.impressions)],[t('Клики','Кліки','Clicks'),n(d.clicks)],
      ['CTR',pct(d.clicks,d.impressions)],[t('Сеансы','Сеанси','Sessions'),n(d.sessions)],
      [t('Ключевые события','Ключові події','Key events'),n(events)],
      [t('Сеансы с ключевым событием','Сеанси з ключовою подією','Sessions with a key event'),n(d.convertedSessions)],
      [t('Доля сеансов с событием','Частка сеансів з подією','Session key event rate'),pct(d.convertedSessions,d.sessions)]
    ]);
    cards('SERP · '+d.market,[
      [t('Запросы','Запити','Queries'),n(d.tracked)],...['3','10','20','100'].map(k=>['TOP '+k,n(d['top'+k])]),
      [t('Ср. позиция','Сер. позиція','Avg. position'),n(d.average)]
    ]);
    measures(t('Доля отслеживаемых запросов','Частка відстежуваних запитів','Share of tracked queries'),
      ['3','10','20','100'].map(k=>['TOP '+k,pct(d['top'+k],d.tracked)]));
    const geo=Object.entries(d.geo||{});
    const total=i=>geo.length?geo.reduce((sum,[,v])=>sum+v[i],0):null;
    cards('GEO · '+t('Видимость в ИИ','Видимість у ШІ','AI visibility'),[
      [t('Ответы','Відповіді','Answers'),n(total(0))],[t('С упоминанием','Зі згадкою','With mentions'),n(total(1))],
      [t('Доля упоминаний','Частка згадок','Mention rate'),pct(total(1),total(0))],
      [t('С цитатой','З цитатою','With citation'),n(total(2))],
      ['GA4 · AI referral',n(d.referrals)],['AI Overviews',n(d.overviews)],
      [t('С вашим URL','З вашим URL','With your URL'),n(d.inOverview)]
    ]);
    measures(t('Охват в ИИ','Охоплення в ШІ','AI coverage'),[
      [t('Доля ответов с цитатой','Частка відповідей із цитатою','Answers with citations'),pct(total(2),total(0))],
      [t('Обзоры ИИ среди запросов','Огляди ШІ серед запитів','Queries with AI Overviews'),pct(d.overviews,d.tracked)],
      [t('Ваш URL в обзорах ИИ','Ваш URL в оглядах ШІ','AI Overviews citing your URL'),pct(d.inOverview,d.overviews)],
      [t('Сеансы из ИИ в GA4','Сеанси з ШІ в GA4','Share of GA4 sessions from AI'),pct(d.referrals,d.sessions)]
    ]);
    if(geo.length)cards(t('Упоминания / ответы · цитаты','Згадки / відповіді · цитати','Mentions / answers · citations'),
      geo.map(([name,[count,mentions,quotes]])=>[name,mentions+' / '+count+' · '+quotes]));
    if(geo.length)measures(t('Доля упоминаний и цитат по моделям','Частка згадок і цитат за моделями','Mention and citation rates by model'),
      geo.flatMap(([name,[count,mentions,quotes]])=>[
        [name+' · '+t('упоминания','згадки','mentions'),pct(mentions,count)],
        [name+' · '+t('цитаты','цитати','citations'),pct(quotes,count)]
      ]));
    cards(t('Технический аудит','Технічний аудит','Technical audit'),[
      [t('В индексе из отправленных','В індексі з надісланих','Indexed / submitted'),n(d.indexed)+' / '+n(d.submitted)],
      [t('Доля в индексе','Частка в індексі','Index coverage'),pct(d.indexed,d.submitted)],
      ['HTTP 404 / 410',n(d.broken)],['LCP',n(d.lcp,' s')],['INP',n(d.inp,' ms')],['CLS',n(d.cls)]
    ]);
    const about=add(content,'details');
    add(about,'summary',t('Что это такое и что это даст','Що це і що це дасть','What this means and why it matters'));
    add(about,'p',t(
      'GA4 может распределить вклад в событие между источниками. Поэтому число ключевых событий бывает дробным. В доле сеансов каждый визит с событием учитывается один раз.',
      'GA4 може розподілити внесок у подію між джерелами. Тому кількість ключових подій буває дробовою. У частці сеансів кожен візит з подією враховується один раз.',
      'GA4 can split credit for an event across sources, so key event counts can be fractional. The session rate counts each session with an event once.'));
    add(about,'p',t('DA сравнивает ссылочный авторитет доменов. Изменение в пунктах считается за 12 месяцев, в процентах — относительно ненулевой начальной оценки. Это не фактор Google. Spam Score и Link propensity — сигналы источника, а не основания для удаления ссылок.',
      'DA порівнює авторитет доменів. Зміна в пунктах обчислюється за 12 місяців, у відсотках — від ненульової початкової оцінки. Це не фактор Google. Spam Score і Link propensity не є підставою для видалення посилань.',
      'DA compares domain strength. The 12-month change is shown in points and relative to a nonzero starting score. It is not a Google ranking factor. Spam Score and Link propensity alone do not justify removing links.'));
    add(about,'p',t('SERP показывает охват отслеживаемых запросов. ТОП-10 включает ТОП-3. GEO показывает долю ответов с брендом в выборке. Сравнивайте одинаковые запросы и модели. Цитата и переход на сайт — разные события.',
      'SERP показує охоплення запитів. ТОП-10 включає ТОП-3. GEO — частка відповідей із брендом у вибірці. Порівнюйте однакові запити й моделі. Цитата і перехід різняться.',
      'SERP measures tracked search coverage. Top 10 includes top 3. GEO measures brand mentions in sampled answers. Compare the same prompts and models. Citations and visits are distinct.'));
    add(about,'p',t(
      'Доли по моделям считаются от числа ответов каждой модели. Общие доли учитывают все ответы вместе. Доля вашего URL в обзорах ИИ считается только среди запросов с обзором. Прочерк означает, что данных недостаточно или знаменатель равен нулю.',
      'Частки за моделями обчислюються від кількості відповідей кожної моделі. Загальні частки враховують усі відповіді разом. Частка вашого URL в оглядах ШІ рахується лише серед запитів з оглядом. Риска означає брак даних або нульовий знаменник.',
      'Each model uses its own answer count. Overall rates pool all answers. URL coverage uses only queries with an AI Overview. A dash means missing data or a zero denominator.'));
    const issues=[];
    const issue=(key,title,action,hypothesis,benefit,verify)=>{
      issues.push({key,title,lines:[
        [t('Объект','Об’єкт','Scope'),[d.domain,d.market,source,d.date].join(' · ')],
        [t('Гипотеза','Гіпотеза','Hypothesis'),hypothesis],
        [t('Что сделать','Що зробити','Action'),action],
        [t('Ожидаемая польза','Очікувана користь','Expected benefit'),benefit],
        [t('Проверка','Перевірка','Verification'),verify]
      ]});
    };
    if(d.broken>0)issue('HTTP','P1 · HTTP 404/410 × '+n(d.broken),
      t('Найдите ссылки на эти адреса. Исправьте опечатки и обновите ссылки. Если страница переехала, проверьте 301 на её новый адрес. Для удалённых страниц без замены оставьте 404 или 410.',
        'Знайдіть посилання на ці адреси. Виправте помилки й оновіть посилання. Якщо сторінка переїхала, перевірте 301 на нову адресу. Для видалених сторінок без заміни залиште 404 або 410.',
        'Locate links to these URLs and correct typos. For moved pages, check the 301 to the new URL. Keep 404 or 410 for deleted pages with no replacement.'),
      t('Внутренние ссылки могут вести на старые адреса. Сводка не содержит списка URL.',
        'Внутрішні посилання можуть вести на старі адреси. Зведення не містить списку URL.',
        'Internal links may point to old addresses. The summary has no URL list.'),
      t('Посетители смогут пройти по ссылкам до нужной страницы.',
        'Відвідувачі зможуть перейти за посиланнями до потрібної сторінки.',
        'Visitors can follow links to the intended page.'),
      t('Повторите обход тех же страниц. Проверьте конечный статус 200 для исправленных ссылок и отсутствие цепочек перенаправлений.',
        'Повторіть обхід тих самих сторінок. Перевірте кінцевий статус 200 для виправлених посилань і відсутність ланцюжків перенаправлень.',
        'Crawl the same pages again. Confirm that corrected links end at HTTP 200 without redirect chains.'));
    const performance=[
      ['LCP',d.lcp,2.5,' s',
        t('Найдите элемент LCP в профиле загрузки. Если это изображение, сожмите его и отключите отложенную загрузку для него.',
          'Знайдіть елемент LCP у профілі завантаження. Якщо це зображення, стисніть його й вимкніть для нього відкладене завантаження.',
          'Identify the LCP element in the loading trace. If it is an image, compress it and disable lazy loading for that image.'),
        t('Основной элемент может поздно начинать загрузку.','Основний елемент може пізно починати завантаження.','The main element may start loading late.'),
        t('Основное содержимое появится раньше.','Основний вміст з’явиться раніше.','Main content can appear sooner.')],
      ['INP',d.inp,200,' ms',
        t('Запишите медленное взаимодействие. Разделите длинный обработчик на короткие задачи, отложите второстепенную работу.',
          'Запишіть повільну взаємодію. Розділіть довгий обробник на короткі завдання, відкладіть другорядну роботу.',
          'Trace a slow interaction. Split long handlers into short tasks and defer nonessential work.'),
        t('JavaScript может блокировать обработку ввода.','JavaScript може блокувати обробку введення.','JavaScript may block input handling.'),
        t('Страница быстрее отреагирует на действия пользователя.','Сторінка швидше реагуватиме на дії користувача.','The page can respond faster to input.')],
      ['CLS',d.cls,.1,'',
        t('Найдите смещающиеся блоки и зарезервируйте место под изображения и баннеры.',
          'Знайдіть блоки, що зміщуються, і зарезервуйте місце під зображення та банери.',
          'Locate shifting elements and reserve space for images and banners.'),
        t('Поздно загруженные элементы могут сдвигать текст.','Елементи, що завантажуються пізніше, можуть зсувати текст.','Late-loading elements may shift text.'),
        t('Текст и кнопки останутся на месте при загрузке.','Текст і кнопки залишаться на місці під час завантаження.','Text and buttons can stay in place as the page loads.')]
    ];
    for(const [key,value,limit,unit,action,hypothesis,benefit] of performance){
      if(value==null||value<=limit)continue;
      const target=key+' ≤ '+n(limit,unit);
      issue(key,'P2 · '+key+' '+n(value)+' → ≤ '+n(limit,unit),action,hypothesis,benefit,
        t('Повторите замер на том же устройстве и в тех же условиях. Цель — ',
          'Повторіть вимірювання на тому самому пристрої за тих самих умов. Ціль — ',
          'Measure again on the same device under the same conditions. Target ')+target+'.');
    }
    const followUp=[
      [t('Перед изменениями','Перед змінами','Before changing anything'),
        t('Сохраните исходную версию и согласуйте изменения. Сначала проверьте их на стенде. Если стало хуже, верните сохранённую версию.',
          'Збережіть початкову версію та погодьте зміни. Спочатку перевірте їх на стенді. У разі погіршення відновіть збережену версію.',
          'Save the original version and obtain approval. Test in staging first. Restore the saved version if results get worse.')],
      [t('Повторная проверка','Повторна перевірка','Recheck'),
        t('Ещё не выполнена. После проверки укажите дату и источник нового замера.',
          'Ще не виконана. Після перевірки вкажіть дату та джерело нового вимірювання.',
          'Not performed yet. Record the date and source of the new measurement after testing.')]
    ];
    const checks=[['HTTP 404/410',d.broken],['LCP',d.lcp],['INP',d.inp],['CLS',d.cls]];
    const missing=checks.filter(([,value])=>value==null).map(([name])=>name);
    const coverage=t('Проверки HTTP и скорости','Перевірки HTTP і швидкості','HTTP and speed checks')
      +' · '+(checks.length-missing.length)+'/'+checks.length;
    const verdict=missing.length===checks.length
      ?t('Нет данных для проверки.','Немає даних для перевірки.','No measurements available.')
      :issues.length?t('Обнаружено проблем','Виявлено проблем','Issues found')+' · '+issues.length
      :t('В доступных измерениях проблем не выявлено.','У доступних вимірюваннях проблем не виявлено.','No issues in available measurements.');
    const summary=coverage+' · '+verdict+(missing.length?' '+t('Нет данных по','Немає даних щодо','Missing')+' '+missing.join(', '):'');
    const overview=document.createElement('div');
    overview.className='audit-overview';
    overview.dataset.state=issues.length?'attention':missing.length?'partial':'checked';
    add(overview,'p',summary).id='audit-coverage';
    content.prepend(overview);
    if(issues.length){
      const jump=add(overview,'button',t('К исправлениям','До виправлень','Review fixes')+' ↓');
      jump.type='button';
      jump.className='secondary';
      jump.onclick=()=>{
        const first=content.querySelector('details[data-issue]');
        first.open=true;
        first.querySelector('summary').focus({preventScroll:true});
        first.scrollIntoView({block:'start'});
      };
      add(content,'h3',t('Как исправить','Як виправити','How to fix'));
      for(const {key,title,lines} of issues){
        const group=add(content,'details');
        group.dataset.issue=key;
        add(add(group,'summary'),'strong',title);
        for(const [label,text] of lines)add(group,'p',label+' · '+text);
      }
      for(const [label,text] of followUp)add(content,'p',label+' · '+text);
    }
    const rows=[
      [d.demo?'DEMO':'JSON',root.dataset.project,root.dataset.host],
      [source,d.date,n(d.days,t(' дн.',' дн.',' days'))],
      [t('Раздел','Розділ','Section'),t('Показатель','Показник','Metric'),t('Значение','Значення','Value')]
    ];
    for(const list of content.querySelectorAll('dl')){
      for(const field of list.children){
        rows.push([list.previousElementSibling.textContent,field.querySelector('dt').textContent,field.querySelector('dd').textContent]);
      }
    }
    rows.push([t('Технический аудит','Технічний аудит','Technical audit'),'HTTP · LCP · INP · CLS',summary]);
    for(const month of content.querySelectorAll('.audit-bars span')){
      rows.push(['Domain Authority',month.title.slice(0,7),month.textContent]);
    }
    for(const note of about.querySelectorAll('p'))rows.push([about.querySelector('summary').textContent,'',note.textContent]);
    for(const {title,lines} of issues){
      for(const [label,text] of lines)rows.push([label,title,text]);
    }
    if(issues.length)for(const [label,text] of followUp)rows.push([label,d.domain,text]);
    const button=$('audit-csv');
    button.onclick=()=>window.downloadReportCsv('audit-'+root.dataset.project+'-'+(d.demo?'demo':'json'),rows,3);
    button.disabled=false;
  }
  let revision=0;
  let timer;
  function stopRead(){
    revision++;
    clearTimeout(timer);
    content.setAttribute('aria-busy','false');
  }
  const input=$('audit-file');
  input.addEventListener('change',async()=>{
    const file=input.files[0];
    if(!file)return;
    input.value='';
    stopRead();
    const rev=revision;
    content.setAttribute('aria-busy','true');
    content.replaceChildren();
    $('audit-error').textContent='';
    $('audit-source').textContent=t('Читаем файл…','Читаємо файл…','Reading file…');
    $('audit-csv').disabled=true;
    $('audit-csv').onclick=null;
    try{
      if(file.size>65536)throw Error();
      timer=setTimeout(()=>{
        if(rev!==revision)return;
        stopRead();
        $('audit-source').textContent='—';
        $('audit-error').textContent=t('Не удалось прочитать файл за 15 секунд. Выберите его ещё раз.',
          'Не вдалося прочитати файл за 15 секунд. Виберіть його ще раз.',
          'Could not read the file within 15 seconds. Select it again.');
      },15000);
      const text=await file.text();
      if(rev!==revision)return;
      const data=JSON.parse(text);
      show(data);
    }catch{
      if(rev!==revision)return;
      content.replaceChildren();
      $('audit-source').textContent='—';
      $('audit-error').textContent=t('Проверьте проект, домен, дату и значения в JSON.','Перевірте проєкт, домен, дату та значення JSON.','Check project, domain, date and JSON values.');
    }finally{
      if(rev===revision)stopRead();
    }
  });
  $('audit-reset').onclick=()=>{stopRead();input.value='';show(sample);};
  $('audit-example').onclick=()=>{
    const link=document.createElement('a');
    link.href=URL.createObjectURL(new Blob([JSON.stringify(sample,null,2)],{type:'application/json'}));
    link.download='project-audit-demo.json';
    link.click();
    setTimeout(()=>URL.revokeObjectURL(link.href),1000);
  };
  show(sample);
})();

(() => {
  const jump=document.getElementById('project-jump');
  if(!jump)return;
  jump.addEventListener('keydown',event=>{
    if(event.key==='Escape'){jump.open=false;jump.querySelector('summary').focus();}
  });
  jump.addEventListener('click',event=>{
    const link=event.target.closest('a');
    if(!link||event.metaKey||event.ctrlKey||event.shiftKey||event.altKey)return;
    const panel=document.getElementById(link.hash.slice(1));
    if(!panel)return;
    jump.open=false;
    const details=panel.querySelector(':scope > details');
    if(details)details.open=true;
    if(!panel.hasAttribute('tabindex'))panel.tabIndex=-1;
    panel.focus({preventScroll:true});
  });
  document.addEventListener('click',event=>{
    if(jump.open&&!jump.contains(event.target))jump.open=false;
  });
  const report=document.getElementById('report-content');
  if(!report)return;
  const lang=document.documentElement.lang;
  function priorityPicker(){
    const section=report.querySelector('.diagnostics');
    if(!section||section.querySelector('.priority-picker'))return;
    const issues=[...section.querySelectorAll(':scope > details.recommendation')];
    const priorities=issues.map(el=>el.querySelector('summary').textContent.split(' · ')[0].trim());
    const choices=[...new Set(priorities)].sort();
    if(choices.length<2)return;
    const label=document.createElement('label');
    label.className='priority-picker';
    label.textContent={ru:'Приоритет исправления',uk:'Пріоритет виправлення',en:'Fix priority'}[lang];
    const select=document.createElement('select');
    select.add(new Option(({ru:'Все',uk:'Усі',en:'All'}[lang])+' ('+issues.length+')',''));
    for(const key of choices)select.add(new Option(key+' ('+priorities.filter(x=>x===key).length+')',key));
    label.append(select);
    issues[0].before(label);
    select.addEventListener('change',()=>{
      issues.forEach((el,i)=>{el.hidden=!!select.value&&priorities[i]!==select.value;});
    });
  }
  priorityPicker();
  new MutationObserver(priorityPicker).observe(report,{childList:true});
})();
