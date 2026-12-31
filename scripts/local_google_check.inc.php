<?php if(PHP_SAPI!=='cli-server'||!isset($nonce)||empty($google)){http_response_code(404);exit;} ?>
<h1>Проверка Google</h1>
<?php if($loginClient!==''): ?>
<p>Серверная проверка входа AIVisiory. Профиль и токены не сохраняются.</p>
<strong role="status"><?=htmlspecialchars($loginStatus,ENT_QUOTES,'UTF-8')?></strong>
<?php if($redirectReady): ?>
<form method="post" action="/google/start"><input type="hidden" name="csrf" value="<?=$csrf?>"><button>Войти через Google</button></form>
<?php else: ?>
<p>В JSON отсутствует Authorized redirect URI. Добавьте его в Google Cloud и скачайте обновлённый JSON.</p>
<code><?=htmlspecialchars($redirect,ENT_QUOTES,'UTF-8')?></code>
<?php endif; ?>
<?php if(!$originReady): ?>
<p>Для отчётов добавьте в Authorized JavaScript origins адрес <code>http://localhost:8787</code> и обновите JSON.</p>
<?php return; endif; ?>
<?php endif; ?>
<p>Для веб-клиента OAuth укажите <code>http://localhost:8787</code> в Authorized JavaScript origins. Используйте публичный Client ID, без Client Secret.</p>
<label>Google · Client ID<input id="client" value="<?=htmlspecialchars($loginClient,ENT_QUOTES,'UTF-8')?>" autocomplete="off" placeholder="…apps.googleusercontent.com"></label>
<p>Выберите нужные сервисы по очереди. Google запросит согласие отдельно. Для Merchant Center запрашивается разрешение content. Проверка только читает список магазинов.</p>
<section></section>
<small>Результат показывает доступ к первой странице списка. Загружать статистику или менять данные эта проверка не будет. Для завершения закройте вкладку.</small>
<script nonce="<?=$nonce?>" src="https://accounts.google.com/gsi/client" async></script>
<script nonce="<?=$nonce?>">
const id=document.querySelector('#client'),section=document.querySelector('section');
const prefix='https://www.googleapis.com/auth/';
const checks=[
 ['Аккаунт Google','openid','https://openidconnect.googleapis.com/v1/userinfo','sub'],
 ['Google Analytics 4',prefix+'analytics.readonly','https://analyticsadmin.googleapis.com/v1beta/accountSummaries?pageSize=200','accountSummaries'],
 ['Search Console',prefix+'webmasters.readonly','https://www.googleapis.com/webmasters/v3/sites','siteEntry'],
 ['Merchant Center',prefix+'content','https://merchantapi.googleapis.com/accounts/v1/accounts?pageSize=10','accounts']
];
id.oninput=()=>section.querySelectorAll('output').forEach(o=>o.textContent='');
for(const [label,scope,url,field] of checks){
 const button=document.createElement('button'),out=document.createElement('output');
 button.textContent=label;out.setAttribute('aria-live','polite');section.append(button,out);
 button.onclick=()=>{
  if(!/^\d+-[a-z0-9-]+\.apps\.googleusercontent\.com$/.test(id.value.trim())){
   out.textContent='Проверьте формат Client ID.';return;
  }
  if(!window.google?.accounts?.oauth2){out.textContent='Библиотека Google недоступна. Проверьте подключение.';return}
  const lock=flag=>{id.disabled=flag;section.querySelectorAll('button').forEach(b=>b.disabled=flag)};
  lock(true);out.textContent='Ожидаем разрешение…';
  let done=false;
  const finish=message=>{if(done)return;done=true;clearTimeout(timer);out.textContent=message;lock(false)};
  const timer=setTimeout(()=>finish('Время ожидания истекло. Повторите вход.'),120000);
  try{
   const oauth=google.accounts.oauth2;
   oauth.initTokenClient({client_id:id.value.trim(),scope,include_granted_scopes:false,prompt:'select_account consent',
    error_callback:()=>finish('Окно закрыто или заблокировано.'),
    callback:async r=>{
     if(done)return;
     try{
      if(r.error||!r.access_token||!oauth.hasGrantedAllScopes(r,scope)){finish('Разрешение не получено.');return}
      const resp=await fetch(url,{headers:{Authorization:'Bearer '+r.access_token},credentials:'omit',redirect:'error',cache:'no-store'});
      if(!resp.ok){finish('Доступ не подтверждён · HTTP '+resp.status);return}
      const data=await resp.json();
      if(!data||typeof data!=='object'||Array.isArray(data)||data.error)throw Error();
      if(field==='sub'){finish(typeof data.sub==='string'&&data.sub?'Вход подтверждён':'Вход не подтверждён');return}
      const list=data[field]??[];
      if(!Array.isArray(list))throw Error();
      const count=field==='accountSummaries'?list.flatMap(a=>a.propertySummaries||[]).length:
       field==='siteEntry'?list.filter(site=>['siteOwner','siteFullUser','siteRestrictedUser'].includes(site.permissionLevel)).length:list.length;
      finish((count?'Доступно ресурсов — '+count:'Доступных ресурсов не найдено')+(data.nextPageToken?' (первая страница)':''));
     }catch{finish('Не удалось проверить ответ Google.')}
    }
   }).requestAccessToken();
  }catch{finish('Не удалось начать вход. Проверьте Client ID и адрес страницы.')}
 };
}
</script>
