'use strict';
// External handler works with script-src 'self'; no inline event attributes.
document.addEventListener('submit',event=>{
 const form=event.target;
 if(!(form instanceof HTMLFormElement)||!form.hasAttribute('data-project-confirm'))return;
 if(!window.confirm(form.getAttribute('data-project-confirm')))event.preventDefault();
});
