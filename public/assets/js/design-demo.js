/* Synthetic sample only. Never merge these values into project records or exports. */
window.showCabinetDemo=({main,rail,icon,trend,ring,distribution,node,link})=>{
  const symbol=key=>icon(key).outerHTML;
  const action=(label,href,cls='')=>`<a class="${cls}" href="#${href}">${label}</a>`;
  const card=(title,body,id='')=>`<section class="v-card" ${id?'id="'+id+'"':''}><h2>${title}</h2>${body}</section>`;
  const badge=(text,level='ok')=>`<span class="tag ${level}">${text}</span>`;
  const progress=(label,n)=>`<progress value="${n}" max="100" aria-label="${label}"></progress>`;
  const periods=['15 ноя','18 ноя','21 ноя','24 ноя','27 ноя','30 ноя','3 дек','6 дек','9 дек','12 дек','15 дек'];
  const series=[[66,71,75,76,80,79,82,82,85,85,85],[63,66,70,71,75,74,75,77,80,81,82]];
  const projects=[['AIVisiory.com','aivisiory.com/',148,87,82],['Блог AIVisiory','blog.aivisiory.com/',56,82,78],['Лендинг (SEO)','aivisiory.com/seo/',32,90,85]];
  const issues=['Отсутствует Schema.org (Organization)','Низкая скорость загрузки (LCP: 3.8 сек)','Дублирующиеся мета-описания (12 страниц)','Недостаточно внутренних ссылок (18 страниц)'];
  const tasks=['Добавьте структурированные данные Schema.org (Organization, WebSite, SoftwareApplication)','Улучшите мета-описание с конкретным призывом к действию','Оптимизируйте изображения (WebP, alt-текст, размер)','Добавьте раздел FAQ с ключевыми вопросами','Усильте внутреннюю перелинковку со связанными инструментами'];
  const more=action('Смотреть все →','advice','more');
  const avatar=letter=>`<div class="user">${action(symbol('bell')+'<span class="sr-only">Уведомления</span>','alerts')}<span>${letter}</span></div>`;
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
    const values=audit?[85,82,90,88]:[148,85,82,'67%'];
    const changes=audit?['+7','+12','+5','+8']:['+32%','+7','+12','+18 п.п.'];
    return '<div class="tiles">'+values.map((n,i)=>`<section class="v-card tile"><b><i>${symbol(['trend','search','star','rank'][i])}</i>${labels[i]}</b><div><strong>${n}</strong>${audit||i===1||i===2?'<small>/100</small>':''}<em>↑ ${changes[i]}</em></div>${audit?progress(labels[i],n):spark(i)}</section>`).join('')+'</div>';
  }
  function dashboard(){
    const latest=['aivisiory.com/','blog.aivisiory.com/seo-guide/','aivisiory.com/pricing'].map((url,i)=>action(`<i>${symbol('doc')}</i><span><b>https://${url}</b><br>${['SEO + AI аудит','Аудит контента','Технический SEO'][i]}</span>${badge(projects[i][3]+'/100')}<small>${15-i} дек. 2026, ${['14:28','11:07','18:42'][i]}</small> →`,i?'sample':'audit','row')).join('');
    const problems=issues.map((label,i)=>action(`<i class="${i<2?'red':'amber'}">⚠</i><span>${label}</span>${badge(i<2?'Критичная':'Важная',i<2?'red':'amber')} ›`,'advice','row')).join('');
    const rows=projects.map(([name,domain,pages,seo,geo])=>`<tr><td><b>${action(name,pages===148?'audit':'sample')}</b><br><small>https://${domain}</small></td><td>${pages}</td><td>${badge(seo+'/100')}</td><td>${badge(geo+'/100','purple')}</td><td>${action('Отчёт →',pages===148?'audit':'sample','outline')}</td></tr>`).join('');
    const table=`<div class="scroll"><table><thead><tr><th>Проект</th><th>Страниц</th><th>SEO</th><th>AI (GEO)</th><th>Действия</th></tr></thead><tbody>${rows}</tbody></table></div>`;
    const wallet=`<div class="money">${action('Пополнить','sample','primary')}<strong>$27.40</strong><br>Доступно кредитов</div><p class="row">${symbol('wallet')}<span>Тариф: Pay-as-you-go</span>${action('Детали тарифа →','sample')}</p><div class="expenses"><span>Потрачено<b>$12.60</b></span><span>Резерв<b>$0.00</b></span></div>`;
    main.innerHTML=`<header><div><h1>Добро пожаловать, Mahdi! 👋</h1>Обзор проектов, результатов анализов и рекомендаций</div><span class="period">▣　 Последние 30 дней</span>${avatar('M')}</header>${tiles(false)}<div class="v-pair"></div><div class="v-pair v-equal">${card('Последние анализы'+action('Смотреть все →','latest','more'),latest,'latest')}${card('Топ проблем, требующих внимания'+more,problems,'alerts')}</div><div class="v-pair bottom">${card('Ваши проекты (3)'+action('＋ Создать проект','sample','primary'),' '+table,'projects')}${card('Баланс и тариф',wallet,'wallet')}</div>`;
    const dist=distribution('Распределение проблем (349 факторов)',['Критичные','Важные','Средние','Выполнено'],[24,56,73,196],['#df2025','#fc7600','#ffc000','#00b35a']);
    dist.querySelector('.v-ring b').append(node('small','','факторов'));
    main.querySelector('.v-pair').append(chart(),dist);
  }
  function audit(){
    const rows=(names,values)=>names.map((label,i)=>`<div class="bar"><span>${label}</span>${progress(label,values[i])}<b>${values[i]}%</b></div>`).join('');
    const results=['Страница хорошо оптимизирована для SEO','Высокая вероятность упоминаний в AI-ответах','Найдено 5 важных улучшений','Есть 3 возможности для быстрого роста'].map((v,i)=>`<div class="finding"><b>${['✓','✓','⚠','ⓘ'][i]}</b>${v}</div>`).join('')+'<div class="note"><b>AI-анализ:</b> страница релевантна запросам, но можно усилить экспертность и добавить структурированные данные.</div>';
    const grades=rows(['Видимость в Google','Видимость в AI (ChatGPT, Gemini и др.)','Техническая оптимизация','Контент и релевантность','Пользовательский опыт (UX)','Скорость (Core Web Vitals)'],[86,82,90,88,91,78]);
    const priorities=tasks.map((v,i)=>`<details><summary>${badge(i<2?'Высокий':i<4?'Средний':'Низкий',i<2?'red':i<4?'amber':'sky')}<span>${v}</span> ›</summary><p>${['Опишите организацию и сайт в JSON-LD. Проверьте, что названия и адреса совпадают с видимым текстом.','Перепишите description для этой страницы, проверьте дубли и сравните CTR после обновления.','Задайте размеры изображений, сожмите их и добавьте описание смысловым иллюстрациям.','Используйте реальные вопросы клиентов. Отвечайте кратко и со ссылками на первоисточники.','Добавьте ссылки внутри текста и проверьте, что целевые страницы доступны.'][i]}</p></details>`).join('');
    const models=rows(['◉　ChatGPT','✦　Gemini','◇　Perplexity','✳　Claude','◈　Copilot'],[85,80,78,82,83]);
    const cover='<div class="v-cover"><small>AIVisiory.com</small><b>AI-платформа для SEO<br>и видимости в AI-поиске</b><small>Начать бесплатно</small></div>';
    const hero=`<section class="v-card v-hero">${cover}<div><b class="url">https://aivisiory.com/</b><h2>AIVisiory.com — AI-платформа для SEO и видимости в AI-поиске</h2><p>Комплексный SEO и AI-анализ сайтов. 35 инструментов, рекомендации и отслеживание видимости в Google и ChatGPT, Gemini, Perplexity.</p><small>${badge('200 OK')}　 ◷　Анализ: 15 дек. 2026, 14:28　 ◴　Время: 1 мин 24 сек</small></div><div class="v-center"><b>Общая оценка страницы　ⓘ</b><div id="gauge"></div>${badge('Хорошо')}</div></section>`;
    const tabs=[['Обзор','audit'],['SEO-аудит','categories'],['AI / GEO аудит','geo'],['Технический анализ','categories'],['Контент','advice'],['Факторы (349)','trend'],['Рекомендации (22)','advice']].map(([name,id])=>action(name,id)).join('');
    main.innerHTML=`<header class="crumb">${action('←　 Проекты','projects')}　›　 AIVisiory.com　›　 Анализ страницы ${avatar('A')}</header>
    <div class="title"><div><h1>Результаты аудита: SEO и AI (ИИ)</h1>Комплексный анализ страницы сайта с рекомендациями по улучшению видимости в Google и AI-поиске</div>${action('↻　Обновить анализ','sample','outline')}<button id="print">⇩　Экспорт PDF</button></div>
    ${hero}<nav class="v-tabs">${tabs}</nav>${tiles(true)}
    <div class="v-pair audit-pair">${card('Ключевые выводы',results)}${card('Оценка по категориям'+action('Динамика →','trend','more'),grades,'categories')}</div>
    <div class="v-pair audit-pair">${card('Топ рекомендаций (22)',priorities,'advice')}${card('Видимость в AI-поиске　ⓘ','<div class="geo-grid"><div id="donut">Вероятность упоминания<br>в AI-ответах</div><div>'+models+'</div></div>','geo')}</div>`;
    main.querySelector('.v-tabs a').setAttribute('aria-current','page');
    main.querySelector('#print').onclick=()=>window.print();
    const gauge=ring([87,13],['#009c52','#b3eed2'],87);
    gauge.querySelector('b').append(node('small','','/100'));
    main.querySelector('#gauge').append(gauge);
    main.querySelector('#donut').prepend(ring([82,18],['#62c51a','#e4f2df'],'82%'));
  }
  const items=[['home','Панель управления','home'],['folder','Проекты','projects'],['search','Анализ страниц','audit'],['trend','Мониторинг','trend'],['star','Рекомендации','advice'],['clock','История анализов','latest'],['search','SEO аудит','categories'],['star','AI Visibility (GEO)','geo'],['rank','Проверка позиций','sample'],['people','Конкуренты','sample'],['doc','Анализ контента','advice']];
  const brand=rail.querySelector('.cr-brand');
  brand.href='#home';
  rail.replaceChildren(brand);
  items.forEach(([key,label,id],i)=>{
    if(i===6)rail.append(node('div','cr-heading','Инструменты'));
    const a=link(label,'#'+id);
    a.prepend(icon(key));rail.append(a);
  });
  const foot=node('div','v-foot');
  foot.innerHTML=`<div class="credit">Баланс · DEMO<b>$27.40 кредитов</b>${action('Пополнить','sample','primary')}</div>${action(symbol('people')+'Профиль','sample')}${action(symbol('settings')+'Настройки','sample')}${action(symbol('help')+'Помощь','sample')}`;
  rail.append(foot);
  function show(){
    const id=location.hash.slice(1)||'home';
    document.title='Демо · '+(['audit','advice','categories','geo'].includes(id)?'Аудит страницы':'Панель управления')+' · AIVisiory';
    if(id==='sample'&&main.querySelector('dialog'))return;
    const isAudit=['audit','advice','categories','geo'].includes(id);
    if(id!=='sample'||!main.querySelector('footer')){
    main.classList.toggle('audit',isAudit);
    if(isAudit)audit();else dashboard();
    const end=node('footer','','DEMO · Все данные вымышлены. Анализы и платежи отключены. ');
    if(location.protocol!=='file:'&&location.pathname.startsWith('/aivisiory/'))end.append(link('Вернуться в кабинет','/aivisiory/dashboard?lang=ru'));
    main.append(end);
    for(const a of rail.querySelectorAll('a'))a.removeAttribute('aria-current');
    rail.querySelectorAll(':scope > a')[isAudit?3:1].setAttribute('aria-current','page');
    }
    if(id==='sample'){
      const dialog=node('dialog');
      dialog.append(node('h2','','Демонстрация'),node('p','','Это пример интерфейса. Для работы с данными выберите свой проект в кабинете.'));
      const close=node('button','','Понятно');close.onclick=()=>{if(history.length>1)history.back();else location.hash='home';};
      dialog.oncancel=close.onclick;dialog.append(close);main.append(dialog);dialog.showModal();
    }else if(['projects','trend','latest','alerts','wallet','advice','categories','geo'].includes(id)){
      document.getElementById(id)?.scrollIntoView();
    }else window.scrollTo(0,0);
  }
  window.addEventListener('hashchange',show);show();
};
