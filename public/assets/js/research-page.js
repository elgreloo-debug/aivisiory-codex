'use strict';
(() => {
  const menu=document.getElementById('research-menu');
  if(!menu)return;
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
