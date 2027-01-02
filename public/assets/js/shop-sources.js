// Assemble the selected product evidence locally. PHP rechecks all rows on submission.
const limit=1048576;
const encoder=new TextEncoder();
const object=value=>value!==null&&typeof value==='object'&&!Array.isArray(value);
const check=(ok,code='format')=>{if(!ok)throw new Error(code);};
// Compare structural colons with retained keys. JSON.parse alone silently
// overwrites repeated fields, including keys spelled with Unicode escapes.
function parseSource(raw){
  check(typeof raw==='string');
  const value=JSON.parse(raw);
  let members=0;
  for(let i=0;i<raw.length;i++){
    if(raw[i]===':')members++;
    else if(raw[i]==='"'){
      while(++i<raw.length){
        if(raw[i]==='"')break;
        if(raw[i]==='\\')i++;
      }
    }
  }
  function count(item,depth){
    if(!item||typeof item!=='object')return;
    check(depth<15);
    if(!Array.isArray(item))members-=Object.keys(item).length;
    for(const child of Object.values(item))count(child,depth+1);
  }
  count(value,0);
  check(members===0,'ambiguous');
  return value;
}
function fields(record,allowed){
  check(object(record)&&Object.keys(record).every(key=>allowed.includes(key)));
}
// Compare normalized decimals as strings, including prices beyond JS precision.
function amount(value){
  check(/^\d{1,15}(?:\.\d{1,6})?$/.test(value),'price');
  const [whole,fraction='']=value.split('.');
  return whole.replace(/^0+(?=\d)/,'')+'.'+fraction.replace(/0+$/,'');
}
function instant(value){
  const time=Date.parse(value);
  check(value.length===20&&Number.isFinite(time)&&new Date(time).toISOString().replace('.000Z','Z')===value,'age');
  return time;
}
// Match StoreExportPreflight::id before a replacement reaches the draft.
function identifier(value){
  check(typeof value==='string'&&/^[a-zA-Z0-9._:-]{1,80}$/.test(value),'identifier');
}
function verifyProduct(m,rows){
  const feed=m.factor==='M11',dimension=feed?'variant':'warehouse';
  identifier(m.sku);
  identifier(m[dimension]);
  const keys=new Set();
  let matched=false;
  for(const row of rows){
    identifier(row.sku);
    identifier(row[dimension]);
    const key=JSON.stringify([row.sku,row[dimension]]);
    check(!keys.has(key),'item');
    keys.add(key);
    if(feed){
      amount(row.price);
      check(/^[A-Z]{3}$/.test(row.currency),'price');
    }else check(['InStock','OutOfStock','BackOrder','PreOrder'].includes(row.status),'stock');
    if(row.sku!==m.sku||row[dimension]!==m[dimension])continue;
    matched=true;
    if(feed)check(row.currency===m.currency&&amount(row.price)===amount(m.price),'price');
    else check(row.status===m.status,'stock');
  }
  check(matched,'item');
}
function verifyFunnel(m,rows){
  identifier(m.cohort);
  const from=instant(m.from),to=instant(m.to);
  check(from<to&&to<=instant(m.captured_at),'period');
  const events=new Set(),orders=new Set(),next=new Map(),counts=[0,0,0,0];
  // Sort a copy, keeping the original order for events in the same second.
  const timeline=rows.map(row=>{
    identifier(row.event);
    identifier(row.visit);
    if(row.stage==='purchase')identifier(row.order);
    const time=instant(row.at);
    check(time>=from&&time<to&&row.cohort===m.cohort,'period');
    check(!events.has(row.event),'duplicate');
    events.add(row.event);
    return {row,time};
  }).sort((a,b)=>a.time-b.time);
  for(const {row} of timeline){
    const stage=['view','cart','checkout','purchase'].indexOf(row.stage);
    check(stage===(next.get(row.visit)??0),'sequence');
    next.set(row.visit,stage+1);
    counts[stage]++;
    if(stage===3){
      check(!orders.has(row.order),'duplicate');
      orders.add(row.order);
    }
  }
  check(counts.every((n,i)=>n===m.funnel[i]),'totals');
}
async function pair(files,id,project,url){
  const raw=files.get(id+'.json');
  check(raw,'files');
  const exportData=parseSource(raw);
  let manifest,json;
  if(id==='M11' && !files.has('M11.manifest.json')){
    if(object(exportData)&&Array.isArray(exportData.rows))throw Object.assign(new Error('missing'),{source:'M11.manifest.json'});
    fields(exportData,['store','feed_price','feed_currency','feed_sku','exports']);
    fields(exportData.exports,['M11']);
    const item=exportData.exports.M11;
    fields(item,['manifest','json']);
    ({manifest,json}=item);
    check(exportData.store===true&&exportData.feed_price===manifest.price&&
      exportData.feed_currency===manifest.currency&&exportData.feed_sku===manifest.sku);
  }else{
    check(files.has(id+'.manifest.json'),'files');
    manifest=parseSource(files.get(id+'.manifest.json'));
    json=raw;
  }
  return verifyPair(id,manifest,json,project,url,false);
}
async function verifyPair(id,manifest,json,project,url,allowUnbound){
  const data=parseSource(json);
  const common=['factor','project','captured_at','source'];
  const unbound=allowUnbound&&!Object.hasOwn(manifest,'page_url')&&!Object.hasOwn(data,'page_url');
  if(!unbound)common.push('page_url');
  const extra={M11:['sku','variant','price','currency'],M18:['sku','warehouse','status'],
    M22:['from','to','cohort','funnel']}[id];
  fields(manifest,[...common,...extra,'row_count','max_age_seconds','sha256']);
  fields(data,[...common,'rows']);
  check(typeof json==='string'&&common.every(key=>typeof manifest[key]==='string'&&manifest[key]===data[key]));
  identifier(manifest.source);
  check(id===manifest.factor&&project===manifest.project&&(unbound||url===manifest.page_url),'scope');
  check(extra.every(key=>key==='funnel'
    ? Array.isArray(manifest[key])&&manifest[key].length===4&&manifest[key].every(v=>Number.isSafeInteger(v)&&v>=0)
    : typeof manifest[key]==='string'&&manifest[key].length>0));
  const age=Date.now()-instant(manifest.captured_at);
  check(Number.isSafeInteger(manifest.max_age_seconds)&&manifest.max_age_seconds>0&&
    age>=0&&age<=1000*manifest.max_age_seconds,'age');
  check(Array.isArray(data.rows)&&data.rows.length>0&&data.rows.length===manifest.row_count);
  const columns=id==='M22'?['event','visit','cohort','stage','at','order']:extra;
  for(const row of data.rows){
    fields(row,columns);
    check(columns.every(key=>key==='order'&&row.stage!=='purchase'
      ? !Object.hasOwn(row,key) : typeof row[key]==='string'&&row[key].length>0));
  }
  check(globalThis.crypto?.subtle,'https');
  const hash=await crypto.subtle.digest('SHA-256',encoder.encode(json));
  check(Array.from(new Uint8Array(hash),n=>n.toString(16).padStart(2,'0')).join('')===manifest.sha256,'hash');
  if(id==='M22')verifyFunnel(manifest,data.rows);
  else verifyProduct(manifest,data.rows);
  return {manifest,json};
}

