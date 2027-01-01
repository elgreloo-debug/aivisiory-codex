// One project inventory. Selecting a row only changes the workspace draft.
export function mountPages(service,t){
  const by=id=>document.getElementById(id);
  const config=JSON.parse(by('workspace-config').textContent);
  if(!config.project||by('service-pages-shared'))return;
  const panel=document.createElement('details');
  panel.id='service-pages-shared';
  const add=(parent,tag,text='')=>{
    const el=document.createElement(tag);el.textContent=text;parent.append(el);return el;
  };
  add(panel,'summary',t('Страницы проекта','Сторінки проєкту','Project pages'));
  add(panel,'p',t('Добавьте URL один раз для всех сервисов. Анализ запускается вручную.',
    'Додайте URL один раз для всіх сервісів. Аналіз запускається вручну.',
    'Add a URL once for all services. Start each analysis manually.'));
  const form=add(panel,'form');
  const input=add(form,'input');
  input.placeholder='https://'+(config.host||'example.com')+'/';
  input.required=true;input.maxLength=2048;input.setAttribute('aria-label',t('Адрес страницы','Адреса сторінки','Page URL'));
  const save=add(form,'button',t('+ Добавить URL','+ Додати URL','+ Add URL'));
  save.type='submit';
  const note=add(panel,'div');note.setAttribute('role','status');
  const controls=add(panel,'div');controls.className='shared-filters';
  const search=add(controls,'input');
  search.type='search';search.maxLength=2048;
  search.placeholder=t('Поиск по URL','Пошук за URL','Find a URL');
  search.setAttribute('aria-label',search.placeholder);
  const sort=add(controls,'select');
  sort.setAttribute('aria-label',t('Порядок добавления','Порядок додавання','Date added'));
  add(sort,'option',t('Сначала новые','Спочатку нові','Newest first')).value='new';
  add(sort,'option',t('Сначала старые','Спочатку старі','Oldest first')).value='old';
  const title=add(panel,'strong');
  const state=add(panel,'div');state.setAttribute('role','status');
  const list=add(panel,'ul');
  const more=add(panel,'button',t('↓ Показать ещё','↓ Показати ще','↓ Show more'));
  more.type='button';more.className='secondary';more.hidden=true;
  by('service-form').before(panel);
  const error=t('Не удалось загрузить список.','Не вдалося завантажити список.','Could not load the list.');
  const loading=t('Загрузка…','Завантаження…','Loading…');
  const selected=by('selected-url-id');
  let generation=0,next=null,timer,controller,displayed;
  async function request(data,signal){
    const body=new URLSearchParams({...data,project_id:config.project,csrf:by('intake-form').elements.csrf.value});
    const response=await fetch('/aivisiory/url-intake',{method:'POST',credentials:'same-origin',body,signal});
    const result=await response.json();
    if(!response.ok)throw Error(result.error||'failed');
    return result;
  }
  function mark(){
    for(const button of list.querySelectorAll('button'))
      button.setAttribute('aria-pressed',String(button.dataset.urlId===selected.value));
  }
  function append(row){
    const item=add(list,'li');
    const pick=add(item,'button',row.url);
    pick.type='button';pick.className='select-url secondary';
    pick.dataset.urlId=row.id;pick.dataset.url=row.url;
    if(row.report_id){
      const link=add(item,'a',t('Открыть отчёт','Відкрити звіт','View report'));
      link.href='/aivisiory/analysis-workspace?'+new URLSearchParams({
        project_id:config.project,service_report_id:row.report_id,lang:config.lang})+'#service-content';
    }else add(item,'small',t('Ожидает анализа','Очікує аналізу','Awaiting analysis'));
  }
  async function load(cursor=0){
    clearTimeout(timer);
    const token=++generation;
    controller?.abort();
    if(!panel.open)return;
    controller=new AbortController();
    displayed=service.value;
    title.textContent=service.selectedOptions[0]?.textContent||'';
    if(!cursor){list.replaceChildren();next=null;more.hidden=true;}
    more.disabled=true;state.textContent=loading;
    try{
      const result=await request({mode:'service_pages',service:service.value,q:search.value,sort:sort.value,cursor},controller.signal);
      if(token!==generation)return;
      result.rows.forEach(append);
      mark();
      next=result.next;
      more.hidden=!next;
      state.textContent=list.children.length?'':t('Нет страниц','Немає сторінок','No pages found');
    }catch{
      if(token===generation)state.textContent=error;
    }finally{if(token===generation)more.disabled=false;}
  }
  panel.addEventListener('toggle',()=>load());
  more.onclick=()=>load(next);
  sort.onchange=()=>load();
  search.oninput=()=>{
    ++generation;controller?.abort();clearTimeout(timer);more.disabled=true;
    timer=setTimeout(()=>load(),250);
  };
  service.addEventListener('change',()=>load());
  selected.addEventListener('change',()=>{
    mark();
    // Switching pages may restore the last service used on that page.
    queueMicrotask(()=>{if(service.value!==displayed)load();});
  });
  // Existing single and bulk intake update the same project inventory.
  const preview=by('intake-preview');
  if(preview)new MutationObserver(()=>{if(panel.open)load();}).observe(preview,{childList:true});
  document.addEventListener('workbench-saved',()=>load());
  window.addEventListener('focus',()=>{if(panel.open)load();});
  form.onsubmit=async event=>{
    event.preventDefault();
    if(save.disabled)return;
    const url=input.value;
    save.disabled=true;form.setAttribute('aria-busy','true');note.textContent=loading;
    try{
      const data=await request({mode:'save_page',url});
      if(input.value===url)input.value='';
      note.textContent=data.added?t('Добавлено во все сервисы.','Додано до всіх сервісів.','Added to all services.'):
        t('Страница уже есть в проекте.','Сторінка вже є в проєкті.','Page already saved.');
      search.value='';sort.value='new';
      by('url-filter')?.requestSubmit();
      load();
    }catch(e){
      note.textContent=['WRONG_DOMAIN','INVALID_URL'].includes(e.message)
        ?t('Укажите URL этого проекта.','Укажіть URL цього проєкту.','Enter a URL for this project.')
        :t('Не удалось сохранить URL.','Не вдалося зберегти URL.','Could not save the URL.');
    }finally{save.disabled=false;form.removeAttribute('aria-busy');}
  };
}
