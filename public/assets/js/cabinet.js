'use strict';
(()=>{
  const rail=document.querySelector('.client-rail');
  if(!rail)return;
  const jump=link=>{
    const target=document.getElementById(link.hash.slice(1));
    if(!target)return;
    const details=target.matches('details')?target:target.querySelector(':scope:is(#seo-menu,#monitor-panel) > details');
    if(details)details.open=true;
    if(!target.hasAttribute('tabindex'))target.tabIndex=-1;
    target.focus({preventScroll:true});
  };
  const google=document.getElementById('google-sources');
  const group=rail.querySelector('.cr-host');
  if(google&&group){
    const link=document.createElement('a');
    link.className='cr-anchor';
    link.href='#google-sources';
    link.textContent='GSC · GA4';
    group.before(link);
  }
  const anchors=Array.from(rail.querySelectorAll('.cr-anchor'));
  const sync=()=>{
    for(const link of anchors){
      if(link.hash===location.hash)link.setAttribute('aria-current','location');
      else link.removeAttribute('aria-current');
    }
  };
  for(const link of anchors){
    link.addEventListener('click',event=>{
      if(!event.ctrlKey&&!event.metaKey&&!event.shiftKey&&!event.altKey)jump(link);
    });
  }
  window.addEventListener('hashchange',sync);
  sync();
  const picker=document.getElementById('active-project');
  if(picker){
    // The browser may restore the previous form draft over the server's selected project.
    const selected=picker.querySelector('option[selected]')?.value??picker.value;
    const host=picker.querySelector('option[selected]')?.textContent||'';
    const labels={
      ru:['Отмена','Открыт проект','Проект ещё не открыт','Нет сети. Повторите переход после подключения.'],
      uk:['Скасувати','Відкрито проєкт','Проєкт ще не відкрито','Немає мережі. Повторіть перехід після підключення.'],
      en:['Cancel','Current project','No project open','Offline. Reconnect and try again.']
    };
    const [cancelLabel,current,empty,offline]=labels[document.documentElement.lang]||labels.en;
    const panel=document.createElement('div');
    panel.className='dashboard-project-choice';
    const status=document.createElement('span');
    status.id='dashboard-project-status';
    status.setAttribute('role','status');
    const cancel=document.createElement('input');
    cancel.type='button';
    cancel.id='dashboard-project-cancel';
    cancel.value=cancelLabel;
    panel.append(status,cancel);
    picker.form.append(panel);
    const currentProject=selected?current+' · '+host:empty;
    const update=()=>{
      const pending=picker.value!==selected;
      document.body.toggleAttribute('data-picking',pending);
      panel.hidden=!pending;
      status.textContent=pending?currentProject:'';
    };
    picker.addEventListener('change',update);
    picker.form.addEventListener('submit',event=>{
      if(navigator.onLine!==false||picker.value===selected)return;
      event.preventDefault();
      status.textContent=currentProject+'. '+offline;
    });
    window.addEventListener('online',update);
    update();
    const restore=()=>{
      picker.value=selected;
      update();
    };
    cancel.addEventListener('click',()=>{
      restore();
      picker.focus();
    });
    window.addEventListener('pageshow',restore);
    picker.addEventListener('keydown',event=>{
      if(event.key==='Escape'&&picker.value!==selected){
        event.preventDefault();
        restore();
      }
    });
  }
  const menu=document.querySelector('.account-links');
  if(menu){
    menu.addEventListener('keydown',event=>{
      if(menu.open&&event.key==='Escape'){
        menu.open=false;
        menu.querySelector('summary').focus();
      }
    });
    document.addEventListener('click',e=>{
      if(menu.open&&!menu.contains(e.target))menu.open=false;
    });
  }
})();