// A direct import can be a native Merchant file or a packaged schema review.
// Older exports omit page_url in both records. Never drop an existing binding.
async function verifySingle(text,project,url){
  let parsed;
  try{parsed=JSON.parse(text);}catch{return;} // Generic JSON diagnostics belong to the workbench.
  if(!object(parsed))return;
  const review=Object.hasOwn(parsed,'exports')?parsed:parsed.schema_review;
  if(!object(review)||!Object.hasOwn(review,'exports'))return;
  parseSource(text);
  check(review.store===true&&object(review.exports)&&Object.keys(review.exports).length>0);
  if(review.exports.M11&&review.exports.M18)check(review.feed_sku===review.stock_sku,'sku');
  for(const [id,item] of Object.entries(review.exports)){
    check(['M11','M18','M22'].includes(id));
    fields(item,['manifest','json']);
    const {manifest:m,json}=item;
    check(object(m)&&typeof json==='string');
    await verifyPair(id,m,json,project,url,true);
    if(id==='M11'){
      check(review.feed_sku===m.sku,'item');
      check(review.feed_currency===m.currency&&typeof review.feed_price==='string'&&amount(review.feed_price)===amount(m.price),'price');
    }else if(id==='M18'){
      check(review.stock_sku===m.sku&&review.stock_status===m.status,'stock');
    }else check(JSON.stringify(review.funnel)===JSON.stringify(m.funnel),'totals');
  }
}

