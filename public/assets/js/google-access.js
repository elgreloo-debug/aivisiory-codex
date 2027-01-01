'use strict';
// One user gesture opens one Google popup. Callers receive only the scopes actually granted.
window.AivGoogleAccess=(()=>{
 const scopes=Object.freeze({
  ga4:'https://www.googleapis.com/auth/analytics.readonly',
  gsc:'https://www.googleapis.com/auth/webmasters.readonly'
 });
 function request(client,names,onSuccess,onError){
  const api=window.google?.accounts?.oauth2;
  let settled=false;
  const timer=setTimeout(()=>fail('timeout'),120000);
  function finish(){
   settled=true;
   clearTimeout(timer);
   window.removeEventListener('pagehide',cancel);
  }
  function cancel(){if(!settled)finish();}
  function fail(code){
   if(settled)return;
   finish();
   onError(code);
  }
  window.addEventListener('pagehide',cancel);
  if(!api){fail('script');return cancel;}
  try{
   api.initTokenClient({
    client_id:client,scope:names.map(name=>scopes[name]).join(' '),include_granted_scopes:false,
    prompt:names.length===1?'select_account consent':'select_account',
    error_callback:e=>fail(e?.type),
    callback:response=>{
     if(settled)return;
     if(!response?.access_token||response.error)return fail(response?.error);
     const seconds=Number(response.expires_in??3600);
     if(!Number.isFinite(seconds)||seconds<=0)return fail('timeout');
     let granted;
     try{granted=names.filter(name=>api.hasGrantedAllScopes(response,scopes[name]));}
     catch{return fail('access_denied');}
     if(!granted.length)return fail('access_denied');
     finish();
     onSuccess(granted,response.access_token,Math.min(3600,seconds)*1000);
    }
   }).requestAccessToken();
  }catch{fail('popup_failed_to_open');}
  return cancel;
 }
 function message(reason,tr){
  switch(reason){
   case 'popup_failed_to_open':return tr('Allow pop-ups for this site and try again.','Разрешите всплывающие окна для сайта и попробуйте ещё раз.','Дозвольте спливні вікна для сайту та спробуйте ще раз.');
   case 'popup_closed':return tr('Google sign-in was cancelled. Try again.','Окно Google закрыто. Попробуйте ещё раз.','Вікно Google закрито. Спробуйте ще раз.');
   case 'timeout':return tr('Sign-in timed out. Try again.','Время входа истекло. Попробуйте ещё раз.','Час входу минув. Спробуйте ще раз.');
   case 'script':return tr('Google did not load. Check content blockers and reload the page.','Не загрузился модуль Google. Проверьте блокировщики и обновите страницу.','Модуль Google не завантажився. Перевірте блокувальники й оновіть сторінку.');
   default:return tr('Google access was not granted. Select an account with access to this site.','Google не предоставил доступ. Выберите аккаунт с правами на этот сайт.','Google не надав доступу. Виберіть обліковий запис із правами на цей сайт.');
  }
 }
 return Object.freeze({request,message});
})();
