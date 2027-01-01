// Assemble one product's three evidence files locally. PHP rechecks all rows on submission.
const limit=1048576;
const encoder=new TextEncoder();
const object=value=>value!==null&&typeof value==='object'&&!Array.isArray(value);
const check=(ok,code='format')=>{if(!ok)throw new Error(code);};
function fields(record,allowed){
  check(object(record)&&Object.keys(record).every(key=>allowed.includes(key)));
}
async function pair(files,id,project,url){
  const raw=files.get(id+'.json');
  check(raw,'files');
  const exportData=JSON.parse(raw);
  let manifest,json;
  if(id==='M11' && !files.has('M11.manifest.json')){
    fields(exportData,['store','feed_price','feed_currency','feed_sku','exports']);
    fields(exportData.exports,['M11']);
    const item=exportData.exports.M11;
    fields(item,['manifest','json']);
    ({manifest,json}=item);
    check(exportData.store===true&&exportData.feed_price===manifest.price&&
      exportData.feed_currency===manifest.currency&&exportData.feed_sku===manifest.sku);
  }else{
    check(files.has(id+'.manifest.json'),'files');
    manifest=JSON.parse(files.get(id+'.manifest.json'));
    json=raw;
  }
  const data=JSON.parse(json);
  const common=['factor','project','page_url','captured_at','source'];
  const extra={M11:['sku','variant','price','currency'],M18:['sku','warehouse','status'],
    M22:['from','to','cohort','funnel']}[id];
  fields(manifest,[...common,...extra,'row_count','max_age_seconds','sha256']);
  fields(data,[...common,'rows']);
  check(typeof json==='string'&&common.every(key=>typeof manifest[key]==='string'&&manifest[key]===data[key]));
  check(id===manifest.factor&&project===manifest.project&&url===manifest.page_url,'scope');
  check(extra.every(key=>key==='funnel'
    ? Array.isArray(manifest[key])&&manifest[key].length===4&&manifest[key].every(v=>Number.isSafeInteger(v)&&v>=0)
    : typeof manifest[key]==='string'&&manifest[key].length>0));
  const age=Date.now()-Date.parse(manifest.captured_at);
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
  return {manifest,json};
}

async function assemble(selected,project,url){
  check(selected.length===5||selected.length===6,'files');
  const files=new Map();
  let total=0;
  for(const file of selected){
    // Dashboard downloads include the project hostname. Never trust the filename for scope.
    const name=/^[a-zA-Z0-9.-]+-M11\.json$/.test(file.name)?'M11.json':file.name;
    check(/^M(?:11|18|22)(?:\.manifest)?\.json$/.test(name)&&!files.has(name),'files');
    total+=file.size;
    check(file.size>0&&total<=2*limit,'size');
    // Preserve any BOM on an input covered by an external checksum.
    const raw=new TextDecoder('utf-8',{fatal:true,ignoreBOM:true}).decode(await file.arrayBuffer());
    files.set(name,raw);
  }
  const [M11,M18,M22]=await Promise.all(['M11','M18','M22'].map(id=>pair(files,id,project,url)));
  const feed=M11.manifest,stock=M18.manifest;
  check(feed.sku&&feed.sku===stock.sku,'sku');
  const review={store:true,feed_sku:feed.sku,feed_price:feed.price,feed_currency:feed.currency,
    stock_sku:stock.sku,stock_status:stock.status,funnel:M22.manifest.funnel,exports:{M11,M18,M22}};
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
    by('service-html-field').before(scope);
    const sync=()=>{
      scope.hidden=service.value!=='schema';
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
    'Выберите выгрузки цены, наличия и покупок для одной страницы. Используйте обезличенные данные. Подготовка заменит данные импорта в форме. Анализ запускается отдельно.',
    'Виберіть дані ціни, наявності та покупок для однієї сторінки. Використовуйте знеособлені дані. Підготовка замінить дані імпорту у формі. Аналіз запускається окремо.',
    'Select price, stock and purchase exports for one page. Use de-identified data. Preparing the files replaces the import in the form. Run the analysis separately.'));
  tip.id='shop-instructions';
  add('p','M11.json · M18.json · M18.manifest.json · M22.json · M22.manifest.json');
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
    files:t('Проверьте список и имена файлов.','Перевірте список і назви файлів.','Check the list and file names.'),
    scope:t('Выберите файлы для текущего проекта и URL.','Виберіть файли для поточного проєкту та URL.','Choose files for the current project and URL.'),
    age:t('Проверьте даты выгрузки и срок действия.','Перевірте дати вивантаження та строк дії.','Check export dates and expiry.'),
    hash:t('Контрольная сумма не совпадает. Загрузите оригинал.','Контрольна сума не збігається. Завантажте оригінал.','Checksum mismatch. Use the original file.'),
    sku:t('Артикулы цены и остатка не совпадают.','Артикули ціни та залишку не збігаються.','Price and stock SKUs differ.'),
    size:t('Нужен непустой набор до 1 МиБ после объединения.','Потрібен непорожній набір до 1 МіБ після об’єднання.','The combined file must be nonempty and at most 1 MiB.'),
    https:t('Откройте кабинет по HTTPS.','Відкрийте кабінет через HTTPS.','Open the dashboard via HTTPS.'),
    format:t('Проверьте структуру JSON и поля выгрузки.','Перевірте структуру JSON і поля вивантаження.','Check the JSON structure and export fields.')
  };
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
      const raw=await assemble([...input.files],project,selected);
      if(ticket!==generation)return;
      if(service.value!=='schema'||selected!==url()||draft.value!==previous||run.disabled){
        clear();
        return;
      }
      const transfer=new DataTransfer();
      transfer.items.add(new File([raw],'shop.json',{type:'application/json'}));
      original.files=transfer.files;
      original.dispatchEvent(new Event('change',{bubbles:true}));
      status.textContent=t('Файл собран. При запуске проверим содержимое.','Файл зібрано. Під час запуску перевіримо вміст.','File assembled. Its contents will be checked on analysis.');
    }catch(error){
      if(ticket!==generation)return;
      input.setAttribute('aria-invalid','true');
      const reason=Object.hasOwn(errors,error.message)?errors[error.message]:errors.format;
      status.textContent=reason+' '+t('Исправьте файлы или отмените замену.',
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
