/* Enhance the server-rendered cabinet. Never store or transmit report data. */
(()=>{
'use strict';
const q=(s,root=document)=>root.querySelector(s);
const all=(s,root=document)=>Array.from(root.querySelectorAll(s));
const lang=document.documentElement.lang;
const t=(ru,uk,en)=>lang==='ru'?ru:lang==='uk'?uk:en;
const node=(tag,cls='',text='')=>{
  const n=document.createElement(tag);
  n.className=cls;
  n.textContent=text;
  return n;
};
const link=(label,href,cls='')=>{
  const a=node('a',cls,label);
  a.href=href;
  return a;
};
const svg=(tag,attrs)=>{
  const el=document.createElementNS('http://www.w3.org/2000/svg',tag);
  for(const [k,v] of Object.entries(attrs))el.setAttribute(k,v);
  return el;
};
const paths={
 alert:'M12 3 2 21h20L12 3ZM12 9v5m0 3v.4',
 compare:'M3 7h18l-4-4m4 14H3l4 4M8 11v2m8-2v2',
 fall:'M2 6l7 8 4-4 8 10m-6 0h6v-6',
 check:'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0ZM7 12l3 3 7-7',
 home:'M3 10l9-7 9 7v11h-6v-7H9v7H3z',
 folder:'M2 6q0-2 2-2h5l3 3h8q2 0 2 2v10H2zM2 10h20',
 search:'M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0ZM15 15l6 6',
 trend:'M2 18l7-8 4 4 8-10m-6 0h6v6',
 star:'M12 2q1 9 10 10-9 1-10 10-1-9-10-10Q11 11 12 2ZM19 2v5m-2-3h5',
 clock:'M4 6A10 10 0 1 1 2 13M4 2v6h5M12 6v6l4 2',
 rank:'M3 20v-5h3v5zM10 20v-9h3v9zM17 20V7h3v13zM3 10l6-5 4 1 6-4',
 people:'M14 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0ZM2 21v-2q0-5 8-5t8 5v2zM18 4q5 3 0 7m1 4q3 1 3 6',
 doc:'M4 2h12l4 4v16H4zM8 9h8m-8 4h8m-8 4h5',
 wallet:'M21 8H3V5l14-3v6M3 7v14h18V8m0 5h-6v4h6',
 settings:'M20 12a8 8 0 1 1-16 0 8 8 0 1 1 16 0ZM15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM12 2v2m0 16v2M2 12h2m16 0h2',
 help:'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0ZM9 9a3 3 0 1 1 5 2l-2 2v1m0 3v.4',
 bell:'M4 18h16l-2-4V9a6 6 0 0 0-12 0v5zM10 21h4M12 2v1'
};
function icon(key){
  const s=svg('svg',{viewBox:'0 0 24 24',width:20,height:20,fill:'none',stroke:'currentColor','stroke-width':1.65,'stroke-linejoin':'round','stroke-linecap':'round','aria-hidden':true});
  s.append(svg('path',{d:paths[key]}));
  return s;
}
const base='/aivisiory/';
const dash=base+'dashboard';
const account=path=>dash+'/'+path+'?lang='+lang;
const main=q('main');
if(!main)return;
// Optional server calculation on the same upload, independent of saving Google reports.
const gscFile=q('#standard-google-export input[type=file][name=gsc]');
if(gscFile){
  const box=node('details','av-edit-window');
  box.append(node('summary','',t('Сравнить до и после SEO-правки','Порівняти до та після SEO-зміни','Compare before and after an SEO edit')));
  box.append(node('p','',t('Для ZIP с фильтром по точному URL. День правки пропускается. Результат доступен только в предпросмотре.',
    'Для ZIP із фільтром за точною URL-адресою. День зміни пропускається. Результат доступний лише в попередньому перегляді.',
    'Use a ZIP filtered by exact URL. The edit day is excluded. This comparison is preview only.')));
  const when=node('label','',t('Дата правки в Search Console (тихоокеанское время)','Дата зміни за часом Search Console (тихоокеанський час)','Edit date in Search Console (Pacific time)'));
  const date=node('input');date.type='date';date.name='search_edit';date.min='2015-08-22';
  const period=node('label','',t('Дней с каждой стороны','Днів з кожного боку','Days on each side'));
  const width=node('select');width.name='search_window';
  for(const n of [1,7,14,28])width.add(new Option(String(n),String(n),n===7,n===7));
  when.append(date);period.append(width);box.append(when,period);
  gscFile.closest('label').after(box);
  const sync=()=>{date.disabled=width.disabled=!box.open;};
  box.addEventListener('toggle',sync);sync();
  let selectedFile=false;
  gscFile.addEventListener('change',()=>{if(selectedFile)date.value='';selectedFile=true;});
}
// Browser connectivity is only a hint. Never replay an operation or assume it failed.
function connectionNotice(){
  let notice;
  function disconnected(){
    if(!notice){
      notice=node('aside','v-connection');
      notice.setAttribute('role','status');
      notice.setAttribute('aria-live','polite');
      main.prepend(notice);
    }
    notice.replaceChildren(node('span','',t(
      'Нет сети. Оставьте страницу открытой. Сохранение изменений может не завершиться.',
      'Немає мережі. Залиште сторінку відкритою. Зміни можуть не зберегтися.',
      'You appear offline. Keep this page open. Changes may not be saved.')));
  }
  function reconnected(){
    if(!notice)return;
    const close=node('button','',t('Закрыть','Закрити','Dismiss'));
    close.type='button';
    close.addEventListener('click',()=>{notice.remove();notice=null;});
    notice.replaceChildren(node('span','',t(
      'Сеть снова доступна. Проверьте историю перед повторным запуском операции.',
      'Мережа знову доступна. Перевірте історію перед повторним запуском операції.',
      'Back online. Check your history before repeating an operation.')),close);
  }
  window.addEventListener('offline',disconnected);
  window.addEventListener('online',reconnected);
  if(navigator.onLine===false)disconnected();
}
connectionNotice();
// Move the original controls so form values and help state survive rotation.
const bar=q('header.project-bar',main);
if(bar){
  const menu=q(':scope > nav',bar);
  const help=q(':scope > details',bar);
  if(menu&&help){
    const narrow=matchMedia('(max-width:720px)');
    const group=node('details','v-project-links');
    group.append(node('summary','',t('Разделы проекта и помощь','Розділи проєкту та допомога','Project sections and help')));
    const layout=()=>{
      if(narrow.matches){
        group.open=help.open||menu.contains(document.activeElement);
        group.append(menu,help);
        bar.append(group);
      }else{
        bar.append(menu,help);
        group.remove();
      }
    };
    layout();
    narrow.addEventListener('change',layout);
  }
}
// Use the server-selected tool, never a pending change to the filter.
const purpose=q('#report-about .page-purpose, .v-site .report-title .page-purpose');
function reportHint(id){
  const tips={
    44: ['Сравните позиции одного запроса по дням. Проверьте, какая страница потеряла место.', 'Порівняйте позиції запиту за днями. Знайдіть сторінку, яка втратила місце.', 'Compare daily ranks for one query and identify the page that lost ground.'],
    45: ['Сравните один запрос в разных регионах и на разных устройствах.', 'Порівняйте один запит у різних регіонах і на різних пристроях.', 'Compare the same query across regions and devices.'],
    46: ['Посмотрите, какие страницы входят в первую десятку Google и чем они отличаются от вашей.', 'Порівняйте свою сторінку з першою десяткою Google.', 'Compare your page with the top ten Google results.'],
    47: ['Найдите сайты, с которыми вы чаще всего конкурируете за одни и те же запросы.', 'Знайдіть сайти, з якими ви конкуруєте за ті самі запити.', 'Find the sites competing for the same search queries as yours.'],
    48: ['Сравните оценки посещаемости конкурентов. Сверяйте свой трафик с аналитикой сайта.', 'Порівняйте оцінки трафіку конкурентів. Звірте свій трафік з аналітикою сайту.', 'Compare competitor traffic estimates. Check your own traffic against site analytics.'],
    49: ['Найдите сильные страницы конкурента и сравните их содержание со своим.', 'Знайдіть сильні сторінки конкурента й порівняйте їх зі своїми.', 'Compare a competitor’s leading pages with your own content.'],
    50: ['Выберите конкурента и найдите запросы, по которым его страницы видны в поиске.', 'Виберіть конкурента й знайдіть запити, за якими видно його сторінки.', 'Find the queries that surface a competitor’s pages.'],
    51: ['Найдите запросы, по которым конкуренты уже видны, а ваш сайт пока нет.', 'Знайдіть запити, за якими вже видно конкурентів, але ще не ваш сайт.', 'Find queries where competitors appear but your site is missing.'],
    52: ['Соберите варианты ключевых слов и оставьте те, которые подходят вашим клиентам.', 'Зберіть варіанти ключових слів і залиште доречні для клієнтів.', 'Collect keyword ideas and keep those relevant to your customers.'],
    53: ['Сравните, как часто люди ищут каждую фразу. Это спрос, а не число визитов.', 'Порівняйте попит на фрази. Частота пошуку не дорівнює кількості візитів.', 'Compare how often people search each phrase. Search volume differs from visits.'],
    54: ['Сопоставьте спрос и сложность выхода в топ, чтобы выбрать достижимые запросы.', 'Порівняйте попит і складність просування, щоб обрати досяжні запити.', 'Weigh demand against ranking difficulty to select attainable queries.'],
    55: ['Сравните примерную стоимость рекламного перехода по ключевым словам.', 'Порівняйте орієнтовну ціну рекламного переходу за ключовими словами.', 'Compare estimated advertising costs per click across keywords.'],
    56: ['Проверьте сезонность спроса, прежде чем объяснять падение визитов ошибками сайта.', 'Перевірте сезонність попиту перед пошуком причин падіння трафіку.', 'Check whether seasonal demand could explain a drop in visits.'],
    57: ['Сравните выдачу в разные дни и найдите страницы, которые сменили лидеров.', 'Порівняйте видачу за різні дні й знайдіть нових лідерів.', 'Compare results across dates to see which pages took the lead.'],
    58: ['Оцените, насколько заметен сайт по выбранным запросам. Сравнивайте одинаковые наборы фраз.', 'Оцініть видимість сайту за тим самим набором запитів.', 'Compare site visibility using a consistent set of search terms.'],
    59: ['Сравните свою долю видимости с конкурентами в одном регионе.', 'Порівняйте свою частку видимості з конкурентами в одному регіоні.', 'Compare your share of search visibility with competitors in one region.'],
    60: ['Узнайте, какие сайты ссылаются на вас и на какие страницы ведут ссылки.', 'Знайдіть сайти, які посилаються на вас, і цільові сторінки.', 'See who links to you and where each link leads.'],
    61: ['Проверьте потерянные ссылки и выберите те, которые стоит восстановить.', 'Перевірте втрачені посилання й виберіть важливі для відновлення.', 'Review lost links and decide which are worth recovering.'],
    62: ['Сравните число разных сайтов, ссылающихся на вас, с общим числом ссылок.', 'Порівняйте кількість сайтів, які посилаються на вас, із кількістю посилань.', 'Compare unique referring sites with total backlinks.'],
    63: ['Проверьте, совпадает ли текст ссылки с содержанием целевой страницы.', 'Звірте текст посилання зі змістом цільової сторінки.', 'Check whether each link’s wording matches its destination.'],
    64: ['Откройте источник и проверьте контекст ссылки до решения о её удалении.', 'Перевірте джерело й контекст посилання перед видаленням.', 'Check the source and context before removing any flagged link.'],
    65: ['Найдите сайты, которые ссылаются на конкурентов и пока не ссылаются на вас.', 'Знайдіть сайти, які посилаються на конкурентів, але ще не на вас.', 'Find sites linking to competitors but not to you.'],
    66: ['Выберите тематические площадки, читателям которых пригодится ваш материал.', 'Оберіть майданчики, читачам яких буде корисний ваш матеріал.', 'Choose relevant sites whose readers could benefit from your content.'],
    67: ['Найдите внешние ссылки на недоступные страницы. Проверьте адрес перед настройкой перенаправления.', 'Знайдіть посилання на недоступні сторінки й перевірте адресу перед перенаправленням.', 'Find links to unavailable pages and verify the destination before redirecting.'],
    68: ['Сравните приобретённые и потерянные ссылки за один период.', 'Порівняйте нові й втрачені посилання за один період.', 'Compare links gained and lost over the same period.'],
    69: ['Сравните силу ссылочного профиля доменов по одной шкале. Это оценка сервиса, а не Google.', 'Порівняйте профілі доменів за шкалою сервісу. Це не оцінка Google.', 'Compare domain link profiles on the same provider scale. This is not a Google score.'],
    70: ['Найдите страницы с сильными внешними ссылками и проверьте, куда они ведут пользователей дальше.', 'Знайдіть сторінки із сильними зовнішніми посиланнями й перевірте переходи з них.', 'Find pages with strong backlinks and review their outgoing links.'],
    71: ['Найдите материалы по теме и проверьте, на какие вопросы они ещё не ответили.', 'Знайдіть матеріали за темою й визначте питання без відповіді.', 'Find relevant articles and identify unanswered questions.'],
    72: ['Оцените, сколько могли бы стоить похожие переходы из рекламы. Это не выручка.', 'Оцініть вартість подібних рекламних переходів. Це не дохід.', 'Estimate the ad cost of similar traffic. This is not revenue.'],
    73: ['Проверьте, есть ли у запроса обзор Google AI и упоминается ли в нём ваш сайт.', 'Перевірте наявність огляду Google AI та згадку вашого сайту.', 'Check whether a Google AI Overview appears and cites your site.'],
    74: ['Найдите упоминания бренда и проверьте контекст каждого источника.', 'Знайдіть згадки бренду й перевірте контекст джерел.', 'Find brand mentions and check their context.'],
    75: ['Узнайте, кто размещает рекламу по вашим запросам.', 'Дізнайтеся, хто рекламується за вашими запитами.', 'See who advertises for your target queries.'],
    76: ['Найдите фразы, по которым конкуренты показывают рекламу.', 'Знайдіть фрази, за якими конкуренти показують рекламу.', 'Find the terms competitors advertise on.'],
    77: ['Сравните предложения в объявлениях с содержанием своих посадочных страниц.', 'Порівняйте пропозиції в рекламі зі своїми цільовими сторінками.', 'Compare ad offers with your landing page content.'],
    78: ['Проверьте, какие компании видны в Картах Google рядом с клиентом.', 'Перевірте, які компанії видно на Картах Google поблизу клієнта.', 'See which businesses appear on Google Maps near the customer.'],
    79: ['Сравните позиции по точкам на карте и найдите районы со слабой видимостью.', 'Порівняйте позиції на карті й знайдіть райони з низькою видимістю.', 'Compare map positions to identify areas with low visibility.'],
    80: ['Начните с повторяющихся жалоб и отзывов, которым нужен ответ.', 'Почніть із повторюваних скарг і відгуків, що потребують відповіді.', 'Start with recurring complaints and reviews that need a reply.'],
    81: ['Определите, хочет человек узнать, сравнить или купить. Проверьте, отвечает ли страница этой цели.', 'Визначте мету пошуку й перевірте, чи відповідає їй сторінка.', 'Check whether the page helps visitors learn, compare or buy as intended.'],
    82: ['Сравните темы и форматы конкурента со своими. Выберите одно отличие для проверки.', 'Порівняйте теми й формати конкурента зі своїми. Оберіть одну відмінність для перевірки.', 'Compare topics and formats with a competitor and pick one difference to test.'],
    83: ['Расставьте темы по приоритету и выберите материал для ближайшей публикации.', 'Розставте пріоритети тем і виберіть наступну публікацію.', 'Prioritize topics and choose your next publication.'],
    84: ['Проверьте цель материала, структуру и вопросы, на которые должен ответить автор.', 'Перевірте мету, структуру й питання для автора.', 'Review the article goal, outline and questions for the writer.'],
    85: ['Проверьте черновик и заголовок. После правок повторите проверку текста.', 'Перевірте чернетку й заголовок. Повторіть перевірку після змін.', 'Check the draft and title, then review the revised copy again.'],
    86: ['Сравните содержание страницы с темами, которые важны для читателя.', 'Порівняйте зміст сторінки з темами, важливими для читача.', 'Check which topics your page covers and what readers still need.'],
    87: ['Проверьте исходные допущения перед использованием прогноза посещаемости.', 'Перевірте вихідні припущення прогнозу відвідуваності.', 'Check the underlying assumptions before using the traffic forecast.'],
    88: ['Прочитайте примеры упоминаний и проверьте, верно ли определён их тон.', 'Перегляньте згадки й перевірте правильність оцінки їхнього тону.', 'Read sample mentions to verify their sentiment labels.'],
    89: ['Выберите рекомендацию и сверьте её с данными проекта перед изменениями.', 'Виберіть пораду й звірте її з даними проєкту перед змінами.', 'Check a recommendation against project data before acting.'],
    90: ['Сформулируйте вопрос об одной странице и укажите период для сравнения.', 'Поставте питання про одну сторінку й зазначте період порівняння.', 'Ask about one page and specify a comparison period.'],
    91: ['Сравните возможную прибыль с затратами и проверьте исходные допущения.', 'Порівняйте можливий прибуток із витратами та перевірте припущення.', 'Compare potential profit against costs and check the assumptions.'],
    92: ['Разделите задачи на три этапа и назначьте дату проверки результата каждого этапа.', 'Поділіть завдання на три етапи й призначте дати перевірки результатів.', 'Split tasks into three phases and set a review date for each.'],
  };
  return tips[id]?t(...tips[id]):'';
}
if(purpose){
  const hint=reportHint(q('select[name=research] option[selected]',main)?.value);
  if(hint)purpose.textContent=hint;
}
const old=q('.client-rail');
const rail=old||node('nav','client-rail');
const routeProject=new URLSearchParams(location.search).get('project_id');
const extra=routeProject&&/^[1-9][0-9]{0,17}$/.test(routeProject)?'&project_id='+routeProject:'';
const home=q('.cr-brand',rail)?.getAttribute('href')||dash+'?lang='+lang+extra;
const project=new URL(home,location.href).searchParams.get('project_id');
const workspace=base+'analysis-workspace?lang='+lang+(project?'&project_id='+project:'');
const brand=link('AIVisiory.com',home,'cr-brand');
brand.replaceChildren(node('span','v-logo'),node('span','v-wordmark','AIVisiory'));
brand.lastChild.append(node('span','v-zone','.com'));
const nav=(key,label,href)=>{
  const a=link(label,href);
  a.prepend(icon(key));
  if(location.pathname===href.split('?')[0]&&!href.includes('#'))a.setAttribute('aria-current','page');
  return a;
};
if(!q('body>aside')){
  if(!old){
    rail.setAttribute('aria-label',t('Личный кабинет','Особистий кабінет','Workspace'));
    document.body.prepend(rail);
  }
  const anchor=(hash,label,key)=>nav(key,label,workspace+'#'+hash);
  const actions=id=>base+'seo-reports?lang='+lang+'&actions=1&project_id='+id;
  const current=q('[aria-current=page]',rail)?.getAttribute('href');
  const items=[
    nav('home',t('Панель управления','Панель керування','Dashboard'),home),
    nav('folder',t('Проекты','Проєкти','Projects'),home+'#projects'),
    nav('search',t('Анализ страниц','Аналіз сторінок','Page analysis'),workspace),
    anchor('monitor-panel',t('Мониторинг','Моніторинг','Monitoring'),'trend'),
    nav('star',t('Рекомендации','Рекомендації','Recommendations'),project?actions(project):home+'#projects'),
    anchor('project-reports',t('История анализов','Історія аналізів','Analysis history'),'clock'),
    node('div','cr-heading',t('Инструменты','Інструменти','Tools')),
    anchor('project-audit',t('SEO-аудит','SEO-аудит','SEO audit'),'search')
  ];
  function projectTools(project,workspace){
    return [nav('star',t('Упоминания в ИИ','Згадки в ШІ','AI mentions'),workspace+'&study=11'),
      nav('rank',t('Проверка позиций','Перевірка позицій','Rank tracking'),workspace+'&study=14'),
      nav('people',t('Конкуренты','Конкуренти','Competitors'),workspace+'&research=47'),
      nav('doc',t('Внутренние ссылки','Внутрішні посилання','Internal links'),base+'project-seo-comparison?lang='+lang+'&project_id='+project),
      nav('doc',t('Поисковые запросы','Пошукові запити','Keywords'),workspace+'&study=10'),
      nav('folder',t('SEO-отчёты','SEO-звіти','SEO reports'),base+'seo-reports?lang='+lang+'&project_id='+project)];
  }
  if(project)items.push(...projectTools(project,workspace));
  else if(q('#report-config')){
    document.addEventListener('aivisiory:google-project',event=>{
      const id=String(event.detail);
      if(!/^[1-9][0-9]{0,17}$/.test(id))return;
      for(const a of [brand,...items]){
        if(a.tagName!=='A')continue;
        const target=new URL(a.href);
        target.searchParams.set('project_id',id);
        a.href=target.href;
      }
      items[4].href=actions(id);
      items.at(-1).after(...projectTools(id,workspace+'&project_id='+id));
    },{once:true});
  }
  const params=new URLSearchParams(location.search);
  const study=params.get('study');
  const active=study?workspace+'&study='+study:current||items.find(a=>a.pathname===location.pathname&&!a.hash)?.getAttribute('href');
  for(const a of items)a.removeAttribute('aria-current');
  let selected=items.find(a=>a.getAttribute('href')===active);
  if(location.pathname===base+'seo-reports'){
    selected=items.find(a=>a.pathname===location.pathname&&a.href.includes('actions=1')===(params.get('actions')==='1'));
  }
  if(params.get('research')==='47')selected=items.find(a=>a.href?.endsWith('&research=47'));
  if(location.pathname===dash+'/recommendations')selected=items[4];
  if(location.pathname===dash+'/competitors')selected=items.find(a=>a.href?.endsWith('&research=47'))||selected;
  if(project&&study&&!selected)selected=items[2];
  if(selected)selected.setAttribute('aria-current','page');
  const shortcuts=all('.cr-anchor',rail);
  const host=q('.cr-host',rail);
  const group=(label,links)=>{
    const box=node('details','v-nav-group');
    box.append(node('summary','',label),...links);
    box.open=!!q('[aria-current]',box);
    return box;
  };
  const directorySource=q('#client-tool-directory',rail);
  let activeService=null;
  function addDirectory(){
    const menu=group(t('Все сервисы','Усі сервіси','All services'),[]);
    menu.id='client-services';
    const head=q('summary',menu);
    const search=node('input','v-tool-search');
    search.type='search';search.maxLength=80;
    search.placeholder=t('Поиск по меню','Пошук у меню','Search tools');
    search.setAttribute('aria-label',search.placeholder);
    const status=node('div','v-tool-count');
    status.setAttribute('role','status');
    const links=node('div','v-tool-links');
    menu.append(search,status,links);
    const pageId=()=>{
      const value=q('#selected-url-id')?.value||(!q('#selected-url-id')&&params.get('url_id'));
      return /^[1-9]\d*$/.test(value)?'&url_id='+value:'';
    };
    const pageHref=key=>workspace+pageId()+'&focus_service='+encodeURIComponent(key)+'#service-workbench';
    const quick=(id,label)=>{
      const a=link(label,'#'+id);
      a.dataset.pageTarget=id;
      return a;
    };
    const factors=quick('page-factor-index',t('Факторы страницы','Фактори сторінки','Page factors'));
    factors.prepend(icon('check'));
    const inputs=group(t('Страницы и данные','Сторінки й дані','Pages and data'),[
      quick('page-intake',t('Добавить URL','Додати URL','Add URLs')),
      quick('project-pages',t('Мои страницы','Мої сторінки','My pages')),
      quick('check-page',t('Проверить страницу','Перевірити сторінку','Check page')),
      quick('advanced-copy',t('Проверить HTML','Перевірити HTML','Check HTML')),
      quick('page-set-panel',t('Сравнение страниц','Порівняння сторінок','Compare pages')),
      quick('network-history',t('История HTTP-проверок','Історія HTTP-перевірок','HTTP check history')),
      link(t('Импорт GSC и GA4','Імпорт GSC і GA4','Import GSC and GA4'),base+'batch-imports?lang='+lang+'&project_id='+project),
      ...(directorySource?.dataset.largeEnabled==='yes'?[link(t('Большие наборы данных','Великі набори даних','Large datasets'),base+'large-datasets?lang='+lang+'&project_id='+project)]:[]),
      quick('groq-import',t('Импорт ответов ИИ','Імпорт відповідей ШІ','Import AI responses')),
      quick('groq-job',t('Задания Groq','Завдання Groq','Groq jobs'))
    ]);
    history.after(menu,factors,inputs);
    const tools=[];
    const updateLinks=()=>{
      // Carry only the active page, never the saved report or an earlier selection.
      if(q('#selected-url-id')){
        pages.href=workspace+pageId();
        audit.href=pages.href+'#project-audit';
      }
      for(const a of all('[data-page-target]',rail)){
        const id=a.dataset.pageTarget;
        a.href=(q('#project-audit')&&document.getElementById(id)?'':workspace+pageId())+'#'+id;
      }
      for(const a of tools)if(a.dataset.key)a.href=pageHref(a.dataset.key);
    };
    const select=q('#service-select');
    const syncSelection=()=>{
      const active=tools.find(a=>a.dataset.key===select?.value&&a.dataset.key);
      if(!active)return;
      activeService=active;
      for(const a of all('[aria-current]',rail))a.removeAttribute('aria-current');
      active.setAttribute('aria-current','page');
      active.closest('details').open=true;
      // The archive heading disappears when the user starts another draft.
      if(location.hash==='#service-heading'&&!new URLSearchParams(location.search).has('service_report_id')&&!q('#service-heading')&&q('#service-workbench')){
        const target=new URL(location.href);
        target.hash='service-workbench';
        window.history.replaceState(window.history.state,'',target);
      }
    };
    const afterSelection=()=>queueMicrotask(syncSelection);
    select?.addEventListener('change',afterSelection);
    q('#selected-url-id')?.addEventListener('change',()=>{
      updateLinks();
      // The workbench restores each page's last service during this event.
      afterSelection();
    });
    updateLinks();
    const expand=hash=>{
      const panel=hash&&document.getElementById(hash.slice(1));
      if(!panel||!['#page-factor-index','#advanced-copy','#page-set-panel','#groq-import','#groq-job','#seo-menu','#monitor-panel'].includes(hash))return;
      const disclosure=panel.matches('details')?panel:q(':scope > details',panel);
      if(disclosure)disclosure.open=true;
    };
    expand(location.hash);
    addEventListener('hashchange',()=>expand(location.hash));
    rail.addEventListener('click',e=>{
      const a=e.target.closest('[data-page-target]');
      if(a&&!e.ctrlKey&&!e.metaKey&&!e.shiftKey&&!e.altKey)expand(a.hash);
    });
    const normalize=s=>s.toLowerCase().replace(/[_-]/g,' ').trim();
    const filter=()=>{
      const words=normalize(search.value).split(/\s+/).filter(Boolean);
      let count=0;
      for(const a of tools){
        a.hidden=!words.every(w=>a.dataset.keywords.includes(w));
        if(!a.hidden)count++;
      }
      for(const g of all('details',links)){
        g.hidden=!q('a:not([hidden])',g);
        g.open=!g.hidden&&(words.length>0||!!q('[aria-current]',g));
      }
      status.textContent=count?t('Найдено','Знайдено','Found')+' · '+count:t('Нет совпадений','Немає збігів','No matches');
    };
    search.addEventListener('input',filter);
    search.addEventListener('keydown',e=>{
      if(e.key==='Escape'&&search.value){e.preventDefault();e.stopPropagation();search.value='';filter();}
    });
    const build=sections=>{
      const core=sections.flatMap(s=>s.entries).filter(e=>e.kind==='service').length;
      head.append(node('span','v-tool-number',String(core)));
      for(const section of sections){
        const list=[];
        for(const entry of section.entries){
          const {id,name,kind}=entry;
          const href=kind==='research'?workspace+'&research='+id+'&view=site':
            kind==='study'?workspace+'&study='+id:pageHref(id);
          const a=link(name,href);
          a.dataset.tool=kind;
          if(kind==='service'||kind==='feature')a.dataset.key=id;
          const note=kind==='feature'?t('Функция','Функція','Feature'):
            kind==='research'?t('Проект','Проєкт','Project'):'';
          if(note)a.append(node('small','',note));
          const sources=(entry.sources||[]).map(k=>({gsc:'GSC',ga4:'GA4',dataforseo:'DataForSEO',ai:'AI / Groq',pagespeed:'PageSpeed',php_mail:'PHP mail()'})[k]).filter(Boolean);
          if(sources.length)a.append(node('small','',t('Данные','Дані','Data')+' · '+sources.join(', ')));
          a.dataset.keywords=normalize([name,id,section.title,note,...sources].join(' '));
          const activeTool=location.pathname===base+'analysis-workspace'&&
            (a.dataset.key?params.get('focus_service')===id:params.get(kind)===String(id));
          if(activeTool){
            if(a.dataset.key)activeService=a;
            for(const other of all('[aria-current]',rail))other.removeAttribute('aria-current');
            a.setAttribute('aria-current','page');
            menu.open=true;
          }
          tools.push(a);list.push(a);
        }
        links.append(group(section.title,list));
      }
      if(params.has('service_report_id')){
        // The workbench initializes the saved service after this script.
        if(document.readyState==='complete')syncSelection();
        else window.addEventListener('load',syncSelection,{once:true});
      }
      filter();
    };
    if(directorySource)build(JSON.parse(directorySource.textContent));
    else{
      let busy=false;
      menu.addEventListener('toggle',async()=>{
        if(!menu.open||busy||tools.length)return;
        busy=true;status.textContent=t('Загрузка…','Завантаження…','Loading…');
        try{
          const response=await fetch(workspace+'&client_directory=1',{credentials:'same-origin',cache:'no-store'});
          if(!response.ok)throw Error();
          build(await response.json());
        }catch{
          status.replaceChildren(link(t('Перейти к сервисам','Перейти до сервісів','Open services'),workspace+'#seo-menu'));
        }finally{busy=false;}
      });
    }
  }
  const [overview,sites,pages,monitor,tasks,history,,audit,...tools]=items;
  rail.replaceChildren(brand,overview,sites);
  if(project){
    const plan=nav('check',t('План исправлений','План виправлень','Fix plan'),
      base+'seo-action-workspace?lang='+lang+'&project_id='+project+'&plan=1');
    if(location.pathname===base+'seo-action-workspace')plan.setAttribute('aria-current','page');
    const reports=tools.pop();
    const checks=anchor('project-decisions',t('Что проверить сегодня','Що перевірити сьогодні','What to check today'),'check');
    if(q('#decisions')){
      selected?.removeAttribute('aria-current');
      checks.setAttribute('aria-current','page');
    }
    rail.append(pages,monitor,tasks,history,items[6],audit,...tools,
      group(t('Отчёты и план','Звіти й план','Reports and plan'),[reports,checks]));
    history.after(
      nav('doc',t('Страницы и ошибки','Сторінки й помилки','Pages and issues'),home+'#project-overview'),
      anchor('page-intake',t('Добавить страницы','Додати сторінки','Add pages'),'folder'),
      nav('rank',t('Подключения','Підключення','Connections'),home+'#project-sources'),plan);
    addDirectory();
  }else if(q('#report-config')){
    rail.append(...items.slice(2));
  }else if(q('#create-site')){
    rail.append(nav('folder',t('Добавить сайт','Додати сайт','Add site'),'#create-site'));
  }
  if(!project&&!q('#report-config')){
    rail.append(nav('search',t('Выбрать сайт для анализа','Вибрати сайт для аналізу','Select site for analysis'),workspace),
      node('div','cr-heading',t('Личный кабинет','Особистий кабінет','Account')),
      nav('people',t('Профиль','Профіль','Profile'),account('settings')+'#profile'),
      nav('bell',t('Уведомления','Сповіщення','Notifications'),account('notifications')),
      nav('clock',t('История операций','Історія операцій','Transactions'),account('transactions')),
      nav('check',t('Безопасность','Безпека','Security'),base+'account-security?lang='+lang));
  }
  if(!project||q('#project-jump, #decisions')){
    // Keep quick links only when their destination exists in this view.
    for(let i=shortcuts.length-1;i>=0;i--){
      const a=shortcuts[i];
      if(!document.getElementById(a.hash.slice(1))||(!project&&a.hash==='#create-site')||
         (project&&all('a',rail).some(x=>x.hash===a.hash&&x.pathname===location.pathname)))shortcuts.splice(i,1);
    }
  }
  if(shortcuts.length){
    const local=node('details','v-shortcuts');
    local.open=false;
    local.append(node('summary','',t('На странице','На сторінці','On this page')),...shortcuts);
    rail.append(local);
  }
  const foot=node('div','v-foot');
  if(host)foot.append(host);
  foot.append(nav('wallet',t('Баланс и тариф','Баланс і тариф','Balance & plan'),account('wallet')),
    nav('settings',t('Настройки','Налаштування','Settings'),account('settings')),
    nav('help',t('Помощь','Допомога','Support'),account('support')));
  if(project||q('#report-config'))foot.prepend(group(t('Аккаунт','Обліковий запис','Account'),[
    link(t('История операций','Історія операцій','Transactions'),account('transactions')),
    link(t('Уведомления','Сповіщення','Notifications'),account('notifications')),
    link(t('Безопасность','Безпека','Security'),base+'account-security?lang='+lang)
  ]));
  const balance=foot.querySelector('a[href*="/dashboard/wallet"]');
  if(balance){
    balance.classList.add('v-wallet-link');
    const amount=q('#available-balance')?.textContent.trim();
    if(amount&&/^\$[0-9]+\.[0-9]{2}$/.test(amount))balance.append(node('strong','',amount));
  }
  rail.append(foot);
  if(!q('[aria-current]',rail)){
    const section={
      'transactions':account('wallet'),'notifications':account('notifications'),
      'account-security':account('settings'),'account-delete':account('settings'),
      'project-archives':home+'#projects','project-delete':home+'#projects',
      'project-history':workspace+'#project-reports','seo-action-workspace':project?actions(project):home+'#projects',
      'large-datasets':workspace,'batch-imports':workspace,'local-page-workspace':workspace
    }[location.pathname.split('/').pop()];
    const parent=all('a',rail).find(a=>a.getAttribute('href')===section);
    if(parent){parent.setAttribute('aria-current','true');const box=parent.closest('details');if(box)box.open=true;}
    else if(section===account('notifications'))foot.prepend(nav('bell',t('Уведомления','Сповіщення','Notifications'),section));
  }
  if(!q('[aria-current]',rail)&&!project)sites.setAttribute('aria-current','true');
  // Same-document navigation must also follow Back and Forward.
  // Study links and decisions share a pathname. Focus the specific report section first.
  const initial=(q('#decisions')&&q('a[href$="#project-decisions"]',rail))||
    q('[aria-current=page]',rail)||q('[aria-current]',rail);
  const syncNavigation=()=>{
    // All service links share one fragment, so a hash alone cannot identify the tool.
    const local=location.hash==='#service-workbench'?activeService:
      location.hash&&document.getElementById(location.hash.slice(1))&&
      all('a',rail).find(a=>a.pathname===location.pathname&&a.hash===location.hash);
    const target=local||activeService||initial;
    if(!target)return;
    for(const a of all('[aria-current]',rail))a.removeAttribute('aria-current');
    target.setAttribute('aria-current',local?'location':'page');
    for(let parent=target.closest('details');parent;parent=parent.parentElement.closest('details'))parent.open=true;
  };
  syncNavigation();
  window.addEventListener('hashchange',syncNavigation);
  const open=node('button','v-toggle',t('☰  Меню','☰  Меню','☰  Menu'));
  open.type='button';
  rail.id='vision-menu';
  open.setAttribute('aria-controls',rail.id);
  const toggle=show=>{
    rail.classList.toggle('v-open',show);
    open.setAttribute('aria-expanded',String(show));
    if(show){
      const current=q('[aria-current]',rail)||brand;
      const group=current.closest('details');
      if(group)group.open=true;
      current.focus({preventScroll:true});
      current.scrollIntoView({block:'nearest'});
    }
  };
  toggle(false);
  open.onclick=()=>toggle(!rail.classList.contains('v-open'));
  const top=q('.client-dashboard header.top');
  const toolbar=top||q('.study-client>header, .analysis-client main>header:has(.brand)');
  if(toolbar)toolbar.prepend(open);
  else rail.before(open);
  matchMedia(top?'(min-width:851px)':'(min-width:70rem)').addEventListener('change',()=>toggle(false));
  document.addEventListener('focusin',e=>{
    if(rail.classList.contains('v-open')&&!rail.contains(e.target)&&e.target!==open)toggle(false);
  });
  document.addEventListener('keydown',e=>{
    if(e.key==='Escape'&&rail.classList.contains('v-open')){toggle(false);open.focus();}
  });
  document.addEventListener('click',e=>{
    if(e.target!==open&&(!rail.contains(e.target)||e.target.closest('a')))toggle(false);
  });
  if(top){
    const notify=nav('bell','',account('notifications'));
    notify.setAttribute('aria-label',t('Уведомления','Сповіщення','Notifications'));
    notify.className='v-bell';
    top.querySelector('.account-links').before(notify);
  }
}
// Only link to existing account actions. No project data is copied across routes.
const path=location.pathname;
const settings=['settings',t('Язык кабинета','Мова кабінету','Workspace language'),t('Изменить язык интерфейса','Змінити мову інтерфейсу','Change interface language'),account('settings')];
const help=['help',t('Поддержка','Підтримка','Support'),t('Написать в поддержку','Написати до підтримки','Contact support'),account('support')];
const security=['wallet',t('Безопасность','Безпека','Security'),t('Проверить способы входа','Перевірити способи входу','Review sign-in methods'),base+'account-security?lang='+lang];
const inbox=['bell',t('Уведомления','Сповіщення','Notifications'),t('Открыть отчёты и ответы','Відкрити звіти й відповіді','View reports and replies'),account('notifications')];
const related={
 [dash+'/settings']:[security,inbox,help],
 [base+'account-security']:[settings,help],
 [dash+'/support']:[inbox,security],
 [dash+'/notifications']:[help,settings],
 [dash+'/wallet']:[help,inbox],
 [dash+'/transactions']:[help,inbox],
 [base+'project-archives']:[['folder',t('Активные проекты','Активні проєкти','Active projects'),t('Выбрать сайт для анализа','Вибрати сайт для аналізу','Choose a site to analyze'),home+'#projects'],help],
 [base+'project-history']:[['trend',t('История проверок','Історія перевірок','Check history'),t('Сравнить отчёты страниц','Порівняти звіти сторінок','Compare page reports'),workspace+'#project-reports'],help]
}[path];
if(related){
  const group=node('div','v-related');
  for(const [key,label,desc,to] of related){
    const a=link('',to);
    a.append(icon(key),node('b','',label+' →'),node('span','',desc));
    group.append(a);
  }
  main.append(group);
  if(path===dash+'/settings')q('main form')?.classList.add('v-pane');
  if(path===dash+'/notifications')q('main ol')?.classList.add('v-inbox');
}
const palette=['#6641f6','#1874ff','#00aa54','#ff9715','#e62d34'];
function ring(values,colors,label){
  const box=node('div','v-ring');
  const s=svg('svg',{viewBox:'0 0 120 120','aria-hidden':true});
  let offset=0;
  const total=values.reduce((a,b)=>a+b,0);
  const circle=(color,n)=>svg('circle',{cx:60,cy:60,r:49,fill:'none',stroke:color,'stroke-width':17,pathLength:100,'stroke-dasharray':n+' 100','stroke-dashoffset':-offset,transform:'rotate(-90 60 60)'});
  s.append(circle('#e7eaf5',100));
  if(total)values.forEach((value,i)=>{
    const pct=value*100/total;
    if(value)s.append(circle(colors[i],Math.max(0,pct-.3)));
    offset+=pct;
  });
  box.append(s,node('b','',label));
  return box;
}
function distribution(title,labels,values,colors){
  const panel=node('section','v-card');
  const wrap=node('div','v-split');
  const total=values.reduce((a,b)=>a+b,0);
  // Allocate whole tenths by largest remainder so the displayed shares total exactly 100%.
  const shares=values.map(v=>total?Math.floor(v*1000/total):0);
  if(total){
    const order=values.map((v,i)=>({i,remainder:(v*1000)%total})).sort((a,b)=>b.remainder-a.remainder);
    const missing=1000-shares.reduce((a,b)=>a+b,0);
    order.slice(0,missing).forEach(({i})=>shares[i]++);
  }
  const number=new Intl.NumberFormat(lang,{maximumFractionDigits:1});
  const list=node('div','v-key');
  labels.forEach((l,i)=>{
    const row=node('div','v-row');
    const dot=svg('svg',{width:13,height:13,'aria-hidden':true});
    dot.append(svg('circle',{cx:6.5,cy:6.5,r:6,fill:colors[i]}));
    row.append(dot,node('span','',l),node('b','',values[i]),node('small','',total?number.format(shares[i]/10)+'%':'—'));
    list.append(row);
  });
  wrap.append(ring(values,colors,total),list);
  panel.append(node('h2','',title),wrap);
  return panel;
}
function reportLabel(field,id){
  const label=node('label','',field.getAttribute('aria-label'));
  label.htmlFor=field.id=id;
  label.hidden=true;
  return label;
}
function trend(values,labels,dates,minimum=0,maximum=null,reports=[]){
  const panel=node('section','v-card');
  const head=node('div','v-head');
  head.append(node('h2','',t('Динамика проверок','Динаміка перевірок','Check trends')));
  labels.forEach((txt,i)=>head.append(node('span','v-line'+i,'● '+txt)));
  panel.append(head);
  // SQL timestamps are already UTC. Keep their day even in a different browser time zone.
  const calendar=(date,year)=>{
    const [yyyy,mm,dd]=date.slice(0,10).split('-');
    return lang==='en'?mm+'/'+dd+(year?'/'+yyyy:''):dd+'.'+mm+(year?'.'+yyyy:'');
  };
  const stamp=(date,i)=>{
    if(!reports.length)return date;
    const tied=dates[i-1]===date||dates[i+1]===date;
    const id=reports[i].id.replace(/^0+/,'');
    return calendar(date,true)+' '+date.slice(11,19)+' UTC'+(tied&&id?' · #'+id:'');
  };
  const results=i=>labels.map((label,k)=>label+' '+values[k][i]).join(' · ');
  const openReport=t('Открыть отчёт','Відкрити звіт','Open report')+' → ';
  if(dates.length<2){
    if(dates.length&&reports.length){
      const line=node('div','av-inspect');
      const time=node('time','',stamp(dates[0],0));
      time.dateTime=dates[0].replace(' ','T')+'Z';
      line.append(time,node('output','av-output',results(0)));
      panel.append(line);
      if(reports[0].href)panel.append(link(openReport+reports[0].url,reports[0].href,'av-point-report'));
    }
    panel.append(node('p','v-empty',t('Для сравнения нужны хотя бы два анализа в текущей выборке.','Для порівняння потрібні два аналізи у вибірці.','Select at least two checks to see a trend.')));
    return panel;
  }
  const description=dates.map((date,i)=>stamp(date,i)+' — '+results(i));
  const s=svg('svg',{viewBox:'0 0 620 160',role:'img','aria-label':description.join('. ')});
  const max=maximum??Math.ceil(Math.max(1,...values.flat())/4)*4;
  const y=v=>132-120*(v-minimum)/(max-minimum);
  const text=(a,b,v)=>{
    const el=svg('text',{x:a,y:b,'text-anchor':'middle',fill:'#414365','font-size':12});
    el.textContent=v;s.append(el);
  };
  const sameDay=dates.every(d=>d.slice(0,10)===dates[0].slice(0,10));
  const sameYear=dates.every(d=>d.slice(0,4)===dates[0].slice(0,4));
  const seconds=new Set(dates.map(d=>d.slice(0,16))).size<dates.length;
  const ticks=dates.map(d=>{
    if(!reports.length)return d;
    if(sameDay)return d.slice(11,seconds?19:16);
    return calendar(d,!sameYear);
  });
  const padding=!sameYear&&reports.length?42:34;
  let selected=dates.length-1;
  const draw=width=>{
    s.setAttribute('viewBox','0 0 '+width+' 160');
    s.replaceChildren();
    const x=i=>padding+i*(width-2*padding)/(dates.length-1);
    for(let i=0;i<=4;i++){
      s.append(svg('path',{d:'M32 '+(12+i*30)+'H'+(width-24),stroke:'#e5e7f2'}));
      text(15,16+i*30,minimum+(max-minimum)*(4-i)/4);
    }
    values.forEach((series,k)=>{
      const pts=series.map((v,i)=>x(i)+','+y(v)).join(' ');
      s.append(svg('polygon',{points:x(0)+',132 '+pts+' '+x(series.length-1)+',132',fill:palette[k],opacity:.11}),
        svg('polyline',{points:pts,fill:'none',stroke:palette[k],'stroke-width':2.3}));
      series.forEach((v,i)=>{
        const dot=svg('circle',{cx:x(i),cy:y(v),r:reports.length&&selected===i?5.5:3.4,fill:'white',stroke:palette[k],'stroke-width':2});
        const title=svg('title',{});title.textContent=description[i];
        dot.append(title);s.append(dot);
      });
    });
    const gap=Math.max(...ticks.map(t=>t.length))*7+10;
    const last=ticks.length-1;
    let prev=-Infinity,previousTick;
    ticks.forEach((tick,i)=>{
      if(reports.length&&i!==last&&(tick===previousTick||tick===ticks[last]||x(i)-prev<gap||x(last)-x(i)<gap))return;
      text(x(i),154,tick);
      prev=x(i);
      previousTick=tick;
    });
  };
  draw(620);
  if(reports.length){
    s.classList.add('av-history-plot');
    if(typeof ResizeObserver!=='undefined')new ResizeObserver(([entry])=>{
      const width=Math.round(entry.contentRect.width);
      if(width>100&&width!==s.viewBox.baseVal.width)draw(width);
    }).observe(s);
  }
  panel.tabIndex=0;
  panel.append(s);
  if(!document.body.classList.contains('design-demo')){
    const picker=node('select','av-query');
    picker.setAttribute('aria-label',t('Результат по дате','Результат за датою','Result by date'));
    const readout=node('output','av-output');
    dates.forEach((date,i)=>picker.add(new Option(stamp(date,i),i)));
    const report=node('a','av-point-report');
    const show=i=>{
      selected=i;
      picker.selectedIndex=i;
      report.hidden=!reports[i]?.href;
      if(reports[i]?.href){
        report.href=reports[i].href;
        report.textContent=openReport+reports[i].url;
      }
      readout.textContent=results(i);
      all('circle',s).forEach((el,n)=>el.setAttribute('r',n%dates.length===i?'5.5':'3.4'));
    };
    show(dates.length-1);
    picker.onchange=()=>show(picker.selectedIndex);
    s.onclick=e=>{
      const matrix=s.getScreenCTM();
      if(!matrix)return;
      const x=new DOMPoint(e.clientX,e.clientY).matrixTransform(matrix.inverse()).x;
      const index=Math.round((x-padding)*(dates.length-1)/(s.viewBox.baseVal.width-2*padding));
      show(Math.max(0,Math.min(dates.length-1,index)));
    };
    const line=node('div','av-inspect');
    line.append(reportLabel(picker,"av-report-date"),picker,readout);panel.append(line);
    if(reports.length)panel.append(report);
  }
  return panel;
}
if(document.body.classList.contains('design-demo')&&typeof window.showCabinetDemo==='function'){
  window.showCabinetDemo({main,rail,icon,trend,ring,distribution,node,link,reportHint,opportunity});
  return;
}
// Preserve each screen's GET form, including the explicit confirmation of a project change.
async function projectMenu(){
  const label=t('Добавить проект','Додати проєкт','Add project');
  const choose=t('Выберите проект','Оберіть проєкт','Select project');
  const dashboard=q('#active-project');
  const audit=q('#project-selector');
  const preview=q('form.picker select#project_id');
  let picker=dashboard||audit||preview||q('header.project-bar select[name="project_id"]');
  function autoSwitch(field,dirty,navigate){
    const original=Array.from(field.options).find(o=>o.defaultSelected&&!o.disabled)?.value??field.value;
    let timer;
    const stop=()=>clearTimeout(timer);
    const restore=()=>{
      stop();
      if(field.value===original)return;
      field.value=original;
      field.dispatchEvent(new Event('change',{bubbles:true}));
    };
    // Dashboard and audit have their own pending choice and offline notices.
    const standalone=!dashboard&&!audit;
    if(standalone){
      window.addEventListener('offline',restore);
      window.addEventListener('pageshow',restore);
    }
    field.form?.addEventListener('submit',stop);
    field.addEventListener('keydown',event=>{
      if(event.key!=='Escape'||field.value===original)return;
      event.preventDefault();
      restore();
    });
    window.addEventListener('pagehide',stop);
    field.addEventListener('change',()=>{
      stop();
      const next=field.value;
      if(!next||next===original)return;
      if(standalone&&navigator.onLine===false)return restore();
      if(dirty())return;
      // Allow quick keyboard selection and Escape without navigating through intermediate domains.
      timer=setTimeout(()=>{
        if(field.value!==next||dirty())return;
        if(standalone&&navigator.onLine===false)return restore();
        navigate(next);
      },400);
    });
  }
  // Submit only the server's project picker. It contains the locale and route
  // mode, never the previous project's page, report ID or search filters.
  if(picker?.form && picker.form.method==='get'){
    const form=picker.form;
    const edited=new Set();
    // A tool change reuses the same controls for another in-memory draft.
    // Track field identities only. Never copy the HTML, input data or filenames.
    const draftFields=new Set();
    const trackDraft=field=>{
      const owner=field.form?.id;
      if(!audit||!field.id||!['service-form','saved-analysis-form'].includes(owner))return false;
      const tool=owner==='service-form'?q('#service-select')?.value:'';
      const key=JSON.stringify([owner,q('#selected-url-id')?.value,tool,field.id]);
      const changed=field.type==='file'?field.files.length:field.value!==field.defaultValue;
      if(changed)draftFields.add(key);
      else draftFields.delete(key);
      return true;
    };
    const dirty=()=>draftFields.size>0||
      !document.dispatchEvent(new Event('aiv:before-project-switch',{cancelable:true}))||
      q('#audit-content[aria-busy=true],#project-audit[data-imported]')||
      [...edited].some(field=>field.isConnected && (field.files?.length||
        (field.type!=='file' && field.value!==field.defaultValue)));
    document.addEventListener('input',event=>{
      const field=event.target;
      if(!field.matches('textarea,input[type=text],input[type=url],input[type=file],input:not([type]),input[type=number]')||
        field.form===form||field.closest('dialog'))return;
      // The keyword editor tracks changes against each URL's saved revision.
      if(field.id==='pk-terms'||field.id==='pk-file')return;
      if(!trackDraft(field)&&field.form?.method!=='get')edited.add(field);
    });
    if(audit){
      // Keep the selected tool when the client changes domains from a tool page.
      // Never replay an archived report or copy an old URL into the new project.
      form.addEventListener('formdata',event=>{
        const tool=q('#service-select');
        if(tool?.selectedOptions.length&&new URLSearchParams(location.search).has('focus_service')){
          event.formData.set('focus_service',tool.value);
        }
      });
    }
    autoSwitch(picker,dirty,()=>form.requestSubmit());
  }
  let create=!!q('#create-site');
  if(!dashboard){
    try{
      const response=await fetch(dash+'?project_menu=1&lang='+lang+extra,{cache:'no-store',redirect:'error'});
      if(!response.ok)throw Error();
      const data=await response.json();
      create=data.create;
      const fragment=new DOMParser().parseFromString(data.menu,'text/html');
      const container=node('div','av-account');
      container.append(...fragment.body.children);
      main.prepend(container);
      if(!picker){
        const group=node('div','av-global');
        picker=node('select');
        picker.setAttribute('aria-label',choose);
        picker.add(new Option(choose,'',true,true));
        picker.options[0].disabled=true;
        for(const item of data.projects){
          const active=String(item.id)===project;
          picker.add(new Option(item.hostname,item.id,active,active));
        }
        picker.disabled=!data.projects.length;
        autoSwitch(picker,()=>false,next=>{
          const query=new URLSearchParams({lang,project_id:next});
          if(q('#report-config')&&q('#google-connect')){
            query.set('google','1');
            location.assign(base+'analysis-workspace?'+query+'#google-connect');
          }else location.assign(dash+'?'+query);
        });
        group.append(picker);
        main.prepend(group);
      }else if(audit){
        // Some audit screens include the active domain in addition to a full batch.
        const visible=Array.from(picker.options).filter(o=>o.value);
        while(visible.length>20){
          const index=visible.findLastIndex(o=>!o.selected&&!o.defaultSelected);
          if(index<0)break;
          visible.splice(index,1)[0].remove();
        }
        const ids=new Set(visible.map(o=>o.value));
        for(const item of data.projects){
          if(ids.size>=20)break;
          if(!ids.has(String(item.id))){
            picker.add(new Option(item.hostname,item.id));
            ids.add(String(item.id));
          }
        }
      }
    }catch{
      if(!picker){
        main.prepend(link(choose,dash+'?lang='+lang+'#projects','av-global'));
        return;
      }
    }
  }
  if(preview){
    preview.form.classList.add('av-global');
    q('label',preview.form).classList.add('visually-hidden');
    main.prepend(preview.form);
  }
  const group=picker.closest('label')||picker;
  const row=node('div','av-switch d-flex align-items-center gap-2');
  group.before(row);
  row.append(group);
  picker.classList.add('form-control');
  if(Array.from(picker.options).filter(o=>o.value).length>=20){
    const fields=dashboard?[picker,...all('select#quote-project,select#project_id')]:[picker];
    import('./project-picker.js').then(module=>module.projectSearch(fields,{dash,lang,t,node,icon}))
      .catch(()=>{
        const fallback=link(t('Поиск','Пошук','Search'),dash+'?lang='+lang+extra+'#project-search');
        row.append(fallback);
      });
  }
  if(dashboard){
    const top=q('header.top');
    const form=dashboard.form;
    q('label',form).classList.add('visually-hidden');
    top.insertBefore(form,q('.v-bell',top));
  }
  if(!create)return;
  const add=link('+',dashboard?'#create-site':dash+'?lang='+lang+'#create-site','btn btn-solid av-add');
  add.setAttribute('aria-label',label);
  add.title=label;
  add.append(node('span','d-none md:d-inline',label));
  row.append(add);
  const details=q('.project-tools details:has(input[name=hostname])');
  if(details){
    details.id='av-create';
    add.href='#av-create';
    add.addEventListener('click',e=>{
      e.preventDefault();
      details.open=true;
      q('input[name=hostname]',details).focus();
    });
  }
  if(dashboard){
    const focus=()=>{if(location.hash==='#create-site')q('#hostname')?.focus();};
    window.addEventListener('hashchange',focus);
    focus();
  }
}
// Reuse server links for saved reports and paginated histories.
function languageMenu(){
  if(location.pathname===base+'ai-demo')return;
  const title=t('Язык','Мова','Language');
  const menu=node('details','av-language');
  const current=node('summary','',lang==='uk'?'UA':lang.toUpperCase());
  current.setAttribute('aria-label',title+' · '+current.textContent);
  const list=node(bar?'div':'nav','locale-switch');
  if(bar)list.setAttribute('role','navigation');
  list.setAttribute('aria-label',title);
  const existing=q('nav.locale-switch');
  const audit=q('.analysis-client main>header>nav');
  const oldLinks=all('a[href]',existing||audit||document).filter(a=>
    /^(RU|UA|EN)$/.test(a.textContent.trim())&&a.pathname===location.pathname);
  for(const [code,name] of [['ru','Русский'],['uk','Українська'],['en','English']]){
    const previous=oldLinks.find(a=>a.lang===code||a.textContent.trim()===(code==='uk'?'UA':code.toUpperCase()));
    const url=new URL(location.href);
    url.searchParams.set('lang',code);
    const a=previous||link(name,url.href);
    a.lang=code;
    a.textContent=name;
    if(code===lang)a.setAttribute('aria-current','page');
    list.append(a);
  }
  existing?.remove();
  menu.append(current,list);
  // Page and page-set saves use replaceState without reloading the header.
  // Read the active report again before keyboard, touch or new-tab navigation.
  if(location.pathname===base+'analysis-workspace'&&(q('#workspace-config')||q('#report-config'))){
    const refreshLanguages=()=>{
      const address=new URL(location.href);
      if(address.searchParams.has('code')||address.searchParams.has('access_token'))return;
      for(const anchor of all('a[lang]',list)){
        address.searchParams.set('lang',anchor.lang);
        if(anchor.href!==address.href)anchor.href=address.href;
      }
    };
    menu.addEventListener('toggle',()=>{if(menu.open)refreshLanguages();});
    menu.addEventListener('click',refreshLanguages,true);
    list.addEventListener('focusin',refreshLanguages);
    list.addEventListener('contextmenu',refreshLanguages);
  }
  const top=q('.client-dashboard header.top');
  if(top)top.append(menu);
  else if(audit)audit.append(menu);
  else if(bar&&q('form',bar))q('form',bar).append(menu);
  else if(q('.av-global'))q('.av-global').append(menu);
  else main.prepend(menu);
  document.addEventListener('click',e=>{if(!menu.contains(e.target))menu.open=false;});
  menu.addEventListener('keydown',e=>{
    if(e.key==='Escape'){menu.open=false;current.focus();}
  });
  menu.addEventListener('focusout',e=>{if(e.relatedTarget&&!menu.contains(e.relatedTarget))menu.open=false;});
}
function accountHeader(){
  const top=q('.client-dashboard header.top');
  const controls=q('.av-account')||top;
  if(!controls)return;
  const menu=q('details.account-links',controls);
  if(!menu)return;
  const balance=q('.av-balance',controls);
  balance.prepend(icon('wallet'));
  if(top){
    top.insertBefore(balance,q('.v-bell',top));
    top.classList.add('av-mast');
  }else{
    const bell=link('',account('notifications'),'v-bell');
    bell.setAttribute('aria-label',t('Уведомления','Сповіщення','Notifications'));
    bell.append(icon('bell'));
    menu.before(bell);
    const language=q('.av-language');
    if(language)controls.append(language);
    const mast=node('div','av-mast');
    const global=q('.av-global');
    const audit=q('.project-tools');
    if(bar){
      const form=q('form',bar);
      form.before(mast);
      mast.append(form);
    }else if(audit){
      audit.before(mast);
      mast.append(audit);
    }else if(global){
      global.before(mast);
      mast.append(global);
    }else main.prepend(mast);
    mast.append(controls);
    const toggle=q('button.v-toggle');
    if(toggle)mast.prepend(toggle);
    // Preserve links from older standalone headers once cabinet controls are available.
    const previous=q('body>header');
    if(previous && !previous.contains(mast) && (bar || previous.matches('.top:has(.brand)')) &&
       !q('input,button,select,form,details',previous) && q('a',previous)){
      const trail=node('div','av-backlinks');
      trail.append(...previous.childNodes);
      previous.remove();
      (bar||mast).after(trail);
    }
  }
  const summary=q('summary',menu);
  const profileLinks=q('.av-pop nav',menu);
  // Firefox otherwise inserts a Tab stop for the scroll box ahead of the first link.
  profileLinks.tabIndex=-1;
  const items=all('a',profileLinks);
  const symbols=['people','wallet','settings','check','bell','help'];
  for(const [i,key] of symbols.entries())items[i]?.prepend(icon(key));
  const more=node('button','av-more-links',t('Ещё','Ще','More'));
  more.type='button';
  more.prepend(icon('folder'));
  items[6]?.before(more);
  function expand(show){
    more.setAttribute('aria-expanded',String(show));
    items.slice(6).forEach(a=>a.hidden=!show);
  }
  expand(false);
  more.onclick=()=>expand(more.getAttribute('aria-expanded')!=='true');
  // Tab can leave a partly clipped row in place. Scroll the menu, not the report.
  profileLinks.addEventListener('focusin',({target})=>{
    const row=target.getBoundingClientRect();
    const top=profileLinks.getBoundingClientRect().top+profileLinks.clientTop;
    const bottom=top+profileLinks.clientHeight;
    if(row.top<top)profileLinks.scrollTop+=Math.floor(row.top-top);
    else if(row.bottom>bottom)profileLinks.scrollTop+=Math.ceil(row.bottom-bottom);
  });
  menu.addEventListener('toggle',()=>{
    if(!menu.open)expand(false);
    else if(!profileLinks.contains(document.activeElement))profileLinks.scrollTop=0;
  });
  const dismiss=()=>{menu.open=false;};
  menu.addEventListener('keydown',e=>{
    if(e.key==='Escape'){dismiss();summary.focus();}
  });
  document.addEventListener('click',e=>{if(!menu.contains(e.target))dismiss();});
  menu.addEventListener('focusout',e=>{if(e.relatedTarget&&!menu.contains(e.relatedTarget))dismiss();});
}
projectMenu().then(()=>{languageMenu();accountHeader();});
// Changing input type replaces the select along with the branch-specific fields.
// Capture ownership before the rebuild, then restore only a lost focus on bubbling.
const profileFields=q('#service-profile-fields');
if(profileFields){
  const focusedChanges=new WeakSet();
  profileFields.addEventListener('change',event=>{
    if(event.target.id==='service-input-branch' && document.activeElement===event.target)
      focusedChanges.add(event);
  },true);
  profileFields.addEventListener('change',event=>{
    if(focusedChanges.has(event) && !event.target.isConnected && document.activeElement===document.body)
      q('#service-input-branch',profileFields)?.focus({preventScroll:true});
  });
}
// The shop import is only needed for structured data checks. Keep the standard
// single-file form available when the optional module cannot load.
const servicePicker=q('#service-select');
// A closed native select cannot wrap. Keep the actual control as the focus
// and touch target and give its presentation text as many lines as needed.
if(servicePicker && profileFields){
  const showChoice=select=>{
    if(!select || !select.parentElement.matches('label'))return;
    let value=select.nextElementSibling;
    if(!value?.matches('.av-choice-value')){
      value=node('span','av-choice-value');
      value.setAttribute('aria-hidden','true');
      select.after(value);
      select.parentElement.classList.add('av-wrap-choice');
    }
    const text=select.selectedOptions[0]?.textContent.trim()||'';
    if(value.textContent!==text)value.textContent=text;
  };
  // Keep the native option and the visible value in the same language.
  const branchLabels=new Map([
    ['Предоставленные keyword-наблюдения','Данные по ключевым словам'],
    ['Надані keyword-спостереження','Дані за ключовими словами'],
    ['Импортированные измерения viewport','Загруженные размеры видимой области'],
    ['Імпортовані вимірювання viewport','Завантажені розміри видимої області']
  ]);
  const updateBranch=()=>{
    const branch=q('#service-input-branch',profileFields);
    if(!branch)return;
    for(const option of branch.options){
      const label=branchLabels.get(option.textContent);
      if(label)option.textContent=label;
    }
    showChoice(branch);
  };
  const refreshChoices=()=>{showChoice(servicePicker);updateBranch();};
  new MutationObserver(updateBranch).observe(profileFields,{childList:true});
  servicePicker.addEventListener('input',refreshChoices);
  servicePicker.addEventListener('change',refreshChoices);
  servicePicker.form?.addEventListener('reset',()=>requestAnimationFrame(refreshChoices));
  window.addEventListener('pageshow',refreshChoices);
  refreshChoices();
}
if(servicePicker && q('#intake-form') && document.currentScript?.src){
  const moduleUrl=new URL('service-pages.js',document.currentScript.src);
  const retry=node('button','',t('Загрузить страницы проекта повторно','Завантажити сторінки проєкту повторно','Retry loading project pages'));
  retry.id='retry-project-pages';
  retry.type='button';
  let attempt=0;
  const loadPages=async()=>{
    retry.disabled=true;
    try{
      // Browsers can cache a failed module fetch for the lifetime of the document.
      if(attempt)moduleUrl.searchParams.set('retry',String(attempt));
      attempt++;
      const {mountPages}=await import(moduleUrl.href);
      mountPages(servicePicker,t);
      if(document.activeElement===retry)q('#service-pages-shared summary')?.focus();
      retry.remove();
    }catch{
      retry.disabled=false;
      if(!retry.isConnected)q('#service-form')?.before(retry);
    }
  };
  retry.addEventListener('click',loadPages);
  loadPages();
}
if(servicePicker && q('#service-data-file') && document.currentScript?.src){
  const moduleUrl=new URL('shop-sources.js',document.currentScript.src);
  let loading=false;
  const loadShop=async()=>{
    if(loading||servicePicker.value!=='schema')return;
    loading=true;
    try{const {mountShopSources}=await import(moduleUrl.href);mountShopSources(servicePicker,t);}
    catch{loading=false;}
  };
  servicePicker.addEventListener('change',loadShop);
  loadShop();
}

// Present the same server totals visually. Only draw a ring for disjoint groups.
// A report may be replaced without reloading the page. Match its own title, never
// the current form selection, which may already point to a different service.
// Only the open report's next step belongs in a brief. Keep raw evidence and billing out.
function addReportBrief(root,heading,card){
  if(q('.report-brief',card))return;
  const paragraphs=all(':scope > p',card).filter(p=>!p.querySelector(':scope > strong')&&!p.dataset.briefRole);
  const fieldText=role=>q(':scope > [data-brief-role="'+role+'"]',card)?.textContent.trim();
  const action=fieldText('action')||paragraphs[0]?.textContent.trim();
  if(!action)return;
  const verify=fieldText('verification')||paragraphs[1]?.textContent.trim() || t(
    'Повторите анализ того же URL с тем же источником и сравните показатели за равные периоды.',
    'Повторіть аналіз тієї самої URL-адреси з тим самим джерелом і порівняйте показники за рівні періоди.',
    'Repeat the analysis for the same URL and source. Compare metrics over equal periods.');
  const title=t('Задание исполнителю','Завдання виконавцю','Task brief');
  const wrapper=node('details','report-brief');
  const field=node('textarea');
  field.rows=7;
  field.readOnly=true;
  field.setAttribute('aria-label',title);
  const lines=[heading.textContent,q(':scope > p',root)?.textContent,
    fieldText('problem')||q(':scope > strong',card)?.textContent||q(':scope > p > strong',card)?.textContent,
    t('Что сделать','Що зробити','Action')+' — '+action,
    t('Как проверить','Як перевірити','How to verify')+' — '+verify];
  field.value=lines.filter(Boolean).map(line=>line.replace(/[\r\n\t]+/g,' ').trim()).join('\n');
  const copy=node('button','secondary',t('Скопировать задание','Скопіювати завдання','Copy task'));
  copy.type='button';
  const message=node('span');
  message.setAttribute('role','status');
  copy.addEventListener('click',async()=>{
    message.textContent='';
    try{
      await navigator.clipboard.writeText(field.value);
      message.textContent=t('Скопировано','Скопійовано','Copied');
    }catch{
      if(!field.isConnected||!wrapper.open)return;
      field.focus();
      field.select();
      message.textContent=t('Скопируйте выделенный текст','Скопіюйте виділений текст','Copy the selected text');
    }
  });
  wrapper.append(node('summary','',title),field,copy,message);
  card.append(wrapper);
}
// Keep the metrics shortcut for server-rendered and refreshed reports alike.
function addServiceMeasuresJump(root,card){
  const metrics=q(':scope > dl.metrics',root);
  if(!metrics?.children.length)return;
  metrics.id='service-measures';
  metrics.tabIndex=-1;
  const heading=metrics.previousElementSibling;
  if(heading?.matches('h4,h5')){
    heading.id ||= 'service-measures-title';
    metrics.setAttribute('aria-labelledby',heading.id);
  }
  if(q('a[href="#service-measures"]',card))return;
  const jump=link(t('К показателям ↓','До показників ↓','View metrics ↓'),'#service-measures');
  jump.addEventListener('click',event=>{
    if(event.ctrlKey||event.metaKey||event.shiftKey||event.altKey)return;
    metrics.focus({preventScroll:true});
  });
  card.append(jump);
}
function reviewServiceReport(root){
  const heading=q(':scope > h3',root);
  if(!heading)return;
  const labels={
    content_width:t('Ширина содержимого','Ширина вмісту','Content width'),
    viewport_width:t('Ширина экрана','Ширина екрана','Viewport width'),
    horizontal_overflow:t('Горизонтальная прокрутка','Горизонтальне прокручування','Horizontal overflow'),
    lighthouse_performance:t('Быстродействие Lighthouse','Швидкодія Lighthouse','Lighthouse performance'),
    ctr:t('Доля кликов (CTR)','Частка кліків (CTR)','Click-through rate (CTR)'),
    cls:t('Смещение элементов (CLS)','Зсув елементів (CLS)','Cumulative layout shift (CLS)'),
    inp_ms:t('Отклик на действие (INP)','Відгук на дію (INP)','Interaction to next paint (INP)'),
    lcp_ms:t('Загрузка основного элемента (LCP)','Завантаження основного елемента (LCP)','Largest contentful paint (LCP)'),
    overlap_contexts:t('Пересечения страниц','Перетини сторінок','Overlapping contexts'),
    queries_with_multiple_pages:t('Запросы с несколькими страницами','Запити з кількома сторінками','Queries with multiple pages'),
    configured_rules:t('Настроенные правила','Налаштовані правила','Configured rules'),
    exported_reports:t('Выгруженные отчёты','Експортовані звіти','Exported reports'),
    records:t('Записи','Записи','Records'),
    provided_records:t('Загруженные записи','Завантажені записи','Imported records'),
    unique_normalized_urls:t('Уникальные URL после обработки','Унікальні URL після обробки','Unique normalized URLs'),
    observed_duplicate_occurrences:t('Повторные вхождения URL','Повторні входження URL','Duplicate URL occurrences'),
    observed_duplicate_url_groups:t('Группы дубликатов URL','Групи дублікатів URL','Duplicate URL groups')
  };
  // The same missing-period notice can describe both the date and reliability.
  for(const note of all('dl.metrics dd > small',root)){
    const parts=note.textContent.split(' · ');
    if(!note.childElementCount && parts.length===3 && parts[0] && parts[0]===parts[2]){
      note.textContent=parts.slice(1).join(' · ');
    }
  }
  for(const caption of all('dl.metrics dt',root)){
    const key=caption.textContent.trim();
    if(Object.hasOwn(labels,key))caption.textContent=labels[key];
  }
  const empty=q('dl.metrics:not(:has(dt))',root);
  if(empty&&!q('.av-missing-values',root)){
    empty.after(node('p','av-missing-values',t(
      'Нет числовых показателей. Проверьте, какие данные вы передали для анализа.',
      'Немає числових показників. Перевірте, які дані ви передали для аналізу.',
      'No numeric metrics. Check the data supplied for analysis.')));
  }
  const guide=q('.service-next',root);
  if(guide){addServiceMeasuresJump(root,guide);return addReportBrief(root,heading,guide);}
  const steps={
    keyword_research:t('Выберите группу близких запросов. Сверьте регион и период, затем назначьте группе целевую страницу.',
      'Виберіть групу схожих запитів. Звірте регіон і період, а потім призначте групі цільову сторінку.',
      'Pick a group of related queries. Check the region and dates, then choose a target page for the group.'),
    cannibalization:t('Сравните страницы по одному запросу в одной стране и на одном устройстве. Объединяйте страницы только при совпадении цели поиска.',
      'Порівняйте сторінки за одним запитом у тій самій країні й на тому самому пристрої. Об’єднуйте сторінки лише за однакової мети пошуку.',
      'Compare pages for the same query, country and device. Only consider merging pages that serve the same search intent.'),
    seo_copilot:t('Откройте исходный отчёт и сверьте совет с данными страницы. После одной правки повторите проверку того же URL.',
      'Відкрийте вихідний звіт і звірте пораду з даними сторінки. Після однієї зміни повторіть перевірку цієї URL-адреси.',
      'Check the advice against the original page report. Make one change and check the same URL again.'),
    revenue_attribution:t('Сверьте валюту, модель и сумму заказов. Проверьте, что распределённые доли в сумме дают исходную выручку.',
      'Звірте валюту, модель і суму замовлень. Перевірте, що розподілені частки в сумі дають вихідний дохід.',
      'Check the currency, attribution model and order total. The allocated shares should add up to the original revenue.')
  };
  const name=heading.textContent.split(' · ').slice(1).join(' · ').trim();
  const matches=all('#service-filter select[name=service] option').filter(o=>o.textContent.trim()===name);
  if(matches.length!==1||!Object.hasOwn(steps,matches[0].value))return;
  const card=node('section','service-next');
  card.append(node('h4','',t('Следующий шаг','Наступний крок','Next step')),node('p','',steps[matches[0].value]));
  const metrics=q('dl.metrics',root);
  addServiceMeasuresJump(root,card);
  const anchor=q('.service-about',root)||metrics?.previousElementSibling;
  if(anchor){
    addReportBrief(root,heading,card);
    anchor.before(card);
  }
}

// Let keyboard users scroll expanded evidence without adding stops to short snippets.
const serviceContent=q('#service-content');
if(serviceContent){
  // Direct report links may lack a fragment. The heading also gets its ID
  // after parsing, so native fragment navigation alone can miss it in WebKit.
  const opensReport=()=>location.hash==='#service-heading'||
    ((!location.hash||location.hash==='#service-content')&&new URLSearchParams(location.search).has('service_report_id'));
  if(opensReport()){
    window.addEventListener('pageshow',event=>{
      if(event.persisted||performance.getEntriesByType('navigation')[0]?.type==='back_forward'||!opensReport())return;
      if(document.activeElement===document.body||document.activeElement===serviceContent){
        q('#service-heading',serviceContent)?.focus();
      }
    },{once:true});
  }
  // Both saved and newly rendered checks use the workspace's translated
  // status line. Only decorate exact known labels, leaving other rows intact.
  const config=q('#workspace-config');
  const prefixes=new Map();
  if(config){
    const {factor_presentation:fp,service_text:labels}=JSON.parse(config.textContent);
    for(const state of ['NOT_MEASURED','OBSERVED','NEEDS_REVIEW']){
      if(fp?.states?.[state]&&labels?.status_label&&labels?.severity){
        const label=labels.status_label+': '+fp.states[state];
        prefixes.set(label+' · '+labels.severity+': ',{state,label});
      }
    }
  }
  const renderReview=()=>{
    reviewServiceReport(serviceContent);
    if(!prefixes.size)return;
    for(const line of all('.service-evidence .evidence-item > h5 + p:not([data-factor-state])',serviceContent)){
      const text=line.textContent;
      for(const [prefix,{state,label}] of prefixes){
        if(!text.startsWith(prefix))continue;
        line.dataset.factorState=state;
        if(state!=='NEEDS_REVIEW')line.textContent=label;
        break;
      }
    }
  };
  renderReview();
  new MutationObserver(renderReview).observe(serviceContent,{childList:true});
  let pending=0;
  const refreshEvidence=()=>{
    if(pending)return;
    pending=requestAnimationFrame(()=>{
      pending=0;
      const blocks=all('.service-evidence pre',serviceContent);
      const scrollable=blocks.map(el=>el.clientHeight>0&&
        (el.scrollHeight>el.clientHeight+1||el.scrollWidth>el.clientWidth+1));
      blocks.forEach((el,i)=>{
        if(scrollable[i]){
          el.tabIndex=0;
          el.setAttribute('role','group');
          el.setAttribute('aria-label',t('Данные проверки с прокруткой','Дані перевірки з прокручуванням','Scrollable check details'));
        }else if(el.hasAttribute('tabindex')){
          el.removeAttribute('tabindex');
          el.removeAttribute('role');
          el.removeAttribute('aria-label');
        }
      });
    });
  };
  serviceContent.addEventListener('toggle',refreshEvidence,true);
  window.addEventListener('resize',refreshEvidence);
  new MutationObserver(refreshEvidence).observe(serviceContent,{childList:true,subtree:true});
  refreshEvidence();
}
function reportVisuals(){
  const stats=q('.v-site .metrics,.study-client .v-facts');
  if(stats){
    const icons=stats.matches('.signal-stats')?['doc','alert','compare','trend','fall']:
      stats.matches('.plan-stats')?['doc','search','rank','clock','check']:['folder','rank','alert','clock'];
    Array.from(stats.children).forEach((card,i)=>{
      if(!icons[i])return;
      const mark=node('span','report-mark');
      mark.append(icon(icons[i]));
      card.prepend(mark);
    });
  }
  const plot=q('.overview-plot');
  if(!plot)return;
  const heading=q('h2',plot);
  heading.prepend(icon('rank'));
  const lines=all('.overview-line',plot);
  if(!lines.length)return;
  const tip=q('.overview-tip');
  const focus=q('.study-focus',tip);
  if(focus){
    const data=q('b',focus);
    if(data)data.prepend(icon('search'));
  }
  const suggestion=q('p',tip);
  if(suggestion)suggestion.prepend(icon('star'));
  const counts=lines.map(line=>Number(q('progress',line).value));
  const total=counts.reduce((sum,v)=>sum+v,0);
  if(!q('.v-site .signal-stats,.study-client .v-facts')||lines.length<2||
      !total||total!==q('progress',plot).max||q('small',plot))return;
  const colors=lines[0].classList.contains('better')?['#0bb47f','#ee4768','#3982ff','#a6b2cb']:['#7745f6','#16a4cc'];
  if(lines.length>colors.length)return;
  const chart=ring(counts,colors,total);
  chart.setAttribute('aria-hidden','true');
  q('b',chart).append(node('small','',t('всего','усього','total')));
  const grid=node('div','report-composition');
  const legend=node('div','report-legend');
  legend.append(...lines);
  grid.append(chart,legend);
  heading.after(grid);
}
reportVisuals();
if(document.body.classList.contains('v-site'))document.addEventListener('aiv-site-updated',reportVisuals);
// Keep transactional screens recognisable without changing their form controls.
const screenIcon={
  settings:'settings','account-security':'settings',support:'help',notifications:'bell',
  wallet:'wallet',transactions:'wallet','project-archives':'folder','project-history':'clock',
  'seo-action-workspace':'check','large-datasets':'doc','local-page-workspace':'search',
  'seo-preview':'search','ai-demo':'star','seo-reports':'doc','project-seo-comparison':'compare',
  'project-delete':'alert','account-delete':'alert'
}[path.split('/').pop()];
const heading=q('h1',main);
if(screenIcon&&heading){
  main.classList.add('v-subpage');
  const badge=node('span','report-mark');
  badge.append(icon(screenIcon));
  heading.prepend(badge);
  if(screenIcon==='alert')badge.classList.add('v-warning');
}
const wordmark=q('body>aside a.brand');
if(wordmark&&!q('.v-logo',wordmark))wordmark.prepend(node('span','v-logo'));
const summary=q('.client-dashboard .summary');
let reportPair,userChartVisibility;
function drawReportCharts(){
  const rows=all('#recent-reports tbody tr').filter(r=>r.cells.length>=6).map(r=>({
    href:q('a[href*="seo-preview?"]',r)?.href,
    id:(r.dataset.checkId||'').padStart(20,'0'),url:r.cells[0].textContent,date:r.cells[1].textContent,issues:Number(r.cells[2].textContent),passed:Number(r.cells[3].textContent)
  })).filter(r=>Number.isFinite(r.issues+r.passed));
  const ordered=rows.slice().sort((a,b)=>a.date.localeCompare(b.date)||a.id.localeCompare(b.id));
  const passed=rows.reduce((n,r)=>n+r.passed,0), issues=rows.reduce((n,r)=>n+r.issues,0);
  const names=[t('Пройдено','Пройдено','Passed'),t('Проблемы','Проблеми','Issues')];
  const previous=q('.v-rate',summary);
  if(previous){
    previous.textContent=passed+issues?Math.round(passed*100/(passed+issues))+'%':'—';
    for(const spark of all('.v-spark',summary))spark.remove();
    const selector=q('.av-history-select');
    if(selector){
      selector.options.length=1;
      for(const r of rows)if(r.href)selector.add(new Option(r.url+' · '+r.date,r.href));
      selector.onchange();
    }
  }else{
  const metric=node('section','metric');
  metric.append(node('span','',t('Успешные проверки','Успішні перевірки','Checks passed')),
    node('b','v-rate',passed+issues?Math.round(passed*100/(passed+issues))+'%':'—'),
    node('small','',t('На странице истории','На сторінці історії','Current history page')));
  summary.append(metric);
  all('.metric',summary).forEach((m,i)=>q('span',m).prepend(icon(['folder','trend','doc','rank'][i])));
  }
  if(reportPair){
    if(!reportPair.dataset.empty)userChartVisibility=reportPair.hidden;
    reportPair.replaceChildren();
    reportPair.hidden=!rows.length||!!userChartVisibility;
    reportPair.dataset.empty=rows.length?'':'1';
  }
  if(rows.length){
    if(ordered.length>1){
      const runs=ordered.map((r,i)=>i+1);
      const pages=new Set();
      const unique=ordered.map(r=>pages.add(r.url).size);
      const rates=ordered.map(r=>r.passed+r.issues?r.passed/(r.passed+r.issues):null);
      for(const [j,series] of [runs,unique,rates].entries()){
        if(series.includes(null))continue;
        const chart=svg('svg',{viewBox:'0 0 120 30',class:'v-spark','aria-hidden':true,preserveAspectRatio:'none'});
        const points=series.map((v,i)=>i*120/(series.length-1)+','+(28-25*v/Math.max(...series,1))).join(' ');
        const color=palette[j];
        chart.append(svg('polygon',{points:'0,30 '+points+' 120,30',fill:color,opacity:.12}),svg('polyline',{points,fill:'none',stroke:color,'stroke-width':2}));
        const info=all('.metric small',summary)[j+1];
        info.append(chart);
        info.title=[t('Накоплено анализов','Накопичено аналізів','Cumulative analyses'),t('Уникальные URL','Унікальні URL','Unique URLs'),t('Доля пройденных проверок','Частка успішних перевірок','Pass rate')][j];
      }
    }
    const pair=reportPair||node('div','v-pair');
    pair.append(trend([ordered.map(r=>r.passed),ordered.map(r=>r.issues)],names,ordered.map(r=>r.date),0,null,ordered),
      distribution(t('Результаты проверок','Результати перевірок','Check results'),names,[passed,issues],[palette[0],palette[3]]));
    if(!reportPair){
      reportPair=pair;
    const scope=link(t('По текущей странице истории · Изменить фильтры →','За сторінкою історії · Змінити фільтри →','Current history page · Edit filters →'),'#recent-reports','v-scope');
    summary.after(scope,pair);
    }
  }
}
if(summary)drawReportCharts();
// Short definitions stay next to the data, including in keyboard-only use.
function explain(target,notes){
  if(!target)return;
  const box=node('details','v-guide');
  box.append(node('summary','',t('Как читать показатели','Як читати показники','How to read these numbers')));
  for(const note of notes)box.append(node('p','',note));
  target.after(box);
}
explain(q('.client-dashboard .summary'),[
  t('Проекты — доступные вам сайты. Анализы — все сохранённые проверки выбранного сайта, включая повторы. Адреса страниц (URL) считаются отдельно.',
    'Проєкти — доступні вам сайти. Аналізи — усі збережені перевірки вибраного сайту з повторами. Адреси сторінок (URL) рахуємо окремо.',
    'Projects are sites you can access. Analyses include repeat checks on this site. Page addresses (URLs) are counted separately.'),
  t('Успешные проверки — доля пройденных проверок среди успешных и проблемных. Графики и процент зависят от фильтров и страницы истории. Прочерк означает, что данных пока недостаточно.',
    'Успішні перевірки — частка пройдених серед успішних і проблемних. Графіки й відсоток залежать від фільтрів і сторінки історії. Риска означає брак даних.',
    'Pass rate divides passed checks by passed checks plus issues. Charts and rate reflect the visible history page and filters. A dash means insufficient data.'),
  t('Оценка HTML — средний балл последних проверок кода опубликованных страниц. Рядом показано, сколько страниц учтено. Балл не предсказывает позицию в Google.',
    'Оцінка HTML — середній бал останніх перевірок коду опублікованих сторінок. Поруч вказано кількість оцінених сторінок. Бал не прогнозує позицію в Google.',
    'HTML score averages the latest eligible live page scores. Coverage shows how many pages contributed. The score does not predict Google ranking.')
]);
explain(q('.study-client .v-facts'),[t('Источник показывает, откуда взяты данные. Результаты — найденные записи. Дробь показывает, сколько из них нужно проверить. В истории можно выбрать другую версию.',
  'Джерело показує походження даних. Результати — знайдені записи. Дріб показує, скільки з них варто перевірити. В історії можна вибрати іншу версію.',
  'Source shows where the data came from. Results count records. The fraction shows how many need review. Choose another version in history.')]);
explain(q('.v-site .signal-stats'),[t('Строки — записи в отчёте. Сравнение возможно только при наличии сопоставимых наблюдений. Улучшения и ухудшения показывают направление изменения, но не его причину.',
  'Рядки — записи звіту. Для порівняння потрібні зіставні спостереження. Покращення й погіршення показують напрямок зміни, але не її причину.',
  'Rows count records. Comparisons need comparable observations. Improvements and declines show direction only, not cause.')]);
explain(q('.v-site .plan-stats'),[t('Для страниц без проверки нужен первый аудит. Открытые задачи требуют работы, у просроченных уже прошла дата выполнения. Подтверждённые исправления прошли повторную проверку.',
  'Неперевіреним сторінкам потрібен аудит. Відкриті завдання потребують роботи, у прострочених минув термін. Підтверджені виправлення пройшли повторну перевірку.',
  'Unchecked pages need an audit. Open tasks need work. Overdue tasks have passed their due date. Verified fixes passed a recheck.')]);
// Persistent presentation preferences never include project names, filters or report content.
function preference(key,initial=true){
  try{return localStorage.getItem('av.ui.'+key)===null?initial:localStorage.getItem('av.ui.'+key)==='1';}
  catch{return initial;}
}
function choice(box,label,key,apply){
  const line=node('label'),cb=node('input');
  cb.type='checkbox';
  cb.checked=preference(key);
  line.append(cb,document.createTextNode(label));
  box.append(line);
  const update=()=>apply(cb.checked);
  cb.onchange=()=>{
    try{localStorage.setItem('av.ui.'+key,cb.checked?'1':'0');}catch{}
    update();
  };
  update();
}
function menuOptions(title){
  const d=node('details','av-options');
  d.append(node('summary','',title));
  return d;
}
function projectKpis(){
  const data=JSON.parse(summary.dataset.observations||'{}');
  const board=node('section','av-kpis');
  const head=q('.cr-lead');
  const grade=q('.project-grade');
  if(!head||!grade)return;
  const finder=q('#project-search'), picker=q('#active-project');
  if(finder&&picker&&Number(picker.dataset.projectCount??picker.options.length-1)<=20&&!q('.clear-search',finder)&&location.pathname!==dash+'/projects'){
    const more=menuOptions(t('Поиск по домену','Пошук за доменом','Search domains'));
    more.classList.add('av-find');
    q('.cr-tools').append(more);more.append(finder);
    const reveal=()=>{if(location.hash==='#project-search')more.open=true;};
    reveal();window.addEventListener('hashchange',reveal);
  }
  board.setAttribute('aria-label',t('Показатели проекта','Показники проєкту','Project performance'));
  const subtitle=q('.intro p:last-child',head);
  if(subtitle)subtitle.textContent=t('Сравните последние измерения и выберите, что исправить сегодня.','Порівняйте останні виміри й виберіть, що виправити сьогодні.','Review the latest measurements and choose what to fix today.');
  const definitions=[
    [0,'check',t('SEO · HTML','SEO · HTML','SEO · HTML'),'#recent-reports',t('Среднее последних проверок URL','Середнє останніх перевірок URL','Average of latest URL checks')],
    [105,'star',t('Упоминания в ИИ','Згадки в ШІ','AI mentions'),'&research=74&view=site',t('Доля ответов с упоминанием','Частка відповідей зі згадкою','Share of answers mentioning you')],
    [109,'trend',t('Визиты','Візити','Visits'),'&research=87&view=site',t('Сумма визитов по URL','Сума візитів за URL','Visits across URLs')],
    [14,'rank',t('Средняя позиция','Середня позиція','Average rank'),'&research=44&view=site',t('Ближе к 1 — лучше','Ближче до 1 — краще','Closer to 1 is better')],
    [15,'wallet',t('Заказы','Замовлення','Orders'),'&study=15#import',t('Уникальные транзакции','Унікальні транзакції','Distinct transactions')]
  ];
  for(const [kind,key,label,href,help] of definitions){
    const card=link('',kind?workspace+href:href,'av-kpi');
    const cap=node('span','av-label',label);
    cap.prepend(icon(key));
    const points=Object.entries(data[kind]||{}).filter(([date,v])=>/^\d{4}-\d\d-\d\d$/.test(date)&&Number.isFinite(v));
    const fmt=v=>v.toLocaleString(lang,{maximumFractionDigits:1});
    const value=node('b','av-value');
    const foot=node('small');
    card.title=help;
    if(!kind){
      value.textContent=q('.check-score',grade)?.textContent||'—';
      foot.textContent=q('small',grade)?.textContent||t('Проверить URL','Перевірити URL','Check URLs');
      if(!q('small',grade)&&project)card.href=q('.av-url a:last-child')?.href||workspace+'#page-intake';
      grade.hidden=true;
    }else if(points.length){
      const [[date,v]]=points;
      value.textContent=fmt(v)+(kind===105?'%':'');
      foot.textContent=t('Импорт','Імпорт','Import')+' · '+date;
      if(points.length>1){
        const delta=Math.round((v-points[1][1])*10)/10;
        const good=kind===14?delta<0:delta>0;
        const change=node('span',delta?(good?'av-up':'av-down'):'', (delta>0?'↑ ':delta<0?'↓ ':'= ')+fmt(Math.abs(delta))+(kind===105?t(' п.п.',' в.п.',' pp'):''));
        value.append(change);
        card.title+=' · '+points[1][0]+' → '+date;
        const series=points.map(p=>p[1]).reverse();
        const max=Math.max(...series),min=Math.min(...series);
        const chart=svg('svg',{viewBox:'0 0 120 24','aria-hidden':'true',class:'av-spark'});
        chart.append(svg('polyline',{points:series.map((v,i)=>i*120/(series.length-1)+','+(max===min?12:2+20*(kind===14?v-min:max-v)/(max-min))).join(' '),fill:'none',stroke:'currentColor','stroke-width':2}));
        card.append(chart);
      }
    }else{
      value.textContent='—';
      foot.textContent=data[kind]?.invalid?t('Проверить импорт','Перевірити імпорт','Review import'):t('Добавить данные →','Додати дані →','Add data →');
    }
    card.prepend(cap,value,foot);
    board.append(card);
  }
  head.after(board);
  const guide=menuOptions(t('Источники и сравнение','Джерела й порівняння','Sources and comparison'));
  const description=node('div','av-source');
  for(const [kind,,label,,help] of definitions){
    const text=node('p');
    const values=Object.entries(data[kind]||{}).filter(([,n])=>Number.isFinite(n));
    text.append(node('b','',label+' · '),help);
    if(values.length)text.append(node('small','',values.map(([d,v])=>d+' · '+v).join('  /  ')));
    description.append(text);
  }
  guide.append(node('p','',t('Для каждого импорта показан последний день. Изменение — к предыдущему дню при том же наборе наблюдений. Прочерк означает отсутствие измерения.','Для кожного імпорту показано останній день. Зміна за добу для тих самих спостережень. Риска означає відсутність виміру.','Each import uses its latest day. Changes compare consecutive days with matching coverage. A dash means no measurement.')),description);
  board.after(guide);
  const tabs=node('nav','av-sections');
  tabs.setAttribute('aria-label',t('Разделы аудита','Розділи аудиту','Audit sections'));
  for(const [name,target] of [
    [t('Обзор','Огляд','Overview'),'#av-start'],['SEO',workspace+'#project-audit'],['AI / GEO',workspace+'&research=74&view=site'],
    [t('Трафик','Трафік','Traffic'),workspace+'&google=1'],[t('Ссылки','Посилання','Backlinks'),workspace+'&research=60&view=site'],
    [t('Конкуренты','Конкуренти','Competitors'),workspace+'&research=47&view=site'],[t('Страницы','Сторінки','Pages'),'#recent-reports'],
    [t('План','План','Plan'),base+'seo-action-workspace?lang='+lang+'&project_id='+project+'&plan=1']
  ])tabs.append(link(name,target));
  board.id='av-start';
  const localTab=()=>{
    for(const a of tabs.children)a.removeAttribute('aria-current');
    const selected=[...tabs.children].find(a=>a.getAttribute('href')===location.hash);
    (selected||tabs.firstChild).setAttribute('aria-current','location');
  };
  localTab();window.addEventListener('hashchange',localTab);
  guide.after(tabs);
  const today=q('.v-today'), pair=q('.v-pair:not(.v-equal)'), scope=q('.v-scope');
  const lists=q('#project-highlights');
  if(lists){
    for(const a of all('.v-row',lists))a.prepend(icon(a.closest('section').matches(':first-child')?'doc':'search'));
  }
  if(today&&(lists||pair)){
    const row=node('div','av-options-row');
    tabs.after(row);
    row.after(today);
    if(pair)row.after(pair);
    const overview=q('#project-overview');
    if(overview)tabs.after(overview);
    if(lists)today.after(lists);
    const options=menuOptions(t('Настроить обзор','Налаштувати огляд','Customize overview'));
    const inputs=node('div','av-choices');
    options.append(inputs);
    if(pair)choice(inputs,t('Графики','Графіки','Charts'),'graphs',v=>{pair.hidden=!v;});
    if(lists)choice(inputs,t('Списки страниц','Списки сторінок','Page lists'),'lists',v=>{lists.hidden=!v;});
    if(!scope){
      row.append(link(t('Изменить фильтры истории →','Змінити фільтри історії →','Edit history filters →'),'#recent-reports','v-scope'),options);
      return;
    }
    const selector=node('select','av-history-select');
    const caption=t('Страницы в выборке','Сторінки у вибірці','Pages in selection');
    selector.setAttribute('aria-label',caption);
    selector.add(new Option(caption,''));
    for(const tr of all('#recent-reports tbody tr')){
      const a=q('a',tr);
      if(!a||tr.cells.length<2)continue;
      selector.add(new Option(tr.cells[0].textContent+' · '+tr.cells[1].textContent,a.href));
    }
    const go=link(t('Открыть отчёт','Відкрити звіт','Open report'),'#recent-reports');
    go.hidden=true;
    selector.onchange=()=>{go.hidden=!selector.value;go.href=selector.value||'#recent-reports';};
    row.append(scope,reportLabel(selector,"av-report-page"),selector,go,options);
  }
}
// Retain only positional preferences for a known report type. Headers can contain customer domains.
function columnMenu(table,key,history=false){
  const head=table.tHead;
  if(!head||head.rows.length!==1||!table.tBodies.length)return null;
  const headers=[...head.rows[0].cells];
  const rows=[...table.rows];
  if(headers.length<3||rows.length<2||rows.some(r=>r.cells.length!==headers.length||
    [...r.cells].some(c=>c.colSpan!==1||c.rowSpan!==1)))return null;
  const opts=menuOptions(t('Столбцы','Стовпці','Columns'));
  const controls=node('div','av-choices');
  const count=node('small','av-count');
  const reset=node('button','secondary',t('Показать все столбцы','Показати всі стовпці','Show all columns'));
  reset.type='button';
  const refresh=()=>{
    const visible=headers.filter(h=>!h.hidden).length;
    count.textContent=visible+' / '+headers.length;
    reset.disabled=visible===headers.length;
  };
  headers.forEach((th,i)=>{
    const label=th.textContent.trim().replace(/\s*[↑↓↕]$/,'');
    if(!i||!label||th.hidden||(history&&i===headers.length-1))return;
    if(rows.some(r=>q('input,button,select,textarea,form,details',r.cells[i])))return;
    choice(controls,label,key+'.'+i,visible=>{
      for(const row of rows)row.cells[i].hidden=!visible;
      refresh();
    });
  });
  if(!controls.children.length)return null;
  reset.onclick=()=>{
    for(const input of all('input:not(:checked)',controls)){
      input.checked=true;
      input.onchange();
    }
    q('summary',opts).focus();
  };
  q('summary',opts).append(count);
  controls.append(reset);
  opts.append(controls);
  return opts;
}
function workspaceColumns(){
  const params=new URLSearchParams(location.search);
  const field=params.has('research')?'research':'study';
  const id=params.get(field);
  if(!/^\d{1,3}$/.test(id||''))return;
  all('table',main).forEach((table,i)=>{
    if(table.closest('#recent-reports,#study-grid,form')||!table.tHead)return;
    const control=columnMenu(table,field+'.'+id+'.'+i+'.'+table.tHead.rows[0]?.cells.length);
    if(!control)return;
    const anchor=table.closest('.scroll,.table-scroll,.page-scroll')||
      (table.parentElement.childElementCount===1&&table.parentElement.tagName==='DIV'?table.parentElement:table);
    control.classList.add('av-table-options');
    // Keep export and the scrollable table adjacent in the keyboard sequence.
    const toolbar=table.closest('#report-results')?.querySelector('#download')?.parentElement;
    (toolbar||anchor).before(control);
  });
}
workspaceColumns();
if(document.body.classList.contains('v-site'))document.addEventListener('aiv-site-updated',()=>{
  for(const control of all('.av-table-options',main))control.remove();
  workspaceColumns();
});
function reportControls(){
  const section=q('#recent-reports'),form=section&&q('form',section);
  if(!form||!form.elements.report_from)return;
  const quick=node('div','av-presets');
  const fixed=link(t('С проблемами','З проблемами','With issues'),'');
  const presets=[7,30,90].map(days=>{
    const a=link(days+t(' дней',' днів',' days'),'');
    quick.append(a);
    return [a,days];
  });
  presets.push([fixed,0]);
  quick.append(fixed);
  form.after(quick);
  const from=form.elements.report_from,to=form.elements.report_to;
  const updatePresets=()=>{
    const url=new URL(form.action);
    url.search=new URLSearchParams(new FormData(form)).toString();
    for(const key of ['report_page','report_blocks'])url.searchParams.delete(key);
    for(const [a,days] of presets){
      const target=new URL(url);
      if(days){
        const end=new Date();
        target.searchParams.set('report_to',end.toISOString().slice(0,10));
        end.setUTCDate(end.getUTCDate()-days+1);
        target.searchParams.set('report_from',end.toISOString().slice(0,10));
      }else target.searchParams.set('report_status','issues');
      a.href=target.href;
    }
    const reversed=from.value&&to.value&&from.value>to.value;
    to.setCustomValidity(reversed?t('Конец периода должен быть не раньше начала.',
      'Кінець періоду має бути не раніше початку.','End date must be on or after the start date.'):'');
    fixed.hidden=!!reversed;
  };
  form.addEventListener('input',updatePresets);
  window.addEventListener('pageshow',updatePresets);
  updatePresets();
  const saved=menuOptions(t('Запомнить фильтры','Запам’ятати фільтри','Save filters'));
  const controls=node('div','av-choices');
  saved.append(controls);
  const key='av.history.'+project;
  const keep=node('button','secondary',t('Сохранить на вкладке','Зберегти у вкладці','Save in tab'));
  keep.type='button';
  const note=node('span','');
  note.setAttribute('aria-live','polite');
  const restore=()=>{
    try{
      const fields=JSON.parse(sessionStorage.getItem(key)||'null');
      if(!fields)return;
      const result=new URL(form.action);
      result.search=new URLSearchParams(new FormData(form)).toString();
      for(const [name,value] of Object.entries(fields))if(['report_status','report_sort','report_from','report_to'].includes(name))result.searchParams.set(name,value);
      for(const key of ['report_url','report_page','report_blocks'])result.searchParams.delete(key);
      const a=link(t('Применить сохранённые','Застосувати збережені','Apply saved filters'),result.href,'av-restore');
      q('.av-restore',controls)?.remove();
      controls.append(a);forget.hidden=false;
    }catch{}
  };
  const forget=node('button','secondary',t('Забыть фильтры','Забути фільтри','Forget filters'));
  forget.type='button';
  forget.onclick=()=>{
    try{
      sessionStorage.removeItem(key);
      q('.av-restore',controls)?.remove();
      forget.hidden=true;
      keep.focus();
      note.textContent=t('Фильтры удалены','Фільтри видалено','Saved filters cleared');
    }catch{note.textContent=t('Хранилище недоступно','Сховище недоступне','Storage unavailable');}
  };
  keep.onclick=()=>{
    if(!form.reportValidity())return;
    try{
      const fields={};
      for(const k of ['report_status','report_sort','report_from','report_to'])fields[k]=form.elements[k].value;
      sessionStorage.setItem(key,JSON.stringify(fields));
      restore();
      note.textContent=t('Сохранено','Збережено','Saved');
    }catch{note.textContent=t('Хранилище недоступно','Сховище недоступне','Storage unavailable');}
  };
  controls.append(node('small','',t('Статус, порядок и даты без URL','Статус, порядок і дати без URL','Status, order and dates only')),keep,note);
  forget.hidden=true;
  controls.append(forget);
  restore();
  form.after(saved);
  let results=q('[data-recent-results]',section);
  let choices,revision=0,timer,controller;
  function columns(){
    choices?.remove();
    const grid=q('table',results);
    choices=grid&&columnMenu(grid,'history',true);
    if(choices)quick.append(choices);
  }
  if(!results)return;
  columns();
  if(!window.AbortController||!window.fetch)return;
  const feedback=node('div','av-report-feedback');
  feedback.setAttribute('aria-live','polite');
  results.before(feedback);
  const fields=['report_url','report_from','report_to','report_sort','report_status','report_page'];
  const filterKey=params=>JSON.stringify(fields.slice(0,-1).map(key=>params.get(key)));
  let applied=filterKey(new URLSearchParams(new FormData(form)));
  // Show all appended checks, but restore at most five batches per MySQL request.
  function reportWindow(grid,params){
    const rows=all('tbody tr',grid);
    if(rows.length<=20)return;
    const first=Number(grid.dataset.reportPage),last=first+Math.ceil(rows.length/20)-1;
    const start=Math.max(first,last-4),blocks=last-start+1;
    const range=q('nav [aria-current=page]',grid);
    if(range)range.textContent=first+'–'+last+' / '+Math.ceil(Number(grid.dataset.total)/20);
    if(params){
      params.set('report_page',String(start));
      params.set('report_blocks',String(blocks));
    }
    for(const row of rows.slice((start-first)*20)){
      for(const anchor of all('a[href]',row)){
        const target=new URL(anchor.href);
        if(target.origin!==location.origin||!target.searchParams.has('check_id'))continue;
        target.searchParams.set('report_page',String(start));
        target.searchParams.set('report_blocks',String(blocks));
        anchor.href=target.href;
      }
    }
  }
  reportWindow(results);
  function remember(params){
    const apply=url=>{
      for(const field of [...fields,'report_blocks']){
        url.searchParams.delete('keep_'+field);
        url.searchParams.delete(field);
        if(params.get(field))url.searchParams.set(field,params.get(field));
      }
      return url;
    };
    history.replaceState(history.state,'',apply(new URL(location.href)));
    for(const anchor of all('.locale-switch a[href]')){
      const target=new URL(anchor.href);
      if(target.origin===location.origin&&target.pathname===location.pathname)anchor.href=apply(target).href;
    }
    const other=q('#service-history-filter');
    if(!other)return;
    for(const field of [...fields,'report_blocks']){
      const name='keep_'+field;
      const input=other.elements.namedItem(name);
      if(!params.get(field)){input?.remove();continue;}
      const item=input||node('input');
      item.type='hidden';item.name=name;item.value=params.get(field);
      if(!input)other.append(item);
    }
  }
  function cancel(){
    ++revision;
    clearTimeout(timer);timer=null;
    controller?.abort();
    results.removeAttribute('aria-busy');
    feedback.textContent='';
  }
  async function load(append=false,focusColumn=-1,restart=false){
    cancel();
    if(!form.checkValidity())return;
    const url=new URL(form.action);
    const params=new URLSearchParams(new FormData(form));
    const requested=filterKey(params);
    // Retry a failed filter from the beginning instead of mixing different orders.
    if(append&&requested!==applied){append=false;restart=true;}
    const existing=q('tbody',results);
    const page=+results.dataset.reportPage;
    if(append)params.set('report_page',String(page+existing.rows.length/20));
    url.search=params;
    url.searchParams.set('report_fragment','1');
    url.hash='';
    const id=revision,task=controller=new AbortController();
    const timeout=setTimeout(()=>task.abort(),15000);
    results.setAttribute('aria-busy','true');
    feedback.textContent=t('Загрузка…','Завантаження…','Loading…');
    try{
      const res=await fetch(url,{credentials:'same-origin',cache:'no-store',redirect:'manual',signal:task.signal});
      if(id!==revision)return;
      // The authenticated report endpoint redirects expired sessions and hides revoked projects with 404.
      const status=res.type==='opaqueredirect'?401:res.status===404?403:res.status;
      if(status===401||status===403){
        const denied=new CustomEvent('av-project-denied',{cancelable:true,detail:status});
        if(!document.dispatchEvent(denied))return;
        document.title='AIVisiory';
        document.body.replaceChildren();
        location.replace('/aivisiory/'+(status===401?'login':'dashboard')+'?lang='+encodeURIComponent(form.elements.lang.value));
        return;
      }
      if(!res.ok)throw Error();
      const body=new DOMParser().parseFromString(await res.text(),'text/html').body;
      if(id!==revision)return;
      const next=q('#recent-reports [data-recent-results]',body);
      if(!next||q('script,iframe,object,embed',next)||
         q('#recent-reports [name=project_id]',body)?.value!==form.elements.project_id.value||
         q('#recent-reports [name=lang]',body)?.value!==form.elements.lang.value)throw Error();
      let added;
      const left=q('.table-scroll',results)?.scrollLeft||0;
      if(append){
        const more=q('tbody',next);
        const ids=new Set([...existing.rows].map(row=>row.dataset.checkId));
        if(next.dataset.total!==results.dataset.total||!more||next.dataset.reportPage!==params.get('report_page')||
           [...more.rows].some(row=>ids.has(row.dataset.checkId)))return load(false,-1,true);
        added=more.rows[0];
        const previous=q('nav a:not([data-report-more])',next);
        if(previous){
          if(page===1)previous.remove();
          else{
            const target=new URL(previous.href);
            target.searchParams.set('report_page',String(page-1));
            previous.href=target.href;
          }
        }
        more.prepend(...existing.rows);
        next.dataset.reportPage=String(page);
        reportWindow(next,params);
      }
      const focusMore=document.activeElement===q('[data-report-more]',results);
      results.replaceWith(next);
      results=next;
      applied=requested;
      columns();
      const scroll=q('.table-scroll',results);
      if(scroll)scroll.scrollLeft=left;
      if(restart)added=q('tbody tr',results);
      if(added&&focusMore){added.tabIndex=-1;added.focus();}
      if(focusColumn>=0)all('[data-report-sort]',results)[focusColumn]?.focus({preventScroll:true});
      updatePresets();
      remember(params);
      drawReportCharts();
      feedback.textContent=restart?t('Список обновлён с первой страницы.','Список оновлено з першої сторінки.','List refreshed from the first page.'):'';
    }catch{
      if(revision!==id)return;
      feedback.textContent=t('Не удалось обновить отчёты.','Не вдалося оновити звіти.','Could not refresh reports.');
      const retry=node('button','av-history-retry',t('Повторить','Повторити','Retry'));
      retry.type='button';
      retry.addEventListener('click',()=>{
        const target=append||restart?q('[data-report-more]',results):all('[data-report-sort]',results)[focusColumn];
        (target||form.elements.report_url).focus({preventScroll:true});
        load(append,focusColumn,restart);
      },{once:true});
      feedback.append(' ',retry);
    }finally{
      clearTimeout(timeout);
      if(revision===id)results.removeAttribute('aria-busy');
    }
  }
  function schedule(event){
    cancel();
    if(!event.isComposing)timer=setTimeout(()=>load(),280);
  }
  form.addEventListener('input',schedule);
  form.addEventListener('compositionend',schedule);
  form.addEventListener('submit',event=>{event.preventDefault();load();});
  section.addEventListener('click',event=>{
    const a=event.target.closest('[data-report-more],[data-report-sort]');
    if(!a||event.button||event.ctrlKey||event.metaKey||event.shiftKey||event.altKey)return;
    event.preventDefault();
    if(a.hasAttribute('data-report-more')){
      if(!timer&&!results.hasAttribute('aria-busy'))load(true);
      return;
    }
    form.elements.report_sort.value=a.dataset.reportSort;
    load(false,a.parentElement.cellIndex);
  });
}
if(project&&summary){
  projectKpis();
  reportControls();
}

// A scenario based on customer assumptions is never a measured loss or a charge.
function opportunity(){
  const box=menuOptions(t('Оценить возможные потери','Оцінити можливі втрати','Estimate potential losses'));
  const form=node('div','av-model');
  const fields=[
    t('Недополученные визиты','Втрачені візити','Missed visits'),
    t('Конверсия, %','Конверсія, %','Conversion, %'),
    t('Маржа с заказа','Маржа з замовлення','Margin per order'),
    t('Расходы на исправление','Витрати на виправлення','Cost to fix')
  ].map((title,i)=>{
    const l=node('label','',title),f=node('input');
    f.type='number';f.min='0';f.max=i===1?'100':'100000000';f.step=i===0?'1':'0.01';
    f.inputMode=i===0?'numeric':'decimal';
    l.append(f);form.append(l);
    return f;
  });
  const note=t('Сценарий по вашим данным за один период в одной валюте. Не доказывает причину падения.','Сценарій за вашими даними за один період в одній валюті. Не доводить причину падіння.','One period and currency, using your assumptions. This does not establish causation.');
  const result=node('output','',note);
  form.oninput=()=>{
    if(fields.some(f=>!f.validity.valid)){
      result.textContent=t('Введите неотрицательные значения и конверсию до 100%.','Введіть невід’ємні значення та конверсію до 100%.','Use non-negative values and conversion up to 100%.');
      return;
    }
    if(fields.some(f=>f.value==='')){result.textContent=note;return;}
    const [visits,rate,margin,cost]=fields.map(f=>f.valueAsNumber);
    const orders=visits*rate/100;
    const fmt=n=>n.toLocaleString(lang,{maximumFractionDigits:2});
    result.textContent=t('Оценка заказов','Оцінка замовлень','Estimated orders')+' ≈ '+fmt(orders)+' · '+
      t('Маржа после расходов','Маржа після витрат','Margin after costs')+' ≈ '+fmt(orders*margin-cost);
  };
  box.append(form,result);
  return box;
}
function impactFor(item){
  const title=q('summary,h4',item)?.textContent.replace(/^P\d\s*·\s*/,'');
  const config=q('#workspace-config');
  if(!config)return '';
  const rules=JSON.parse(config.textContent).diagnostic_rules||{};
  const code=Object.keys(rules).find(k=>rules[k].title===title)||'';
  if(/ALT_ATTRIBUTE/.test(code))return t('Без описания человек с экранным диктором может пропустить смысл изображения.','Без опису користувач екранного читача може пропустити зміст зображення.','Screen reader users can miss information conveyed by an image.');
  if(/TITLE|DESCRIPTION/.test(code))return t('В поиске может быть трудно отличить эту страницу от других результатов.','У пошуку може бути складно відрізнити цю сторінку від інших результатів.','Searchers may have trouble distinguishing this result from others.');
  if(/HEADING|H1_COUNT|CONTENT/.test(code))return t('Читателю сложнее быстро определить тему и найти нужную часть страницы.','Читачу складніше зрозуміти тему й знайти потрібну частину сторінки.','Readers may struggle to identify the topic or find the right section.');
  if(/LANGUAGE|HREFLANG/.test(code))return t('Браузер или поисковик может неверно определить язык или регион страницы.','Браузер або пошуковик може неправильно визначити мову чи регіон.','Browsers or search engines may detect the wrong language or region.');
  if(/ROBOTS|NOINDEX|CANONICAL|SITEMAP/.test(code))return t('Поисковик может пропустить URL или выбрать другую версию. Сначала проверьте, должна ли страница попадать в поиск.','Пошуковик може пропустити URL або обрати іншу версію. Перевірте, чи потрібна сторінка у пошуку.','Search engines may skip the URL or pick another version. Check whether indexing is intended.');
  if(/VIEWPORT|OVERFLOW|IMAGE|CWV/.test(code))return t('На телефоне содержимое может загружаться медленно или выходить за границы экрана.','На телефоні вміст може завантажуватися повільно або виходити за межі екрана.','On phones the page may load slowly or overflow the viewport.');
  if(/SCHEMA/.test(code))return t('Поисковик может не распознать данные для расширенного результата.','Пошуковик може не розпізнати дані для розширеного результату.','A search engine may miss data needed for a rich result.');
  if(/HTTP|REDIRECT|BROKEN_LINK/.test(code))return t('Пользователь или поисковый робот может не попасть на нужную страницу.','Відвідувач або пошуковий робот може не потрапити на потрібну сторінку.','Visitors or crawlers may fail to reach the intended page.');
  return '';
}
function issuePanel(item,address){
  const modal=node('dialog','av-drawer');
  modal.setAttribute('aria-labelledby','av-issue-title');
  const close=node('button','secondary',t('Закрыть ×','Закрити ×','Close ×'));
  close.type='button';close.onclick=()=>modal.close();
  const heading=node('h2','',q('summary,h4',item).textContent);
  heading.id='av-issue-title';
  modal.append(close,heading);
  const part=(name,body)=>{
    modal.append(node('h3','',name),typeof body==='string'?node('p','',body):body);
  };
  part(t('Где обнаружено','Де виявлено','Affected page'),address);
  const evidence=q('pre',item);
  if(evidence){
    const details=menuOptions(t('Данные проверки','Дані перевірки','Check evidence'));
    details.append(node('pre','',evidence.textContent));
    modal.append(details);
  }
  const steps=q('ol',item);
  const info=all(':scope>p',item).map(p=>p.textContent);
  part(t('Почему это важно','Чому це важливо','Why this matters'),impactFor(item)||info.find(s=>/^(why|почему|чому)/i.test(s))||info[0]||heading.textContent);
  const instructions=node('div');
  if(info[0])instructions.append(node('p','',info[0]));
  if(steps)instructions.append(steps.cloneNode(true));
  const draft=all('pre',item)[1];
  if(draft)instructions.append(node('pre','',draft.textContent));
  part(t('Как исправить','Як виправити','How to fix'),instructions);
  part(t('Трафик и прибыль','Трафік і прибуток','Traffic and profit'),t('Одного HTML-аудита недостаточно. Сравните клики в GSC и заказы в GA4 за равные периоды.','Одного HTML-аудиту недостатньо. Порівняйте кліки GSC й замовлення GA4 за однакові періоди.','HTML alone cannot quantify losses. Compare GSC clicks and GA4 purchases over equal periods.'));
  modal.append(opportunity());
  part(t('Стоимость','Вартість','Cost'),t('Просмотр отчёта не запускает новую операцию. Цена повторной проверки здесь недоступна.','Перегляд звіту не запускає нову операцію. Ціна повторної перевірки тут недоступна.','Viewing this report starts no new job. A recheck quote is unavailable here.'));
  const verify=steps?.nextElementSibling;
  const proof=steps&&info.length>=4?info[info.length-3]:verify?.tagName==='P'?verify.textContent:info.find(s=>/^(verification|how to verify|провер|как проверить|перевір|як перевір)/i.test(s));
  part(t('Как проверить результат','Як перевірити результат','Verify the fix'),proof||t('Повторите проверку того же URL и сравните найденные проблемы.','Повторіть перевірку тієї самої URL й порівняйте проблеми.','Recheck the same URL and compare issues.'));
  const original=link(t('К полной рекомендации →','До повної поради →','Full recommendation →'),'#'+item.id);
  original.onclick=()=>{modal.close();if(item.matches('details'))item.open=true;};
  if(q('#offline-billing-panel')){
    const quote=link(t('Проверить стоимость операции →','Перевірити вартість операції →','Check operation price →'),'#offline-billing-panel');
    quote.onclick=()=>modal.close();
    modal.append(quote);
  }
  modal.append(original);
  modal.onclose=()=>modal.remove();
  document.body.append(modal);
  modal.showModal();
}

function reportIndex(){
  const context=q('#research-main #report-about,.v-site .report-title,.study-client .page-purpose');
  if(!context)return;
  const targets=[
    ['report-results','Результаты','Результати','Results'],['results','Результаты','Результати','Results'],
    ['report-fix','Как исправить','Як виправити','How to fix'],['report-filters','Фильтры','Фільтри','Filters'],
    ['import-signals','Загрузить данные','Завантажити дані','Import data'],['import','Импорт','Імпорт','Import'],
    ['versions','История','Історія','History'],['edit-input','Изменить данные','Змінити дані','Edit inputs']
  ];
  const nav=node('nav','av-shortcuts');
  nav.setAttribute('aria-label',t('В отчёте','У звіті','Report sections'));
  for(const [id,...labels] of targets){
    const section=document.getElementById(id);
    if(!section||section.hidden)continue;
    const a=link(t(...labels),'#'+id);
    a.onclick=()=>{
      if(section.tagName==='DETAILS')section.open=true;
      if(!section.hasAttribute('tabindex'))section.tabIndex=-1;
      section.focus({preventScroll:true});
    };
    nav.append(a);
  }
  if(nav.children.length>1&&!q('.v-facts,.quick',main))context.after(nav);
}
reportIndex();
const report=q('#report-content');
if(report){
  function update(){
    q('dialog.av-drawer[open]')?.close();
    q('.v-audit')?.remove();
    const raw=all('.counts span',report);
    const url=q('h2+p',report);
    if(!url||!raw.length)return;
    const view=node('section','v-audit');
    const header=node('div','v-card v-hero');
    const copy=node('div','');
    copy.append(node('h2','',t('Результаты аудита страницы','Результати аудиту сторінки','Page audit results')),node('b','v-url',url.textContent),node('p','',url.nextElementSibling?.textContent));
    const values=['P0','P1','P2','P3'].map(k=>Number(raw.find(el=>el.textContent.startsWith(k+':'))?.textContent.split(':')[1]||0));
    const total=values.reduce((a,b)=>a+b,0);
    const count=node('div','v-center');
    count.append(ring(values,['#d82136','#f67907','#ffc321','#2391fc'],total),node('b','',t('Проблем по приоритетам','Проблем за пріоритетом','Issues by priority')));
    const cover=node('div','v-cover');
    cover.setAttribute('aria-hidden','true');
    try{cover.append(node('span','v-logo'),node('b','',new URL(url.textContent).hostname));}catch{cover.hidden=true;}
    // Only binary checks contribute. Unmeasured factors and manual reviews are excluded.
    const diagnostics=q('.diagnostics',report);
    const passed=Number(diagnostics?.dataset.pass),issues=Number(diagnostics?.dataset.issues);
    const measured=passed+issues;
    if(measured>0){
      const percent=Math.round(100*passed/measured);
      count.replaceChildren(node('b','',t('Проверки пройдены','Перевірки пройдено','Checks passed')),
        ring([passed,issues],[percent>=80?palette[0]:'#cc7100','#e6e9f5'],percent+'%'),
        node('span',percent>=80?'v-ok':'v-warn',passed+' / '+measured));
    }
    const title=q(':scope > dl.metrics dd',report)?.textContent.trim();
    if(title&&title!=='—')q('.v-url',copy).after(node('strong','v-page-title',title));
    const source=q('p.notice',report);
    if(source)copy.append(node('p','v-note',source.textContent));
    header.append(cover,copy,count);
    const tabs=node('nav','v-tabs');
    const cards=node('div','v-scores');
    const targets=[['saved-report',t('Обзор','Огляд','Overview')],['report-content',t('Подробности','Подробиці','Details')],['page-intake',t('Новый анализ','Новий аналіз','New analysis')],['project-reports',t('История','Історія','History')]];
    const metrics=q('.metrics',report);
    if(metrics){metrics.id='v-data';targets.splice(2,0,['v-data',t('Показатели','Показники','Metrics')]);}
    for(const [id,label] of targets)if(document.getElementById(id))tabs.append(link(label,'#'+id));
    const selectTab=hash=>{
      for(const a of tabs.children){
        if(a.hash===hash)a.setAttribute('aria-current','location');
        else a.removeAttribute('aria-current');
      }
    };

    const syncTab=()=>selectTab([...tabs.children].some(a=>a.hash===location.hash)?location.hash:'#saved-report');
    window.addEventListener('hashchange',syncTab);
    values.forEach((v,i)=>{
      const card=node('div','v-card v-p'+i);
      const bar=node('progress');bar.max=total||1;bar.value=v;
      bar.setAttribute('aria-label','P'+i);
      card.append(node('b','','P'+i+' · '+[t('Критические','Критичні','Critical'),t('Высокий','Високий','High'),t('Средний','Середній','Medium'),t('Низкий','Низький','Low')][i]),node('div','v-num',v),bar);
      if(!raw.some(el=>el.textContent.startsWith('P'+i+':'))){
        card.replaceChildren(node('b','',t('Рекомендации','Рекомендації','Recommendations')),node('div','v-num',all('.recommendation',report).length));
      }
      const mark=node('span','report-mark');
      mark.append(icon(['alert','alert','clock','star'][i]));
      q('b',card).prepend(mark);
      cards.append(card);
    });
    const lower=node('div','v-pair v-equal');
    const findings=node('section','v-card');
    findings.append(node('h2','',t('Рекомендации','Рекомендації','Recommendations')));
    const order=item=>Number(q('summary,h4',item)?.textContent.trim().match(/^P([0-3])\b/)?.[1]??4);
    const suggestions=all('.recommendation',report).sort((a,b)=>order(a)-order(b));
    for(const [i,item] of suggestions.entries()){
      const label=q('summary,h4',item);
      if(!label)continue;
      item.id='v-action-'+i;
      const a=link(label.textContent,'#'+item.id,'v-row');
      const priority=label.textContent.match(/^P([0-3])\s*[·:–-]\s*/);
      if(priority){
        a.textContent=label.textContent.slice(priority[0].length);
        a.prepend(node('b','v-priority v-p'+priority[1],'P'+priority[1]));
      }else a.prepend(icon('star'));
      a.onclick=e=>{
        if(e.ctrlKey||e.metaKey||e.shiftKey||e.altKey)return;
        e.preventDefault();
        issuePanel(item,url.textContent);
      };
      findings.append(a);
    }
    const dimensions=node('section','v-card');
    dimensions.append(node('h2','',t('Пройдено по категориям','Пройдено за категоріями','Passed by category')));
    for(const dt of all('.diagnostics details dl.metrics dt',report)){
      const parts=dt.nextElementSibling.textContent.match(/· (\d+) \/ (\d+)$/);
      if(!parts||!Number(parts[1]))continue;
      const checked=Number(parts[1]),passed=checked-Number(parts[2]);
      const row=node('div','v-row');
      const bar=node('progress');bar.value=passed;bar.max=checked;
      bar.setAttribute('aria-label',dt.textContent);
      row.append(node('span','',dt.textContent),bar,node('b','',passed+' / '+checked));
      dimensions.append(row);
    }
    if(suggestions.length){
      findings.id='v-tasks';
      tabs.append(link(t('Рекомендации','Рекомендації','Recommendations')+' ('+suggestions.length+')','#v-tasks'));
      lower.append(findings);
    }
    if(dimensions.children.length>1){
      dimensions.id='v-categories';
      tabs.append(link(t('Категории','Категорії','Categories'),'#v-categories'));
    }
    syncTab();
    if(dimensions.children.length>1)lower.append(dimensions);
    view.append(header,tabs,cards,lower);
    if(project){
      const next=node('section','v-card v-follow');
      next.append(node('h2','',t('Как проверить результат','Як перевірити результат','Verify the outcome')));
      for(const [key,label,desc,to] of [
        ['rank','Google Search Console · GA4',t('Сопоставьте клики и сеансы страницы','Зіставте кліки та сеанси сторінки','Compare page clicks and sessions'),workspace+'&google=1'],
        ['star','AI Visibility (GEO)',t('Проверьте упоминания в ответах ИИ','Перевірте згадки у відповідях ШІ','Review mentions in AI answers'),workspace+'&study=11'],
        ['doc',t('План проекта','План проєкту','Project plan'),t('Отследите исправления по всем URL','Відстежте виправлення за всіма URL','Track fixes across URLs'),base+'seo-action-workspace?lang='+lang+'&project_id='+project+'&plan=1']
      ]){
        const a=link('',to);a.append(icon(key),node('b','',label+' →'),node('span','',desc));next.append(a);
      }
      view.append(next);
    }
    report.before(view);
  }
  if(q('h2',report)&&q('#seo-menu')){
    const intro=q('main>h1+.page-purpose');
    if(intro)intro.after(report.parentElement);
  }
  update();
  new MutationObserver(update).observe(report,{childList:true});
}
// Compare adjacent complete windows of saved daily observations for a single URL.
function savedTrafficTrend(){
  const anchor=q('#project-progress');
  if(!anchor||!q('#snapshot'))return;
  const params=new URLSearchParams(location.search);
  const project=params.get('project_id'),url=params.get('url_id');
  if(![project,url].every(id=>/^[1-9]\d{0,17}$/.test(id)))return;
  const panel=node('details','panel saved-trend');
  panel.append(node('summary','',t('Динамика трафика страницы','Динаміка трафіку сторінки','Page traffic trends')));
  const controls=node('div','trend-controls');
  function field(title,el){
    const label=node('label','',title);
    label.append(el);
    controls.append(label);
    return el;
  }
  const days=field(t('Дней в каждом периоде','Днів у кожному періоді','Days per period'),node('select'));
  days.id='impact-days';
  for(const n of [7,14,28,90])days.add(new Option(String(n),String(n)));
  const metric=field(t('Показатель','Показник','Metric'),node('select'));
  metric.add(new Option('GSC · '+t('Клики','Кліки','Clicks'),'clicks'));
  metric.add(new Option('GA4 · '+t('Органические сеансы','Органічні сеанси','Organic sessions'),'organic_sessions'));
  metric.add(new Option('GSC · '+t('Показы','Покази','Impressions'),'impressions'));
  metric.add(new Option('GSC · CTR','ctr'));
  metric.add(new Option('GSC · '+t('Средняя позиция','Середня позиція','Average position'),'average_position'));
  metric.add(new Option('GA4 · '+t('Ключевые события','Ключові події','Key events'),'key_events'));
  metric.add(new Option('GA4 · '+t('Выручка','Виторг','Revenue'),'revenue'));
  metric.add(new Option('GEO · '+t('Упоминания и ссылки','Згадки та посилання','Mentions and citations'),'page_citations'));
  const end=field(t('Последний день','Останній день','End date'),node('input'));
  const shifted=(ms,n)=>new Date(ms+n*86400000).toISOString().slice(0,10);
  end.type='date';end.required=true;end.min='2000-07-01';
  end.max=shifted(Date.now(),-1);
  end.value=shifted(Date.now(),-3);
  const button=node('button','secondary',t('Сравнить периоды','Порівняти періоди','Compare periods'));
  button.type='button';controls.append(button);
  const dates=node('p'),status=node('p'),chart=node('div');
  dates.id='impact-dates';chart.id='impact-charts';status.setAttribute('role','status');
  const google=link(t('Открыть отчёты Google','Відкрити звіти Google','Open Google reports'),
    '/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:project,url_id:url,google:'1',lang}));
  panel.append(controls,dates,status,chart,google);
  anchor.after(panel);
  let seq=0,period;
  function reset(){
    ++seq;button.disabled=!end.validity.valid;chart.replaceChildren();status.textContent='';dates.textContent='';
    if(button.disabled){status.textContent=t('Выберите завершённый день','Виберіть завершений день','Choose a completed day');return;}
    const n=Number(days.value),date=end.valueAsNumber;
    period={before_start:shifted(date,1-2*n),before_end:shifted(date,-n),after_start:shifted(date,1-n),after_end:end.value};
    dates.textContent=period.before_start+' — '+period.before_end+' → '+period.after_start+' — '+period.after_end;
  }
  controls.addEventListener('input',reset);
  controls.addEventListener('change',reset);
  reset();
  function renderTrend(data){
    const table=node('table');
    const head=table.createTHead().insertRow();
    for(const label of [t('До','До','Before'),t('После','Після','After')]){
      const th=node('th','',label);th.scope='col';head.append(th);
    }
    const body=table.createTBody();
    const ctr=data.metric==='ctr',rank=data.metric==='average_position';
    const peak=Math.max(ctr?0.01:1,...data.daily.flat().map(point=>point.value??0));
    const number=new Intl.NumberFormat(lang,{maximumFractionDigits:4});
    const money=data.metric==='revenue'?' '+data.currency:'';
    const show=value=>number.format(ctr?100*value:value)+(ctr?'%':money);
    for(let i=0;i<Number(days.value);i++){
      const row=body.insertRow();
      for(const series of data.daily){
        const point=series[i],cell=row.insertCell();
        cell.append(node('small','',point.date));
        if(point.value===null){
          cell.append(node('span','',t('Нет показов','Немає показів','No impressions')));
          continue;
        }
        cell.append(node('strong','',show(point.value)));
        if(!rank){
          const bar=node('meter');bar.min=0;bar.max=peak;bar.value=point.value;bar.setAttribute('aria-hidden','true');
          cell.append(bar);
        }
      }
    }
    const view=node('details');
    view.append(node('summary','',t('По дням','За днями','Daily values')),table);
    chart.append(view);
    const change=data.comparison;
    const signed=v=>(v>0?'+':'')+number.format(v);
    const delta=ctr?signed(change.percentage_points)+t(' п. п.',' в. п.',' pp'):signed(change.delta)+money;
    if(rank)chart.prepend(node('p','',t('Чем меньше номер позиции, тем лучше.','Що менший номер позиції, то краще.','A lower position number is better.')));
    if(data.source==='GA4'&&!data.organic_only)chart.prepend(node('p','',t(
      'События и выручка по загруженной выборке. Доля органического поиска неизвестна.',
      'Події та виторг за завантаженою вибіркою. Частка органічного пошуку невідома.',
      'Events and revenue cover the supplied sample. Organic share is unknown.')));
    const parts=data.click_components;
    if(data.metric==='clicks'&&Number.isFinite(parts?.impressions)&&Number.isFinite(parts?.ctr)){
      const box=node('div','click-components');
      box.append(node('strong','',t('Из чего сложилось изменение кликов','З чого складається зміна кліків','Clicks breakdown')),
        node('p','',t('Показы при прежнем CTR','Покази за попереднього CTR','Impressions at previous CTR')+' '+signed(parts.impressions)+' · CTR '+signed(parts.ctr)));
      if(change.delta<0)box.append(node('p','',parts.impressions<parts.ctr
        ?t('Сравните позиции и спрос по запросам с потерей показов.','Порівняйте позиції та попит за запитами зі спадом показів.','Check rankings and demand for queries losing impressions.')
        :t('Проверьте заголовки и описания по запросам со снижением CTR.','Перевірте заголовки та описи за запитами зі спадом CTR.','Review titles and descriptions for queries losing CTR.')));
      if(parts.recoverable_at_previous_ctr>0){
        box.append(node('p','',t('При прежнем CTR и текущем числе показов расчётная прибавка кликов составила бы ',
          'За попереднього CTR та поточної кількості показів розрахункова прибавка кліків становила б ',
          'At the previous CTR and current impressions, estimated additional clicks would be ')+number.format(parts.recoverable_at_previous_ctr)+'.'));
      }
      chart.prepend(box);
    }
    status.textContent=show(change.before)+' → '+show(change.after)+' ('+delta+'). '+t('Причина изменения не установлена.','Причину зміни не встановлено.','The cause of the change is unknown.');
  }
  button.addEventListener('click',async()=>{
    if(button.disabled)return;
    const request=++seq;
    button.disabled=true;chart.replaceChildren();
    status.textContent=t('Загрузка…','Завантаження…','Loading…');
    const source=metric.value==='page_citations'?'geo':['clicks','impressions','ctr','average_position'].includes(metric.value)?'gsc':'ga4';
    try{
      const query=new URLSearchParams({...period,project_id:project,url_id:url,source,metric:metric.value,daily:'1'});
      const response=await fetch('/aivisiory/api/impact?'+query,{credentials:'same-origin',cache:'no-store'});
      if(!response.ok)throw Error();
      const data=await response.json();
      if(request!==seq)return;
      if(String(data.url_id)!==url||String(data.project_id)!==project||data.metric!==metric.value||
        data.source!==source.toUpperCase()||(metric.value==='organic_sessions'&&!data.organic_only))throw Error();
      if(source==='geo'){
        if(data.status!=='OBSERVED_CHANGE'){
          status.textContent=t('Нужны два последних отчёта «Упоминания в ИИ» для этого URL, по одному за каждый период. Используйте одинаковые вопросы, бренд и модели.',
            'Потрібні два останні звіти про згадки ШІ для цієї URL-адреси, по одному за кожен період. Збережіть ті самі запитання, бренд і моделі.',
            'Use two latest AI mention reports for this URL, one per period, with identical questions, brand and models.');
          return;
        }
        const c=data.comparison;
        if(!Number.isInteger(c.sample)||c.sample<1||c.sample>100)throw Error();
        const share=n=>n+'/'+c.sample+' ('+new Intl.NumberFormat(lang,{style:'percent',maximumFractionDigits:1}).format(n/c.sample)+')';
        for(const [label,values] of [[t('Упоминания','Згадки','Mentions'),c.mentions],[t('Ссылки на этот URL','Посилання на цю URL-адресу','Links to this URL'),c.links]]){
          if(!Array.isArray(values)||values.length!==2||values.some(n=>!Number.isInteger(n)||n<0||n>c.sample))throw Error();
          chart.append(node('p','',label+' · '+values.map(share).join(' → ')));
        }
        data.reports.forEach((id,i)=>{
          if(!Number.isSafeInteger(id)||id<1)throw Error();
          chart.append(link((i?t('После','Після','After'):t('До','До','Before'))+' #'+id,
            '/aivisiory/analysis-workspace?'+new URLSearchParams({project_id:project,service_report_id:id,lang})+'#service-content'),document.createTextNode(' '));
        });
        status.textContent=t('Только загруженные ответы ИИ. Изменение не доказывает эффект правки.','Лише завантажені відповіді ШІ. Зміна не доводить ефект правки.','Supplied AI responses only. Changes do not establish causality.');
        return;
      }
      if(data.status!=='OBSERVED_CHANGE'){
        status.textContent=t('Недостаточно полных данных. Дней в базе','Недостатньо повних даних. Днів у базі','Incomplete data. Days on file')+' · '+data.row_count.join(' / ');
        return;
      }
      if(metric.value==='revenue'&&!/^[A-Z]{3}$/.test(data.currency))throw Error();
      if(data.daily.length!==2||data.daily.some(series=>series.length!==Number(days.value)||
        series.some(point=>!Number.isFinite(point.value)&&!(point.value===null&&['average_position','ctr'].includes(metric.value)))))throw Error();
      renderTrend(data);
    }catch{
      if(request===seq)chart.replaceChildren();
      if(request===seq)status.textContent=t('Не удалось загрузить данные. Проверьте доступ и повторите.','Не вдалося отримати дані. Перевірте доступ і повторіть.','Could not load data. Check access and retry.');
    }finally{if(request===seq)button.disabled=false;}
  });
}
savedTrafficTrend();
// Keep help adjacent to the existing heading. No user data or storage is needed.
function cabinetGuides(){
 const topics={
  dashboard:t('Сводка по выбранному домену.|Откройте страницу с большим числом замечаний. После исправлений повторите проверку того же адреса и сравните результаты.',
    'Зведення за вибраним доменом.|Відкрийте сторінку з найбільшою кількістю зауважень. Після змін повторіть перевірку тієї самої адреси й порівняйте результати.',
    'An overview of the selected domain.|Open a page with many findings. After making changes, check the same URL again and compare the results.'),
  projects:t('Список сайтов в вашем кабинете.|Выберите домен перед запуском проверки, чтобы результаты попали в историю нужного проекта.',
    'Список сайтів у вашому кабінеті.|Виберіть домен перед перевіркою, щоб результати потрапили до історії потрібного проєкту.',
    'Sites in your workspace.|Choose a domain before running a check so the results go into the right project history.'),
  create:t('Новый проект объединяет страницы одного сайта.|Укажите домен. Начните с главной страницы, затем добавьте адреса товаров и категорий.',
    'Новий проєкт об’єднує сторінки одного сайту.|Укажіть домен. Почніть із головної сторінки, потім додайте адреси товарів і категорій.',
    'A project groups pages from one site.|Enter the domain. Start with the homepage, then add product and category URLs.'),
  audit:t('Проверка выбранных страниц сайта.|Выберите URL и проверьте источник данных. Сначала откройте замечания с примерами, чтобы найти конкретный элемент на странице.',
    'Перевірка вибраних сторінок сайту.|Виберіть URL і перевірте джерело даних. Спершу відкрийте зауваження з прикладами, щоб знайти конкретний елемент на сторінці.',
    'Checks for selected pages on your site.|Choose a URL and verify the data source. Start with findings that include examples so you can locate the affected element.'),
  pages:t('Адреса страниц выбранного проекта.|Выберите нужный URL. Для сравнения до и после исправлений используйте один и тот же адрес, включая параметры.',
    'Адреси сторінок вибраного проєкту.|Виберіть URL. Для порівняння до й після виправлень використовуйте ту саму адресу з усіма параметрами.',
    'Page URLs in the selected project.|Select a URL. Use the exact same address, including query parameters, for a before and after comparison.'),
  upload:t('Подготовка данных для анализа.|Проверьте домен и несколько строк перед загрузкой. Удалите пароли, ключи доступа и персональные данные.',
    'Підготовка даних для аналізу.|Перевірте домен і кілька рядків перед завантаженням. Вилучіть паролі, ключі доступу й персональні дані.',
    'Prepare data for analysis.|Check the domain and sample rows before importing. Remove passwords, access keys and personal information.'),
  sources:t('Источники статистики проекта.|Search Console показывает запросы и клики из поиска. GA4 показывает посещения и события на сайте. Сверьте домен и период в обоих источниках.',
    'Джерела статистики проєкту.|Search Console показує запити й кліки з пошуку. GA4 показує відвідування та події на сайті. Звірте домен і період в обох джерелах.',
    'Project data sources.|Search Console shows queries and clicks from search. GA4 shows visits and events on the site. Check that both sources cover the same domain and dates.'),
  services:t('Проверки по направлениям и доступные результаты.|Откройте сервис с замечаниями. Если замера нет, проверьте, какие данные запрашивает сервис. Отсутствие замера не означает, что ошибок нет.',
    'Перевірки за напрямами й доступні результати.|Відкрийте сервіс із зауваженнями. Якщо виміру немає, перевірте, які дані потрібні сервісу. Відсутність виміру не означає, що помилок немає.',
    'Available checks and results by service.|Open a service with findings. If a measurement is missing, check the required inputs. Missing data does not mean the page passed.'),
  history:t('Сохранённые результаты предыдущих запусков.|Начните с последнего отчёта. Сравнивайте одинаковые адреса и источники, чтобы увидеть, какие замечания остались.',
    'Збережені результати попередніх запусків.|Почніть з останнього звіту. Порівнюйте однакові адреси та джерела, щоб побачити, які зауваження залишилися.',
    'Results from previous runs.|Start with the latest report. Compare matching URLs and sources to see which findings remain.'),
  plan:t('Задачи по результатам проверок.|Начните с проблемы, которая затрагивает больше страниц. После исправления повторите анализ и проверьте, исчезло ли замечание.',
    'Завдання за результатами перевірок.|Почніть із проблеми, яка стосується більшої кількості сторінок. Після виправлення повторіть аналіз і перевірте, чи зникло зауваження.',
    'Tasks based on audit findings.|Start with an issue that affects many pages. Run the analysis again after the fix to verify that the issue is gone.'),
  compare:t('Сравнение двух наборов данных.|Сверьте периоды, адреса и единицы измерения. Разница показывает, где искать причину изменения.',
    'Порівняння двох наборів даних.|Звірте періоди, адреси й одиниці вимірювання. Різниця підказує, де шукати причину зміни.',
    'Compare two sets of data.|Check dates, URLs and units. The difference points to where you can investigate the cause.'),
  study:t('Исследование на основе выбранных данных.|Проверьте источник и дату. Откройте строки, которые повлияли на вывод, прежде чем менять сайт.',
    'Дослідження на основі вибраних даних.|Перевірте джерело й дату. Перегляньте рядки, які вплинули на висновок, перш ніж змінювати сайт.',
    'An analysis of the selected data.|Check the source and date. Review the rows behind the conclusion before making changes to your site.'),
  demo:t('Пример работы с отчётом.|Измените фильтры и посмотрите, как меняется результат. Для решений по своему сайту используйте собственные данные.',
    'Приклад роботи зі звітом.|Змініть фільтри й перегляньте результат. Для рішень щодо свого сайту використовуйте власні дані.',
    'A sample report.|Try changing filters to see how the results change. Use your own data when making decisions about your site.'),
  wallet:t('Баланс и операции по счёту.|Сверьте доступную сумму и резерв. Если сумма не совпадает с ожидаемой, найдите операцию по дате перед повторной оплатой.',
    'Баланс та операції за рахунком.|Звірте доступну суму й резерв. Якщо сума відрізняється від очікуваної, знайдіть операцію за датою перед повторною оплатою.',
    'Account balance and transactions.|Check available funds and reservations. If a charge looks unexpected, find the transaction by date before paying again.'),
  settings:t('Настройки интерфейса кабинета.|Выберите удобный язык. Язык интерфейса можно изменить независимо от языка анализируемой страницы.',
    'Налаштування інтерфейсу кабінету.|Виберіть зручну мову. Мову інтерфейсу можна змінити незалежно від мови сторінки, яку ви перевіряєте.',
    'Workspace preferences.|Choose your preferred language. The interface language is independent of the page you are checking.'),
  security:t('Способы входа в аккаунт.|Проверьте, каким способом вы сможете войти снова, прежде чем отключать связанный аккаунт.',
    'Способи входу в обліковий запис.|Перш ніж від’єднати зв’язаний обліковий запис, перевірте, як ви зможете ввійти знову.',
    'Account sign-in methods.|Before disconnecting a linked account, check how you will sign in again.'),
  notifications:t('Сообщения о событиях в кабинете.|Откройте последнее сообщение по нужному проекту. Сверьте дату, чтобы не принять старое замечание за новое.',
    'Повідомлення про події в кабінеті.|Відкрийте останнє повідомлення потрібного проєкту. Звірте дату, щоб відрізнити старе зауваження від нового.',
    'Workspace notifications.|Open the latest message for your project and check its date to distinguish new issues from older ones.'),
  support:t('Обращения в поддержку.|Укажите адрес страницы, время и действие, после которого возникла ошибка. Не отправляйте пароли и ключи.',
    'Звернення до підтримки.|Укажіть адресу сторінки, час і дію, після якої сталася помилка. Не надсилайте паролі й ключі.',
    'Support requests.|Include the page URL, time and step that triggered the problem. Keep passwords and keys private.'),
  archive:t('Архив проектов.|Сверьте домен перед восстановлением, чтобы вернуться к нужной истории проверок.',
    'Архів проєктів.|Звірте домен перед відновленням, щоб повернутися до потрібної історії перевірок.',
    'Archived projects.|Verify the domain before restoring a project to reopen the right audit history.')
 };
 topics.delete=t('Удаление данных.|Проверьте, какие данные будут удалены. Сохраните нужные отчёты перед подтверждением.','Видалення даних.|Перевірте, які дані буде видалено. Збережіть потрібні звіти перед підтвердженням.','Data deletion.|Review which data will be removed and save any reports you need before confirming.');
 topics.speed=t('Скорость загрузки страницы.|Сравнивайте замеры одного URL на одинаковых устройствах. Один тест Lighthouse не показывает опыт всех посетителей.','Швидкість завантаження сторінки.|Порівнюйте виміри одного URL на однакових пристроях. Один тест Lighthouse не відображає досвід усіх відвідувачів.','Page loading speed.|Compare the same URL on the same device type. A single Lighthouse test cannot represent all visitors.');
 topics.monitor=t('Наблюдение за изменениями.|Сверьте дату последнего замера и порог срабатывания, чтобы понять, почему появилось уведомление.','Спостереження за змінами.|Звірте дату останнього виміру й поріг спрацювання, щоб зрозуміти причину сповіщення.','Track changes over time.|Check the latest reading and the alert threshold to understand why a notification appeared.');
 const route=path.split('/').filter(Boolean).pop();
 let topic=({
  'analysis-workspace':'audit','seo-reports':'history','project-history':'history','project-archives':'archive',
  'project-seo-comparison':'compare','seo-action-workspace':'plan','project-plan':'plan',recommendations:'plan',
  'large-datasets':'upload','batch-imports':'upload','account-security':'security','ai-demo':'demo',
  'local-page-workspace':'audit','seo-preview':'audit',transactions:'wallet','account-delete':'delete','project-delete':'delete',
  'google-reports':'sources',competitors:'study'
 })[route]||route;
 if(q('#research-main #report-about'))topic='demo';
 else if(q('.study-client,.v-site .report-title'))topic='study';
 else if(q('script[src$="/project-plan.js"]'))topic='plan';
 else if(q('script[src$="/google-reports.js"]'))topic='sources';
 else if(q('.start-project'))topic='create';
 else if(q('#saved-report h2,#service-result h2'))topic='history';
 else if(q('.client-dashboard')&&!Object.hasOwn(topics,topic))topic='dashboard';
 else if(q('.analysis-client')&&!Object.hasOwn(topics,topic))topic='audit';
 const label=t('Что это и для чего','Що це і для чого','What it is and why it matters');
 function insert(title,key,primary=false){
  if(!title||!Object.hasOwn(topics,key)||title.closest('nav,dialog,[role=dialog]'))return;
  const [subtitle,advice]=topics[key].split('|');
  const sibling=title.nextElementSibling;
  let anchor=title;
  if(primary&&sibling?.matches('#report-about'))anchor=q('.page-purpose',sibling)||sibling;
  else if(sibling?.matches('p:not([role],[id],.notice,.error,.alert):not(:empty)')&&!q('a,button,input',sibling))anchor=sibling;
  if(anchor.nextElementSibling?.matches('.av-help-note'))return;
  if(anchor===title){
   anchor=node('p','av-help-subtitle',subtitle);
   title.after(anchor);
  }
  const box=node('details','av-help-note');
  box.open=primary;
  box.dataset.topic=key;
  const summary=node('summary','');
  summary.append(icon('help'),node('span','',label));
  box.append(summary,node('p','',anchor.classList.contains('av-help-subtitle')?advice:subtitle+' '+advice));
  anchor.after(box);
 }
 insert(heading,topic,true);
 insert(q('#project-overview .av-pages-head'),'pages');
 const sections={
  'project-sources':'sources','service-history':'services','recent-reports':'history','create-site':'create',
  'project-audit':'audit','project-decisions':'plan','google-sources':'sources','page-intake':'upload',
  'project-pages':'pages','check-page':'audit','project-reports':'history','network-history':'history',
  'offline-billing-panel':'wallet','pagespeed-connect':'speed','monitor-panel':'monitor',
  'service-workbench':'services','seo-menu':'services','page-factor-index':'services'
 };
 for(const [id,key] of Object.entries(sections)){
  const section=document.getElementById(id);
  if(!section||section.contains(heading))continue;
  const h=q(':scope > h2,:scope > summary,:scope > details > summary',section);
  if(h)insert(h,key);
  else if(id==='project-audit')insert(q('.audit-head',section),'demo');
 }
}
cabinetGuides();
const googleTitle=q('#google-connect #google-title');
if(googleTitle){
  const help=node('details','av-help-note');
  help.id='google-access-help';
  help.append(node('summary','',t('Какой доступ нужен?','Який доступ потрібен?','What access do I need?')));
  const steps=node('ul');
  for(const step of [
    t('Search Console. Выберите аккаунт с доступом к статистике этого сайта.',
      'Search Console. Виберіть обліковий запис із доступом до статистики цього сайту.',
      'Search Console. Choose an account that can view performance data for this site.'),
    t('GA4. Достаточно роли «Читатель». Если ресурсов несколько, выберите тот, чей веб-поток соответствует домену.',
      'GA4. Достатньо ролі «Читач». Якщо ресурсів кілька, виберіть той, вебпотік якого відповідає домену.',
      'GA4. Viewer access is enough. If you see several properties, choose the one whose web stream matches your domain.'),
    t('Можно подключить один источник. Если аккаунты разные, войдите отдельно в каждом разделе ниже.',
      'Можна підключити одне джерело. Якщо облікові записи різні, увійдіть окремо в кожному розділі нижче.',
      'You can connect just one source. For different accounts, sign in separately in each section below.')
  ])steps.append(node('li','',step));
  help.append(steps,node('p','',t(
    'Выбор ресурса сохраняется. Доступ к данным действует в этой вкладке до одного часа. После этого войдите снова.',
    'Вибір ресурсу зберігається. Доступ до даних діє в цій вкладці до однієї години. Після цього увійдіть знову.',
    'Your property selection is saved. Access lasts up to one hour in this tab. Sign in again after it expires.')));
  googleTitle.parentElement.append(help);
}
})();
