/* Synthetic sample only. Never merge these values into project records or exports. */
window.showCabinetDemo=({main,rail,icon,trend,ring,distribution,node,link})=>{
  const symbol=key=>icon(key).outerHTML;
  const action=(label,href,cls='')=>`<a class="${cls}" href="#${href}">${label}</a>`;
  const card=(title,body,id='')=>`<section class="v-card" ${id?'id="'+id+'"':''}><h2>${title}</h2>${body}</section>`;
  const badge=(text,level='ok')=>`<span class="tag ${level}">${text}</span>`;
  const progress=(label,n)=>`<progress value="${n}" max="100" aria-label="${label}"></progress>`;
  const periods=['15 ноя','18 ноя','21 ноя','24 ноя','27 ноя','30 ноя','3 дек','6 дек','9 дек','12 дек','15 дек'];
  const series=[[66,71,75,76,80,79,82,82,85,85,85],[63,66,70,71,75,74,75,77,80,81,82]];
  const esc=value=>node('span','',String(value)).innerHTML.replaceAll('"','&quot;');
  const reports=window.cabinetSamples;
  const defaults={active:0,name:'Mahdi',balance:2740,payments:[],sites:['sever.coffee','roast.example','kofe-shop.example'].map(host=>({host}))};
  const storageKey='aivisiory.workspace.demo.v1';
  let state=defaults;
  try{state=JSON.parse(localStorage.getItem(storageKey))||defaults;}catch{}
  let site,host,index,seo,geo,total,score,urls,selected,done,section;
  function save(){
    try{localStorage.setItem(storageKey,JSON.stringify(state));}
    catch{main.append(node('p','note','Хранилище браузера недоступно. Изменения сохранятся до закрытия страницы.'));}
  }
  const money=()=>'$'+(state.balance/100).toFixed(2);
  function selectProject(){
    index=state.active;
    site=state.sites[index];
    host=esc(site.host);
    site.added??=[];
    site.done??=index===0?[2,3]:[];
    site.sources??=[];
    done=site.done;
    urls=[...site.added,'/','/catalog','/coffee/ethiopia','/guides/grind','/delivery','/coffee/brazil','/contacts','/blog','/wholesale','/coffee/decaf','/equipment','/about'];
    total=urls.length;
    selected=urls.includes(site.selected)?site.selected:'/';
    seo=85-index*7%23;geo=82-index*11%28;
    score=seo+2-urls.indexOf(selected)%8;
    series[0]=[66,71,75,76,80,79,82,82,85,85,85].map(n=>Math.max(60,n+seo-85));
    series[1]=[63,66,70,71,75,74,75,77,80,81,82].map(n=>Math.max(60,n+geo-82));
  }
  const issues=['Отсутствует Schema.org (Organization)','Низкая скорость загрузки (LCP: 3.8 сек)','Дублирующиеся мета-описания (3 страницы)','Недостаточно внутренних ссылок (4 страницы)'];
  const tasks=['Добавьте структурированные данные Schema.org (Organization, WebSite, SoftwareApplication)','Улучшите мета-описание с конкретным призывом к действию','Оптимизируйте изображения (WebP, alt-текст, размер)','Добавьте раздел FAQ с ключевыми вопросами','Усильте внутреннюю перелинковку со связанными инструментами'];
  const more=action('Смотреть все →','advice','more');
  const avatar=letter=>`<div class="user">${action(symbol('bell')+'<span class="sr-only">Уведомления</span>','alerts')}${action('<span>'+letter+'</span>','profile')}</div>`;
  function chart(){
    const result=trend(series,['SEO-оценка','AI-видимость'],periods,60,100);
    result.querySelector('h2').textContent='Динамика оптимизации сайта';
    result.id='trend';
    return result;
  }
  function spark(i){
    const shapes=['0,44 13,37 27,37 41,29 55,32 72,23 83,21 96,12 112,17 125,13 140,3','0,44 14,37 28,36 40,27 53,30 65,24 78,25 90,16 111,19 126,13 140,3','0,44 17,32 33,33 43,26 57,29 67,22 81,23 94,13 115,17 140,2'];
    const points=shapes[i%3];
    return `<svg class="spark" viewBox="0 0 140 46" aria-hidden="true"><defs><linearGradient id="c${i}" x2="0" y2="1"><stop stop-color="currentColor" stop-opacity=".32"/><stop offset="1" stop-color="currentColor" stop-opacity=".05"/></linearGradient></defs><polygon points="0,46 ${points} 140,46" fill="url(#c${i})"/><polyline points="${points}" fill="none" stroke="currentColor" stroke-width="1.8"/></svg>`;
  }
  function tiles(audit){
    const labels=audit?['SEO оценка','AI-видимость (GEO)','Техническое SEO','Контент']:['Страниц проанализировано','Общая SEO-оценка','AI-видимость (GEO)','Рекомендаций выполнено'];
    const values=audit?[score-2,geo,90,88]:[total,seo,geo,Math.round(done.length/tasks.length*100)+'%'];
    const changes=audit?['+7','+12','+5','+8']:['+'+(total-9),'+'+(seo-series[0][0]),'+'+(geo-series[1][0]),done.length*20+' п.п.'];
    return '<div class="tiles">'+values.map((n,i)=>`<section class="v-card tile"><b><i>${symbol(['trend','search','star','rank'][i])}</i>${labels[i]}</b><div><strong>${n}</strong>${audit||i===1||i===2?'<small>/100</small>':''}<em>↑ ${changes[i]}</em></div>${audit?progress(labels[i],n):spark(i)}</section>`).join('')+'</div>';
  }
  function dashboard(){
    const latest=pageRows(3);
    const problems=issues.map((label,i)=>action(`<i class="${i<2?'red':'amber'}">⚠</i><span>${label}</span>${badge(i<2?'Критичная':'Важная',i<2?'red':'amber')} ›`,'advice','row')).join('');
    const table=projectRows();
    const wallet=`<div class="money">${action('Пополнить','wallet','primary')}<strong>${money()}</strong><br>Доступно кредитов</div><p class="row">${symbol('wallet')}<span>Тариф: Pay-as-you-go</span>${action('Детали тарифа →','wallet')}</p><div class="expenses"><span>Потрачено<b>$12.60</b></span><span>Резерв<b>$0.00</b></span></div>`;
    main.innerHTML=`<header><div><h1>Добро пожаловать, ${esc(state.name)}! 👋</h1>Обзор проектов, результатов анализов и рекомендаций</div><span class="period">▣　 15 ноя — 15 дек</span>${avatar(esc(state.name[0]))}</header>${tiles(false)}<div class="v-pair"></div><div class="v-pair v-equal">${card('Последние анализы'+action('Смотреть все →','latest','more'),latest,'latest')}${card('Топ проблем, требующих внимания'+more,problems,'alerts')}</div><div class="v-pair bottom">${card('Ваши проекты ('+state.sites.length+')'+action('＋ Создать проект','new','primary'),' '+table,'projects')}${card('Баланс и тариф',wallet,'wallet')}</div>`;
    const dist=distribution('Распределение проблем (349 факторов)',['Критичные','Важные','Средние','Выполнено'],[24,56,73,196],['#df2025','#fc7600','#ffc000','#00b35a']);
    dist.querySelector('.v-ring b').append(node('small','','факторов'));
    main.querySelector('.v-pair').append(chart(),dist);
  }
  function audit(){
    const rows=(names,values)=>names.map((label,i)=>`<div class="bar"><span>${label}</span>${progress(label,values[i])}<b>${values[i]}%</b></div>`).join('');
    const results=['Страница хорошо оптимизирована для SEO','Высокая вероятность упоминаний в AI-ответах','Найдено 5 важных улучшений','Есть 3 возможности для быстрого роста'].map((v,i)=>`<div class="finding"><b>${['✓','✓','⚠','ⓘ'][i]}</b>${v}</div>`).join('')+'<div class="note"><b>AI-анализ:</b> страница релевантна запросам, но можно усилить экспертность и добавить структурированные данные.</div>';
    const grades=rows(['Видимость в Google','Видимость в AI (ChatGPT, Gemini и др.)','Техническая оптимизация','Контент и релевантность','Пользовательский опыт (UX)','Скорость (Core Web Vitals)'],[score-2,geo,90,88,91,78]);
    const priorities=tasks.map((v,i)=>`<details><summary>${badge(i<2?'Высокий':i<4?'Средний':'Низкий',i<2?'red':i<4?'amber':'sky')}<span>${v}</span> ›</summary><p>${['Опишите организацию и сайт в JSON-LD. Проверьте, что названия и адреса совпадают с видимым текстом.','Перепишите description для этой страницы, проверьте дубли и сравните CTR после обновления.','Задайте размеры изображений, сожмите их и добавьте описание смысловым иллюстрациям.','Используйте реальные вопросы клиентов. Отвечайте кратко и со ссылками на первоисточники.','Добавьте ссылки внутри текста и проверьте, что целевые страницы доступны.'][i]}</p></details>`).join('');
    const models=rows(['◉　ChatGPT','✦　Gemini','◇　Perplexity','✳　Claude','◈　Copilot'],[geo+3,geo-2,geo-4,geo,geo+1]);
    const cover=`<div class="v-cover"><small>${host}</small><b>Кофе свежей обжарки<br>с доставкой</b><small>Кофе в зернах</small></div>`;
    const hero=`<section class="v-card v-hero">${cover}<div><b class="url">https://${host}${esc(selected)}</b><h2>${host} — кофе свежей обжарки</h2><p>Арабика из Эфиопии и Бразилии, подбор помола и доставка. Обжариваем под заказ каждую неделю.</p><small>${badge('200 OK')}　 ◷　Анализ: ${esc(site.checked||'15 дек. 2026, 14:28')}　 ◴　Время: 1 мин 24 сек</small></div><div class="v-center"><b>Общая оценка страницы　ⓘ</b><div id="gauge"></div>${badge('Хорошо')}</div></section>`;
    const tabs=[['Обзор','audit'],['SEO-аудит','categories'],['AI / GEO аудит','geo'],['Технический анализ','technical'],['Контент','content'],['Факторы (349)','factors'],['Рекомендации (5)','advice']].map(([name,id])=>action(name,id)).join('');
    main.innerHTML=`
    <div class="title"><div><h1>Результаты аудита: SEO и AI (ИИ)</h1>Комплексный анализ страницы сайта с рекомендациями по улучшению видимости в Google и AI-поиске</div>${action('↻　Обновить анализ','refresh','outline')}<button id="print">⇩　Экспорт PDF</button></div>
    ${hero}<nav class="v-tabs">${tabs}</nav>${tiles(true)}
    <div class="v-pair audit-pair">${card('Ключевые выводы',results)}${card('Оценка по категориям'+action('Динамика →','trend','more'),grades,'categories')}</div>
    <div class="v-pair audit-pair">${card('Топ рекомендаций (5)',priorities,'advice')}${card('Видимость в AI-поиске　ⓘ','<div class="geo-grid"><div id="donut">Вероятность упоминания<br>в AI-ответах</div><div>'+models+'</div></div>','geo')}</div>`;
    main.querySelector('.v-tabs a').setAttribute('aria-current','page');
    main.querySelector('#print').onclick=()=>window.print();
    const gauge=ring([score,100-score],['#009c52','#b3eed2'],score);
    gauge.querySelector('b').append(node('small','','/100'));
    main.querySelector('#gauge').append(gauge);
    main.querySelector('#donut').prepend(ring([geo,100-geo],['#62c51a','#e4f2df'],geo+'%'));
  }

  const menu=[
    ['home','Панель управления','home'],['folder','Проекты','projects'],['search','Анализ страниц','pages'],
    ['trend','Мониторинг','trend'],['star','Рекомендации','advice'],['clock','История анализов','latest'],
    ['search','SEO-аудит','categories'],['star','AI Visibility (GEO)','geo'],['rank','Проверка позиций','44'],
    ['people','Конкуренты','47'],['doc','Анализ контента','content'],['compare','Обратные ссылки','60'],
    ['folder','Все инструменты','tools'],['settings','Интеграции','google'],
    ['wallet','Баланс и тариф','wallet'],['people','Профиль','profile'],['settings','Настройки','settings'],['help','Помощь','help']
  ];
  const extra={audit:'Аудит страницы',alerts:'Уведомления',new:'Создать проект',technical:'Технический анализ',factors:'Проверки',search:'Поиск',import:'Импорт страниц'};
  const names=new Map([...menu.map(([,name,id])=>[id,name]),...Object.entries(extra),...Object.entries(reports).map(([id,r])=>[id,r[0]])]);
  const brand=rail.querySelector('.cr-brand');
  brand.href='#home';
  function navigation(){
    rail.replaceChildren(brand);
    const box=node('div','project-switch');
    box.innerHTML=`<select aria-label="Текущий проект">${state.sites.map((s,i)=>`<option value="${i}" ${i===index?'selected':''}>${esc(s.host)}</option>`).join('')}</select><a href="#new" aria-label="Создать проект" title="Создать проект">+</a>`;
    box.querySelector('select').onchange=e=>{
      state.active=Number(e.target.value);save();go(section==='new'?'home':section);
      document.querySelector('.v-toggle[aria-expanded="true"]')?.click();
    };
    rail.append(box);
    menu.forEach(([key,label,id],i)=>{
      if(i===6)rail.append(node('div','cr-heading','Инструменты'));
      if(i===14)rail.append(node('div','cr-heading','Аккаунт'));
      const a=link(label+(id==='wallet'?' · '+money():''),'#'+id);
      a.prepend(icon(key));
      const parent={new:'projects',audit:'pages',technical:'pages',factors:'pages',import:'pages'}[section];
      if((parent||(!menu.some(m=>m[2]===section)&&reports[section]?'tools':section))===id)a.setAttribute('aria-current','page');
      rail.append(a);
    });
  }
  function projectRows(){
    return `<div class="scroll" tabindex="0"><table><thead><tr><th>Проект</th><th>Страниц</th><th>SEO</th><th>AI (GEO)</th><th>Действия</th></tr></thead><tbody>${state.sites.map((s,i)=>`<tr><td><b>${action(esc(s.host),'project/'+i)}</b></td><td>${12+(s.added?.length||0)}</td><td>${badge(85-i*7%23+'/100')}</td><td>${badge(82-i*11%28+'/100','purple')}</td><td>${action('Открыть →','project/'+i,'outline')}</td></tr>`).join('')}</tbody></table></div>`;
  }
  function pageRows(limit=urls.length){
    return urls.slice(0,limit).map((url,i)=>action(`<i>${symbol('doc')}</i><span><b>https://${host}${esc(url)}</b><br>SEO + AI аудит</span>${badge((seo+2-i%8)+'/100')}<small>${esc(site.dates?.[url]||(15-i%12)+' дек. 2026')}</small> →`,'page/'+i,'row')).join('');
  }
  function screen(description,body){
    main.innerHTML=`<header><div><h1>${esc(names.get(section))}</h1>${esc(description)}</div></header>${body}`;
  }
  function form(id,label,fields){
    return `<form class="demo-form" id="${id}">${fields}<button>${label}</button><output role="status"></output></form>`;
  }
  const domainForm=()=>form('create','Создать проект','<label>Домен или URL сайта<input name="domain" placeholder="example.com" required maxlength="253"></label>');
  function catalog(){
    return `<div class="catalog">${[...names].filter(([id])=>section==='search'||reports[id]).map(([id,label])=>action(`<i>${symbol(id>=73?'star':id>=60?'compare':'trend')}</i><span><b>${esc(label)}</b><small>${esc(reports[id]?.[1]||host)}</small></span>›`,id,'row')).join('')}</div>`;
  }
  function setupTable(head,rows){
    const box=node('section','v-card results');
    box.innerHTML=`<div class="tool-row"><input type="search" aria-label="Поиск в таблице" placeholder="Фильтр по строкам"><button>Скачать CSV</button></div><div class="scroll" tabindex="0"><table><thead><tr>${head.map((col,i)=>`<th><button class="sort" data-col="${i}">${esc(col)} ↕</button></th>`).join('')}</tr></thead><tbody></tbody></table></div><div class="tool-row"><span></span><button>Показать ещё</button></div>`;
    let limit=8,order=-1,dir=1,visible=[];
    const input=box.querySelector('input');
    const sort=node('select','mobile-sort');
    sort.setAttribute('aria-label','Сортировка таблицы');
    sort.add(new Option('Сортировать по…',''));
    head.forEach((label,i)=>sort.add(new Option(label,String(i))));
    const direction=node('button','mobile-sort','↑');
    direction.setAttribute('aria-label','Изменить направление сортировки');
    box.querySelector('.tool-row').append(sort,direction);
    sort.onchange=()=>{order=sort.value===''?-1:Number(sort.value);draw();};
    direction.onclick=()=>{dir*=-1;direction.textContent=dir===1?'↑':'↓';draw();};
    const more=box.querySelector('.tool-row:last-child button');
    const compare=new Intl.Collator('ru',{numeric:true});
    function draw(){
      visible=rows.filter(row=>row.join(' ').toLowerCase().includes(input.value.toLowerCase().trim()));
      if(order>=0)visible.sort((a,b)=>dir*compare.compare(a[order],b[order]));
      box.querySelector('tbody').innerHTML=visible.slice(0,limit).map(row=>'<tr>'+row.map((v,i)=>'<td data-label="'+esc(head[i])+'">'+esc(v||'—')+'</td>').join('')+'</tr>').join('');
      box.querySelector('span').textContent=`Показано ${Math.min(limit,visible.length)} из ${visible.length}`;
      more.hidden=limit>=visible.length;
    }
    input.oninput=()=>{limit=8;draw();};
    more.onclick=()=>{limit+=8;draw();};
    box.querySelectorAll('.sort').forEach((btn,i)=>btn.onclick=()=>{
      dir=order===i?-dir:1;order=i;sort.value=String(i);direction.textContent=dir===1?'↑':'↓';
      box.querySelectorAll('.sort').forEach((b,j)=>b.textContent=head[j]+(i!==j?' ↕':dir===1?' ↑':' ↓'));
      draw();
    });
    box.querySelector('button').onclick=()=>{
      const csv=[head,...visible].map(row=>row.map(x=>'"'+String(x).replace(/^[=+@-]/,"'$&").replaceAll('"','""')+'"').join(';')).join('\r\n');
      const a=link('',URL.createObjectURL(new Blob(['\uFEFF'+csv],{type:'text/csv'})));
      a.download='demo-'+section+'.csv';a.click();setTimeout(()=>URL.revokeObjectURL(a.href),2000);
    };
    main.append(box);draw();
  }
  function plan(){
    return card('План улучшений · '+done.length+' из '+tasks.length,tasks.map((task,i)=>`<label class="row task"><input type="checkbox" data-task="${i}" ${done.includes(i)?'checked':''}>${badge(i<2?'Высокий':'Средний',i<2?'red':'amber')}<span>${task}</span></label>`).join('')+action('Открыть аудит →','audit'));
  }
  function report(){
    const [,about,tip,data]=reports[section];
    screen(about,`<nav class="v-tabs">${action('Все инструменты','tools')}${action('План проекта','advice')}${action('Страницы','pages')}</nav>`);
    if(!data.length){
      main.insertAdjacentHTML('beforeend',plan());
      if(section!=='92')main.insertAdjacentHTML('beforeend',card('Подсказка по проекту',form('ask','Показать рекомендацию','<label>Тема вопроса<input required name="question" placeholder="Скорость, ссылки или контент"></label>')));
      return;
    }
    const [head,...rows]=data.map(row=>row.map(v=>v.replaceAll('large.example',site.host)));
    main.insertAdjacentHTML('beforeend',card('Что проверить в первую очередь',`<p>${esc(tip||about)}</p>${action('Перейти к рекомендациям →','advice')}`));
    setupTable(head,rows);
  }


  const services=['Google Analytics 4','Google Search Console','Merchant Center'];
  function render(){
    const pagesForm=form('add-url','Анализировать','<label>Страница сайта<input name="url" placeholder="https://'+host+'/catalog" required maxlength="500"></label>');
    if(reports[section])return report();
    switch(section){
      case 'home':dashboard();break;
      case 'new':screen('Добавьте домен. Для него появится отдельный набор демонстрационных страниц и задач.',card('Создание проекта',domainForm()));break;
      case 'projects':screen('Выберите сайт, чтобы открыть его показатели и план действий.',card('Все сайты'+action('＋ Создать проект','new','primary'),projectRows()));break;
      case 'pages':case 'latest':
        screen('Выберите URL, чтобы посмотреть оценку, ошибки и способы их исправления.',(section==='pages'?card('Новая проверка'+action('Импорт списка','import','more'),pagesForm):'')+card('Отчёты · '+total,pageRows()));break;
      case 'import':screen('Добавьте до 100 адресов текущего сайта, по одному на строку.',card('Импорт URL',form('add-url','Добавить страницы','<label>Список адресов<textarea name="url" rows="6" required placeholder="/catalog&#10;/delivery"></textarea></label>')));break;
      case 'audit':audit();break;
      case 'advice':screen('Отмечайте выполненные действия. Прогресс обновится на панели проекта.',plan());break;
      case 'alerts':screen('Новые проблемы и результаты проверок.',card('Последняя проверка',issues.map(v=>action(symbol('alert')+'<span>'+v+'</span> →','advice','row')).join('')+action('История анализов →','latest')));break;
      case 'tools':case 'search':
        screen('Найдите нужный раздел, отчёт или инструмент для своего сайта.',card('Быстрый поиск','<input id="filter-tools" aria-label="Поиск раздела" placeholder="Название или тема"><p id="matches"></p>'+catalog()));break;
      case 'trend':
        screen('Сравните изменение оценок за месяц и откройте позиции по запросам.',tiles(false)+action('Позиции по дням →','44','outline'));
        main.append(chart());break;
      case 'technical':case 'categories':case 'content':case 'factors':case 'geo':{
        audit();
        const root=main.querySelector(section==='geo'?'#geo':section==='content'?'#advice':'#categories');
        const tabs=main.querySelector('.v-tabs');
        tabs.querySelectorAll('a').forEach(a=>a.hash==='#'+section?a.setAttribute('aria-current','page'):a.removeAttribute('aria-current'));
        screen('Проверяем https://'+site.host+selected+' · откройте детализацию или выберите другую страницу.',action('Выбрать страницу','pages','outline'));
        main.append(tabs,root);
        const links=section==='geo'?[11,12,73,74,88]:section==='content'?[81,83,84,85,86]:[44,51,60,67];
        main.insertAdjacentHTML('beforeend',card('Связанные отчёты',links.map(id=>action(esc(reports[id][0])+' →',id,'row')).join('')));
        if(section==='factors'){
          const labels=JSON.parse(document.getElementById('factor-labels').textContent);
          const rows=labels.map(([id,label],i)=>{
            // Illustrative distribution matches dashboard totals.
            const rank=(i*53+172)%labels.length;
            return [id,label,rank<24?'Критичная':rank<80?'Важная':rank<153?'Средняя':'Выполнено'];
          });
          setupTable(['ID','Фактор','Пример статуса'],rows);
        }
        if(section==='technical')setupTable(['Проверка','Результат','Статус'],[['HTTP','200','Пройдено'],['LCP','3,8 с','Исправить'],['CLS','0,06','Пройдено'],['INP','162 мс','Пройдено'],['Schema.org','Нет Organization','Исправить'],['Canonical',site.host+selected,'Пройдено']]);
        break;
      }
      case 'google':
        screen('Выберите тестовый ресурс каждого сервиса. Настоящий вход в Google и запросы к API отключены.',services.map((name,i)=>card(name,site.sources[i]?
          `<p>${badge('Подключено')}　${host}</p><p>${['Сеансы · '+(23870-index%10*1100),'Клики · '+(4230-index%10*125),'Активных товаров · '+(137+index)][i]} · 30 дней</p><button data-disconnect="${i}">Отключить</button>`:
          form('service'+i,'Подключить',`<label>Демонстрационный ресурс<select required name="source"><option value="">Выберите ресурс</option><option value="1">${host} · ${310281+i+index*5}</option></select></label>`))).join(''));break;
      case 'wallet':
        screen('Тестовый баланс без списаний с карты. Тариф Pay-as-you-go.',card('Доступно · '+money(),form('deposit','Пополнить в демо','<label>Сумма, USD<input type="number" min="1" max="1000" name="amount" value="25" required></label>')));
        setupTable(['Дата','Операция','USD'],[...state.payments,['15 дек.','Аудиты','−12.60'],['1 дек.','Пополнение','40.00']]);break;
      case 'profile':screen('Имя используется в приветствии кабинета.',card('Личные данные',form('name','Сохранить','<label>Имя<input name="display" required maxlength="40" value="'+esc(state.name)+'"></label>')));break;
      case 'settings':screen('Настройки сохраняются в этом браузере отдельно для каждого проекта.',card('Мониторинг',form('settings','Сохранить','<label>Частота тестовых проверок<select name="period">'+['Ежедневно','Раз в неделю','Вручную'].map((v,i)=>`<option value="${i}" ${site.period===String(i)?'selected':''}>${v}</option>`).join('')+'</select></label>'))+card('Источники данных',action('Настроить интеграции Google →','google')));break;
      case 'help':screen('Как работать в демонстрационном кабинете.',card('Быстрый старт',[['Добавьте сайт кнопкой + рядом с проектом','new'],['Выберите URL для анализа','pages'],['Отметьте выполненные рекомендации','advice'],['Изучите подробные отчёты','tools']].map(([v,id])=>action(v+' →',id,'row')).join('')));break;
    }
  }
  function go(id){
    if(location.hash==='#'+id)show();else location.hash=id;
  }
  function check(url){
    site.selected=url;
    site.dates??={};
    site.dates[url]=new Date().toLocaleString('ru-RU');
    save();
  }
  function show(){
    selectProject();
    let [id,number]=location.hash.slice(1).split('/');
    if(id==='project'&&state.sites[+number]){
      state.active=+number;save();selectProject();id='home';
    }
    if(id==='page'&&urls[+number]){site.selected=urls[+number];save();id='audit';}
    if(id==='refresh'){check(selected);id='audit';}
    section=names.has(id)?id:'home';
    if(location.hash!=='#'+section)history.replaceState(null,'','#'+section);
    selected=site.selected||'/';
    site.checked=site.dates?.[selected];
    document.title=names.get(section)+' · '+site.host+' · AIVisiory';
    navigation();
    main.dataset.screen=section;
    main.classList.toggle('audit',section==='audit');
    render();
    const bar=node('div','demo-bar');
    bar.innerHTML=`${action(symbol('folder')+' '+host,'projects')}${badge('Демо','purple')}${action(symbol('search')+' Поиск','search','lookup')}${action('＋ Анализ URL','pages','primary')}`;
    if(section!=='home')bar.insertAdjacentHTML('beforeend',avatar(esc(state.name[0])));
    main.prepend(bar);
    const search=main.querySelector('#filter-tools');
    if(search){
      search.oninput=()=>{
        const list=main.querySelectorAll('.catalog a');
        let count=0;
        list.forEach(a=>{a.hidden=!a.textContent.toLowerCase().includes(search.value.trim().toLowerCase());if(!a.hidden)count++;});
        main.querySelector('#matches').textContent=count?'Найдено · '+count:'Ничего не найдено';
      };
      search.oninput();
      if(section==='search')search.focus();
    }
    const footer=node('footer','','Демо · Показатели вымышлены. Изменения сохраняются в этом браузере. ');
    if(location.pathname==='/aivisiory/dashboard')footer.append(link('Вернуться в кабинет','/aivisiory/dashboard?lang=ru'));
    main.append(footer);
    window.scrollTo(0,0);
  }
  main.onchange=e=>{
    if(!e.target.matches('[data-task]'))return;
    const i=Number(e.target.dataset.task);
    site.done=e.target.checked?[...done,i]:done.filter(x=>x!==i);
    save();show();main.querySelectorAll('[data-task]')[i].focus();
  };
  main.onclick=e=>{
    const item=e.target.closest('[data-disconnect]');
    if(item){site.sources[+item.dataset.disconnect]=false;save();show();}
  };
  main.onsubmit=e=>{
    e.preventDefault();
    const f=e.target,data=new FormData(f),status=f.querySelector('output');
    try{
      if(f.id==='create'){
        const domain=data.get('domain').trim();
        const url=new URL(domain.includes('://')?domain:'https://'+domain);
        if(!/^https?:$/.test(url.protocol)||url.username||url.password||!/^([a-z0-9-]+\.)+[a-z]{2,}$/i.test(url.hostname))throw Error();
        if(state.sites.some(s=>s.host===url.hostname)){status.textContent='Этот проект уже есть в списке.';return;}
        state.active=state.sites.push({host:url.hostname})-1;save();go('home');return;
      }
      if(f.id==='add-url'){
        const lines=data.get('url').trim().split(/\s+/);
        if(lines.length>100)throw Error();
        const paths=lines.map(v=>{
          const u=new URL(v.startsWith('/')?v:v.includes('://')?v:'https://'+v,'https://'+site.host);
          if(!/^https?:$/.test(u.protocol)||u.host!==site.host||u.username||u.password||u.search)throw Error();
          return u.pathname;
        });
        site.added=[...new Set([...paths.filter(p=>!urls.includes(p)),...site.added])];
        check(paths[0]);go(paths.length===1?'audit':'pages');return;
      }
      if(f.id==='ask'){
        const value=data.get('question').toLowerCase();
        status.textContent='Пример для '+site.host+' · '+tasks[value.includes('скор')?2:value.includes('ссыл')?4:1];return;
      }
      if(f.id==='name'){state.name=data.get('display').trim()||'Mahdi';save();go('home');return;}
      if(f.id==='settings'){site.period=data.get('period');save();status.textContent='Сохранено';return;}
      if(f.id.startsWith('service'))site.sources[+f.id.slice(-1)]=true;
      if(f.id==='deposit'){
        const amount=Number(data.get('amount'));
        state.balance+=amount*100;state.payments.unshift([new Date().toLocaleDateString('ru-RU'),'Демо-пополнение',amount.toFixed(2)]);
      }
      save();show();
    }catch{status.textContent=f.id==='create'?'Введите корректный домен, например example.com':'Укажите URL текущего домена без параметров или путь с /';}
  };
  window.addEventListener('hashchange',show);
  show();
};
