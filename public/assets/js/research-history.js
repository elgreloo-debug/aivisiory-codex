'use strict';
(() => {
  const menu=document.getElementById('research-menu');
  const history=document.getElementById('private-history');
  // Demo reports have their own menu and link to a different catalog.
  if(!menu||!history||document.getElementById('report-filters'))return;
  for(const link of menu.querySelectorAll('a[href]')){
    const params=new URL(link.href).searchParams;
    if(params.get('view')!=='history')continue;
    const title=params.get('research')==='50'?history.dataset.keywords:history.dataset.geo;
    const number=link.querySelector('small');
    if(number&&title)link.replaceChildren(number,' '+title);
  }
  const toggle=menu.querySelector(':scope > summary');
  const mobile=matchMedia('(max-width:820px)');
  function resize(){
    if(!mobile.matches)menu.open=true;
    else if(!menu.contains(document.activeElement))menu.open=false;
  }
  resize();
  mobile.addEventListener('change',resize);
  menu.addEventListener('keydown',event=>{
    if(event.key!=='Escape'||!mobile.matches||!menu.open)return;
    event.preventDefault();
    toggle.focus();
    menu.open=false;
  });
})();

// Keep a native file control and its keyboard behaviour, with a localized caption.
(() => {
  const input=document.querySelector('#private-history input[name=snapshot]');
  if(!input)return;
  const form=input.form;
  const submit=form.querySelector('button[data-loading]');
  if(submit){
    const original=submit.textContent;
    let timer;
    const restore=()=>{
      clearTimeout(timer);
      submit.disabled=false;
      submit.textContent=original;
      form.removeAttribute('aria-busy');
    };
    form.addEventListener('submit',event=>{
      if(event.defaultPrevented)return;
      if(submit.disabled){event.preventDefault();return;}
      submit.disabled=true;
      submit.textContent=submit.dataset.loading;
      form.setAttribute('aria-busy','true');
      // A cancelled navigation can leave the original document active.
      timer=setTimeout(restore,15000);
    });
    window.addEventListener('pageshow',restore);
  }
  const caption=document.createElement('span');
  caption.id='history-file-label';
  caption.dir='auto';
  caption.setAttribute('aria-hidden','true');
  const choose={ru:'Выбрать файл',uk:'Вибрати файл',en:'Choose file'}[document.documentElement.lang];
  if(!choose)return;
  const refresh=()=>{caption.textContent=input.files[0]?.name||choose;};
  input.before(caption);
  input.parentElement.classList.add('history-file');
  input.addEventListener('change',refresh);
  window.addEventListener('pageshow',refresh);
  refresh();
})();