// The normal file reader owns draft edits. Only forward a selection after checking
// its immutable bytes, and never replay a change after a later selection or edit.
function guardSingle(original,service,project,url,run,errors,t){
  const message=document.createElement('p');
  message.id='shop-single-status';
  message.setAttribute('role','status');
  message.hidden=true;
  original.closest('label').after(message);
  const accepted=new WeakSet();
  const forward=()=>{
    const event=new Event('change',{bubbles:true});
    accepted.add(event);
    original.dispatchEvent(event);
  };
  let pending=null;
  function reset(){
    if(pending){
      pending=null;
      run.disabled=false;
    }
    if(!message.hidden){
      original.setCustomValidity('');
      original.removeAttribute('aria-invalid');
      const ids=original.getAttribute('aria-describedby')?.split(/\s+/).filter(id=>id!==message.id);
      if(ids?.length)original.setAttribute('aria-describedby',ids.join(' '));
      else original.removeAttribute('aria-describedby');
      message.hidden=true;
      message.textContent='';
    }
  }
  service.addEventListener('change',reset);
  document.getElementById('selected-url-id')?.addEventListener('change',reset);
  original.form.addEventListener('input',e=>{
    if(e.target!==original&&!e.target.closest('#shop-sources'))reset();
  });
  original.addEventListener('change',async event=>{
    reset();
    const file=original.files[0];
    if(accepted.has(event)||service.value!=='schema'||!file||!file.size||file.size>limit||/\.csv$/i.test(file.name))return;
    event.stopImmediatePropagation();
    const selected=url();
    pending=file;
    run.disabled=true;
    message.hidden=false;
    message.textContent=t('Проверяем файл…','Перевіряємо файл…','Checking file…');
    original.setCustomValidity(message.textContent);
    let problem;
    try{
      const bytes=await file.arrayBuffer();
      await verifySingle(new TextDecoder('utf-8',{fatal:true}).decode(bytes),project,selected);
    }catch(error){problem=Object.hasOwn(errors,error.message)?errors[error.message]:errors.format;}
    if(pending!==file)return;
    reset();
    if(original.files[0]!==file||service.value!=='schema'||url()!==selected)return;
    if(!problem){forward();return;}
    message.hidden=false;
    message.textContent=problem;
    original.setCustomValidity(problem);
    original.setAttribute('aria-invalid','true');
    original.setAttribute('aria-describedby',((original.getAttribute('aria-describedby')||'')+' '+message.id).trim());
    original.focus();
  },true);
  return forward;
}

