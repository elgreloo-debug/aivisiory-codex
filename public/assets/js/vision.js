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
if(purpose){
  const id=q('select[name=research] option[selected]',main)?.value;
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
  if(tips[id])purpose.textContent=t(...tips[id]);
}
const old=q('.client-rail');
const rail=old||node('nav','client-rail');
const routeProject=new URLSearchParams(location.search).get('project_id');
const extra=routeProject&&/^[1-9][0-9]{0,17}$/.test(routeProject)?'&project_id='+routeProject:'';
const home=q('.cr-brand',rail)?.getAttribute('href')||dash+'?lang='+lang+extra;
const project=new URL(home,location.href).searchParams.get('project_id');
const workspace=base+'analysis-workspace?lang='+lang+(project?'&project_id='+project:'');
const brand=link('AIVisiory.com',home,'cr-brand');
brand.prepend(node('span','v-logo'));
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
    rail.append(pages,plan,
      group(t('Анализ сайта','Аналіз сайту','Site analysis'),[audit,checks,...tools]),
      group(t('Отчёты и контроль','Звіти й контроль','Reports and tracking'),[tasks,monitor,history,reports]));
  }else if(q('#report-config')){
    rail.append(...items.slice(2));
  }else if(q('#create-site')){
    rail.append(nav('folder',t('Добавить сайт','Додати сайт','Add site'),'#create-site'));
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
  const initial=q('[aria-current=page]',rail)||q('[aria-current]',rail);
  const syncNavigation=()=>{
    const local=location.hash&&document.getElementById(location.hash.slice(1))&&
      all('a',rail).find(a=>a.pathname===location.pathname&&a.hash===location.hash);
    const target=local||initial;
    if(!target)return;
    for(const a of all('[aria-current]',rail))a.removeAttribute('aria-current');
    target.setAttribute('aria-current',local?'location':'page');
    const group=target.closest('details');
    if(group)group.open=true;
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
  matchMedia('(min-width:70rem)').addEventListener('change',()=>toggle(false));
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
  const list=node('div','v-key');
  labels.forEach((l,i)=>{
    const row=node('div','v-row');
    const dot=svg('svg',{width:13,height:13,'aria-hidden':true});
    dot.append(svg('circle',{cx:6.5,cy:6.5,r:6,fill:colors[i]}));
    row.append(dot,node('span','',l),node('b','',values[i]),node('small','',total?Math.round(values[i]*1000/total)/10+'%':'—'));
    list.append(row);
  });
  wrap.append(ring(values,colors,total),list);
  panel.append(node('h2','',title),wrap);
  return panel;
}
function trend(values,labels,dates,minimum=0,maximum=null){
  const panel=node('section','v-card');
  const head=node('div','v-head');
  head.append(node('h2','',t('Динамика проверок','Динаміка перевірок','Check trends')));
  labels.forEach((txt,i)=>head.append(node('span','v-line'+i,'● '+txt)));
  panel.append(head);
  if(dates.length<2){
    panel.append(node('p','v-empty',t('Для сравнения нужны хотя бы два анализа в текущей выборке.','Для порівняння потрібні два аналізи у вибірці.','Select at least two checks to see a trend.')));
    return panel;
  }
  const description=dates.map((date,i)=>date+' — '+labels.map((label,k)=>label+' '+values[k][i]).join(', '));
  const s=svg('svg',{viewBox:'0 0 620 160',role:'img','aria-label':description.join('. ')});
  const max=maximum??Math.ceil(Math.max(1,...values.flat())/4)*4;
  const x=i=>34+i*560/(dates.length-1);
  const y=v=>132-120*(v-minimum)/(max-minimum);
  const text=(a,b,v)=>{
    const el=svg('text',{x:a,y:b,'text-anchor':'middle',fill:'#414365','font-size':12});
    el.textContent=v;s.append(el);
  };
  for(let i=0;i<=4;i++){
    s.append(svg('path',{d:'M32 '+(12+i*30)+'h564',stroke:'#e5e7f2'}));
    text(15,16+i*30,minimum+(max-minimum)*(4-i)/4);
  }
  values.forEach((series,k)=>{
    const pts=series.map((v,i)=>x(i)+','+y(v)).join(' ');
    s.append(svg('polygon',{points:'34,132 '+pts+' 594,132',fill:palette[k],opacity:.11}),
      svg('polyline',{points:pts,fill:'none',stroke:palette[k],'stroke-width':2.3}));
    series.forEach((v,i)=>{
      const dot=svg('circle',{cx:x(i),cy:y(v),r:3.4,fill:'white',stroke:palette[k],'stroke-width':2});
      const title=svg('title',{});title.textContent=dates[i]+' · '+labels[k]+' '+v;
      dot.append(title);s.append(dot);
    });
  });
  dates.forEach((d,i)=>{if(maximum!==null)text(x(i),154,d);else if(i%Math.ceil(dates.length/8)===0||i===dates.length-1&&dates.length%2===0)text(x(i),154,d.slice(5,10));});
  panel.tabIndex=0;
  panel.append(s);
  return panel;
}
if(document.body.classList.contains('design-demo')&&typeof window.showCabinetDemo==='function'){
  window.showCabinetDemo({main,rail,icon,trend,ring,distribution,node,link});
  return;
}
// Present the same server totals visually. Only draw a ring for disjoint groups.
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
if(summary){
  const rows=all('#recent-reports tbody tr').filter(r=>r.cells.length>=6).map(r=>({
    url:r.cells[0].textContent,date:r.cells[1].textContent,issues:Number(r.cells[2].textContent),passed:Number(r.cells[3].textContent),href:q('a',r)?.href
  })).filter(r=>Number.isFinite(r.issues+r.passed));
  const ordered=rows.slice().sort((a,b)=>a.date.localeCompare(b.date));
  const passed=rows.reduce((n,r)=>n+r.passed,0), issues=rows.reduce((n,r)=>n+r.issues,0);
  const names=[t('Пройдено','Пройдено','Passed'),t('Проблемы','Проблеми','Issues')];
  const metric=node('section','metric');
  metric.append(node('span','',t('Успешные проверки','Успішні перевірки','Checks passed')),
    node('b','v-rate',passed+issues?Math.round(passed*100/(passed+issues))+'%':'—'),
    node('small','',t('На странице истории','На сторінці історії','Current history page')));
  summary.append(metric);
  all('.metric',summary).forEach((m,i)=>q('span',m).prepend(icon(['folder','trend','doc','rank'][i])));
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
    const pair=node('div','v-pair');
    pair.append(trend([ordered.map(r=>r.passed),ordered.map(r=>r.issues)],names,ordered.map(r=>r.date)),
      distribution(t('Результаты проверок','Результати перевірок','Check results'),names,[passed,issues],[palette[2],palette[3]]));
    const scope=link(t('По текущей странице истории · Изменить фильтры →','За сторінкою історії · Змінити фільтри →','Current history page · Edit filters →'),'#recent-reports','v-scope');
    const lists=node('div','v-pair v-equal');
    const latest=node('section','v-card'),priority=node('section','v-card');
    latest.append(node('h2','',t('Последние анализы','Останні аналізи','Latest analyses')));
    priority.append(node('h2','',t('Страницы с проблемами','Сторінки з проблемами','Pages with issues')));
    for(const [panel,data] of [[latest,ordered.slice().reverse()],[priority,Array.from(new Map(ordered.map(r=>[r.url,r])).values()).filter(r=>r.issues).sort((a,b)=>b.issues-a.issues)]]){
      for(const r of data.slice(0,3)){
        const row=link('',r.href||'#recent-reports','v-row');
        row.append(icon(panel===latest?'doc':'search'),node('span','',r.url),node('small','',r.date.slice(0,10)),node('b',r.issues?'v-warn':'v-ok',names[1]+' · '+r.issues));
        panel.append(row);
      }
      if(!data.length)panel.append(node('p','',t('Проблем не найдено','Проблем не виявлено','No issues found')));
    }
    lists.append(latest,priority);
    for(const panel of [latest,priority]){
      const title=q('h2',panel);
      title.append(link(t('Смотреть все','Переглянути всі','View all')+' →','#recent-reports','v-more'));
    }
    summary.after(scope,pair,lists);
  }
}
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
const report=q('#report-content');
if(report){
  function update(){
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
        ring([passed,issues],[percent>=80?'#00a657':'#cc7100','#e6e9f5'],percent+'%'),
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
    const suggestions=all('.recommendation',report);
    for(const [i,item] of suggestions.slice(0,4).entries()){
      const label=q('summary,h4',item);
      if(!label)continue;
      item.id='v-action-'+i;
      const a=link(label.textContent,'#'+item.id,'v-row');
      const priority=label.textContent.match(/^P([0-3])\s*[·:–-]\s*/);
      if(priority){
        a.textContent=label.textContent.slice(priority[0].length);
        a.prepend(node('b','v-priority v-p'+priority[1],'P'+priority[1]));
      }else a.prepend(icon('star'));
      a.onclick=()=>{if(item.tagName==='DETAILS')item.open=true;};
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
  if(q('h2',report)&&q('#seo-menu'))q('#seo-menu').after(report.parentElement);
  update();
  new MutationObserver(update).observe(report,{childList:true});
}
})();
