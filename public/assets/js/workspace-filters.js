'use strict';
(()=>{
  // Keep each list's existing server endpoint, selection and pagination handlers.
  for(const form of document.querySelectorAll('form.workspace-filters')){
    const search=form.elements.namedItem('q');
    const nav=document.getElementById(form.id.replace('-filter','-pages'));
    if(!search||!nav)continue;
    let pending;
    const cancel=()=>{clearTimeout(pending);pending=undefined;};
    const submit=()=>{
      cancel();
      if(form.isConnected)form.requestSubmit();
    };
    const schedule=event=>{
      cancel();
      if(!event.isComposing)pending=setTimeout(submit,250);
    };
    search.addEventListener('input',schedule);
    search.addEventListener('compositionend',schedule);
    for(const select of form.querySelectorAll('select'))select.addEventListener('change',submit);
    form.addEventListener('submit',cancel);
    nav.addEventListener('click',event=>{
      if(pending===undefined||!event.target.closest('button[data-page]'))return;
      // A page number from the old search cannot be combined with a new term.
      event.preventDefault();
      event.stopImmediatePropagation();
      submit();
    },true);
    window.addEventListener('pagehide',cancel);
  }
})();