async function assemble(selected,project,url,partial){
  check(selected.length>0&&selected.length<=6,'files');
  const files=new Map();
  let total=0;
  for(const file of selected){
    // Dashboard downloads include the project hostname. Never trust the filename for scope.
    const name=/^[a-zA-Z0-9.-]+-M11\.json$/.test(file.name)?'M11.json':file.name;
    check(/^M(?:11|18|22)(?:\.manifest)?\.json$/.test(name)&&!files.has(name),'files');
    total+=file.size;
    check(file.size>0&&total<=2*limit,'size');
    // Preserve any BOM on an input covered by an external checksum.
    try{
      const raw=new TextDecoder('utf-8',{fatal:true,ignoreBOM:true}).decode(await file.arrayBuffer());
      files.set(name,raw);
    }catch{
      throw Object.assign(new Error('format'),{source:name});
    }
  }
  // A manifest alone also selects the factor. Never silently skip a broken pair.
  const ids=['M11','M18','M22'].filter(id=>!partial||files.has(id+'.json')||files.has(id+'.manifest.json'));
  for(const id of ids){
    for(const name of id==='M11'?[id+'.json']:[id+'.json',id+'.manifest.json']){
      if(!files.has(name))throw Object.assign(new Error('missing'),{source:name});
    }
  }
  const exports={};
  for(const id of ids){
    try{exports[id]=await pair(files,id,project,url);}
    catch(error){error.source??=id;throw error;}
  }
  const feed=exports.M11?.manifest,stock=exports.M18?.manifest;
  if(feed&&stock)check(feed.sku===stock.sku,'sku');
  const review={store:true,exports};
  if(feed)Object.assign(review,{feed_sku:feed.sku,feed_price:feed.price,feed_currency:feed.currency});
  if(stock)Object.assign(review,{stock_sku:stock.sku,stock_status:stock.status});
  if(exports.M22)review.funnel=exports.M22.manifest.funnel;
  const raw=JSON.stringify({schema_review:review});
  check(encoder.encode(raw).length<=limit,'size');
  return raw;
}

export function mountShopSources(service,t){
  const by=id=>document.getElementById(id);
  const original=by('service-data-file'),draft=by('service-data'),run=by('service-run');
  const project=String(JSON.parse(by('workspace-config').textContent).project);
  const url=()=>by('selected-url')?.textContent;
  if(by('shop-sources')||by('shop-scope')||!original||!draft||!run)return;
  const html=by('service-html');
  if(html){
    const scope=document.createElement('p');
    scope.id='shop-scope';
    scope.className='av-help-subtitle';
    scope.textContent=t(
      'Для проверки разметки достаточно HTML страницы, в том числе страницы конкурента. Если у вас нет данных магазина, пропустите импорт. В отчёте у M11, M18 и M22 будет отметка «Не измерено». Это не ошибка страницы.',
      'Для перевірки розмітки достатньо HTML сторінки, зокрема сторінки конкурента. Якщо у вас немає даних магазину, пропустіть імпорт. У звіті біля M11, M18 і M22 буде позначка «Не виміряно». Це не помилка сторінки.',
      'Page HTML is enough to check markup, including on a competitor’s page. If you have no store data, skip the import. The report marks M11, M18 and M22 as “Not measured”. This is not a page error.');
    const priceHelp=document.createElement('details');
    priceHelp.id='shop-price-help';
    const summary=document.createElement('summary');
    summary.textContent=t('Почему M11 не сравнил цену?', 'Чому M11 не порівняв ціну?', 'Why was the price not compared in M11?');
    const hint=document.createElement('p');
    hint.className='av-help-subtitle';
    hint.textContent=t(
      'Сверьте ID товара в Merchant Center с артикулом (SKU) в разметке Product. В HTML выбранной страницы должно быть одно предложение Offer для этого артикула. Цена в результатах поиска на сайте может появиться только после загрузки JavaScript. Без однозначного совпадения «Не измерено» не означает расхождение цен.',
      'Звірте ID товару в Merchant Center з артикулом (SKU) у розмітці Product. В HTML вибраної сторінки має бути одна пропозиція Offer для цього артикула. Ціна в результатах пошуку на сайті може з’явитися лише після завантаження JavaScript. Якщо товар не вдалося однозначно визначити, «Не виміряно» не означає розбіжності цін.',
      'Check that the Merchant Center item ID matches the SKU in the Product markup. The selected page HTML should contain one Offer for that SKU. Search results may show the price only after JavaScript loads. If there is no unique match, “Not measured” does not mean that prices differ.');
    priceHelp.append(summary,hint);
    by('service-html-field').before(scope,priceHelp);
    const sync=()=>{
      scope.hidden=service.value!=='schema';
      priceHelp.hidden=scope.hidden;
      const ids=(html.getAttribute('aria-describedby')||'').split(/\s+/).filter(id=>id&&id!==scope.id);
      if(!scope.hidden)ids.push(scope.id);
      if(ids.length)html.setAttribute('aria-describedby',ids.join(' '));
      else html.removeAttribute('aria-describedby');
    };
    service.addEventListener('change',sync);
    by('selected-url-id')?.addEventListener('change',()=>queueMicrotask(sync));
    sync();
  }
  if(!globalThis.DataTransfer)return;
  const panel=document.createElement('details');
  panel.id='shop-sources';
  const add=(tag,text)=>{
    const el=document.createElement(tag);el.textContent=text;panel.append(el);return el;
  };
  add('summary',t('Объединить данные магазина','Об’єднати дані магазину','Combine store data'));
  const tip=add('p',t(
    'Выберите выгрузки для одной страницы. Используйте обезличенные данные. Подготовка заменит данные импорта в форме. Анализ запускается отдельно.',
    'Виберіть вивантаження для однієї сторінки. Використовуйте знеособлені дані. Підготовка замінить дані імпорту у формі. Аналіз запускається окремо.',
    'Select exports for one page. Use de-identified data. Preparing the files replaces the import in the form. Run the analysis separately.'));
  tip.id='shop-instructions';
  const allFiles=add('p','M11.json · M18.json · M18.manifest.json · M22.json · M22.manifest.json');
  add('p',t('Файл «домен-M11.json» из кабинета уже содержит M11.manifest.json.',
    'Файл «домен-M11.json» з кабінету вже містить M11.manifest.json.',
    'The domain-M11.json download already includes M11.manifest.json.'));
  const sources=add('ul','');
  for(const line of [
    t('M11 — цена и валюта варианта товара в фиде.','M11 — ціна й валюта варіанта товару у фіді.','M11 — product variant price and currency in the feed.'),
    t('M18 — наличие этого артикула на складе на дату выгрузки.','M18 — наявність цього артикулу на складі на дату експорту.','M18 — stock for the same SKU on the export date.'),
    t('M22 — просмотры, добавления в корзину, оформления и покупки одной группы посетителей.','M22 — перегляди, додавання в кошик, оформлення та покупки однієї групи відвідувачів.','M22 — views, cart additions, checkouts and purchases for the same visitor group.')
  ]){
    const item=document.createElement('li');
    item.textContent=line;
    sources.append(item);
  }
  const modeLabel=add('label',t('Какие данные проверить','Які дані перевірити','Data to check'));
  const mode=document.createElement('select');
  mode.id='shop-coverage';
  mode.add(new Option(t('Все три источника','Усі три джерела','All three sources'),'all'));
  mode.add(new Option(t('Только выбранные источники','Лише вибрані джерела','Selected sources only'),'selected'));
  modeLabel.append(mode);
  const modeHelp=add('p',t(
    'Можно загрузить один или два источника. Для каждого нужен полный комплект файлов. Остальные показатели останутся без измерений.',
    'Можна завантажити одне або два джерела. Для кожного потрібен повний комплект файлів. Решта показників залишаться без вимірювань.',
    'You can upload one or two sources. Include every required file for each source. Other metrics will remain unmeasured.'));
  modeHelp.id='shop-coverage-help';
  mode.setAttribute('aria-describedby',modeHelp.id);
  panel.insertBefore(modeLabel,allFiles);
  modeLabel.after(modeHelp);
  const label=add('label',t('Файлы магазина','Файли магазину','Store files'));
  const input=document.createElement('input');
  input.type='file';input.multiple=true;input.accept='.json,application/json';
  label.append(input);
  const button=add('button',t('Подставить в форму','Підставити у форму','Use in form'));
  button.type='button';button.className='secondary';
  const discard=add('button',t('Отменить замену','Скасувати заміну','Cancel replacement'));
  discard.id='shop-discard';discard.type='button';discard.className='secondary';
  const status=add('p','');status.id='shop-file-status';status.setAttribute('role','status');
  input.setAttribute('aria-describedby',tip.id+' '+status.id);
  const pending=t(
    'Подставьте выбранные файлы в форму или отмените замену.',
    'Підставте вибрані файли у форму або скасуйте заміну.',
    'Apply the selected files or cancel the replacement.');
  const errors={
    identifier:t('Проверьте идентификаторы в описании и строках выгрузки. Допускается от 1 до 80 символов из набора A–Z, a–z, 0–9, точка, дефис, подчёркивание и двоеточие.',
      'Перевірте ідентифікатори в описі та рядках вивантаження. Дозволено від 1 до 80 символів із набору A–Z, a–z, 0–9, крапка, дефіс, підкреслення й двокрапка.',
      'Check identifiers in the manifest and export rows. Use 1 to 80 characters from A–Z, a–z, 0–9, period, hyphen, underscore and colon.'),
    missing:t('Добавьте недостающий файл.','Додайте відсутній файл.','Add the missing file.'),
    item:t('Проверьте артикул и вариант или склад. Нужна одна совпадающая строка.','Перевірте артикул і варіант або склад. Потрібен один відповідний рядок.','Check the SKU and variant or warehouse. Exactly one row must match.'),
    price:t('Сверьте цену и валюту с файлом описания.','Звірте ціну й валюту з файлом опису.','Check the price and currency against the manifest.'),
    stock:t('Сверьте наличие товара с файлом описания.','Звірте наявність товару з файлом опису.','Check stock availability against the manifest.'),
    period:t('Проверьте период и группу посетителей.','Перевірте період і групу відвідувачів.','Check the date range and visitor group.'),
    sequence:t('Проверьте порядок этапов покупки для каждого визита.','Перевірте послідовність етапів купівлі для кожного візиту.','Check the order of purchase stages for each visit.'),
    ambiguous:t('В записи JSON повторяется поле. Сохраните каждое поле один раз и повторите импорт.','У записі JSON повторюється поле. Збережіть кожне поле один раз і повторіть імпорт.','A JSON field appears twice. Keep one value per field and import again.'),
    duplicate:t('Событие или заказ учтены дважды.','Подію або замовлення враховано двічі.','An event or order was counted twice.'),
    totals:t('Количество событий по этапам расходится с итогами.','Кількість подій за етапами не збігається з підсумками.','Stage counts differ from the totals.'),
    files:t('Проверьте список и имена файлов.','Перевірте список і назви файлів.','Check the list and file names.'),
    scope:t('Выберите файлы для текущего проекта и URL.','Виберіть файли для поточного проєкту та URL.','Choose files for the current project and URL.'),
    age:t('Проверьте даты выгрузки и срок действия.','Перевірте дати вивантаження та строк дії.','Check export dates and expiry.'),
    hash:t('Контрольная сумма не совпадает. Загрузите оригинал.','Контрольна сума не збігається. Завантажте оригінал.','Checksum mismatch. Use the original file.'),
    sku:t('Артикулы цены и остатка не совпадают.','Артикули ціни та залишку не збігаються.','Price and stock SKUs differ.'),
    size:t('Нужен непустой набор до 1 МиБ после объединения.','Потрібен непорожній набір до 1 МіБ після об’єднання.','The combined file must be nonempty and at most 1 MiB.'),
    https:t('Откройте кабинет по HTTPS.','Відкрийте кабінет через HTTPS.','Open the dashboard via HTTPS.'),
    format:t('Проверьте структуру JSON и поля выгрузки.','Перевірте структуру JSON і поля вивантаження.','Check the JSON structure and export fields.')
  };
  const forward=guardSingle(original,service,project,url,run,errors,t);
  let generation=0;
  const reset=()=>{
    generation++;panel.hidden=service.value!=='schema';
    const hasFiles=input.files.length>0;
    status.textContent=hasFiles?pending:'';
    input.setCustomValidity(status.textContent);
    input.removeAttribute('aria-invalid');
    panel.removeAttribute('aria-busy');button.disabled=!hasFiles;discard.hidden=!hasFiles;
  };
  // Staging a replacement is not a manual edit to the accepted import.
  input.addEventListener('input',event=>event.stopPropagation());
  input.addEventListener('change',reset);
  mode.addEventListener('input',event=>event.stopPropagation());
  const syncMode=()=>{
    allFiles.hidden=mode.value==='selected';
    modeHelp.hidden=!allFiles.hidden;
  };
  syncMode();
  mode.addEventListener('change',()=>{syncMode();reset();});
  for(const target of [service,by('selected-url-id')])target?.addEventListener('change',()=>{mode.value='all';syncMode();});
  input.addEventListener('invalid',event=>{
    event.preventDefault();
    panel.open=true;
    input.setAttribute('aria-invalid','true');
    input.focus();
  });
  const clear=()=>{input.value='';reset();};
  discard.addEventListener('click',()=>{
    clear();
    status.textContent=t('Замена отменена. Данные в форме сохранены.',
      'Заміну скасовано. Дані у формі збережено.','Replacement cancelled. Form data is unchanged.');
    input.focus();
  });
  for(const target of [service,by('selected-url-id'),original])target?.addEventListener('change',clear);
  draft.addEventListener('input',clear);
  button.addEventListener('click',async()=>{
    if(run.disabled){
      status.textContent=t('Дождитесь окончания предыдущей операции.','Дочекайтеся завершення попередньої операції.','Wait for the current operation to finish.');
      return;
    }
    const ticket=++generation,selected=url(),previous=draft.value;
    input.removeAttribute('aria-invalid');
    status.textContent=t('Проверяем файлы…','Перевіряємо файли…','Checking files…');
    button.disabled=true;panel.setAttribute('aria-busy','true');
    try{
      const raw=await assemble([...input.files],project,selected,mode.value==='selected');
      if(ticket!==generation)return;
      if(service.value!=='schema'||selected!==url()||draft.value!==previous||run.disabled){
        clear();
        return;
      }
      const transfer=new DataTransfer();
      transfer.items.add(new File([raw],'shop.json',{type:'application/json'}));
      original.files=transfer.files;
      forward();
      const ids=Object.keys(JSON.parse(raw).schema_review.exports);
      status.textContent=(ids.length<3?ids.join(' / ')+' · ':'')+t('Файл собран. При запуске проверим содержимое.','Файл зібрано. Під час запуску перевіримо вміст.','File assembled. Its contents will be checked on analysis.');
    }catch(error){
      if(ticket!==generation)return;
      input.setAttribute('aria-invalid','true');
      const reason=Object.hasOwn(errors,error.message)?errors[error.message]:errors.format;
      const source=error.message==='sku'?'M11 / M18':error.source;
      status.textContent=(source?source+' · ':'')+reason+' '+t('Исправьте файлы или отмените замену.',
        'Виправте файли або скасуйте заміну.','Correct the files or cancel the replacement.');
      input.setCustomValidity(status.textContent);
      input.focus();
    }finally{
      if(ticket===generation){
        button.disabled=!input.files.length;
        panel.removeAttribute('aria-busy');
      }
    }
  });
  original.closest('label').after(panel);
  reset();
}
