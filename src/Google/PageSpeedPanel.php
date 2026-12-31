<?php
declare(strict_types=1);
namespace AIVisiory\Google;
use AIVisiory\Security\Security;
use AIVisiory\ServiceWorkbench\Text;
require_once __DIR__.'/ClientPageSpeed.php';
require_once __DIR__.'/../ServiceWorkbench/Text.php';

final class PageSpeedPanel {
 public static function post(ClientPageSpeed $client,int $project,string $lang,bool $inline=false):void {
  Security::requireCsrf($_POST['csrf']??null);
  $page=filter_var($_POST['page']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
  if($page===false)throw new \InvalidArgumentException('INVALID_PAGE');
  try{
   switch($_POST['action']??''){
    case 'remove':$client->remove();$result=['notice'=>'removed'];break;
    case 'save':$client->save(trim($_POST['key']??''));$result=['notice'=>'saved'];break;
    case 'run':$result=$client->run($page,$_POST['device']??'',$lang);break;
    default:throw new \InvalidArgumentException('INVALID_REQUEST');
   }
  }catch(\Throwable $e){
   $result=['notice'=>match($e->getMessage()){
    'PSI_ACCESS','PSI_QUOTA','PSI_WAIT','KEY_FORMAT','PAGESPEED_SCOPE_MISMATCH','PSI_NETWORK','PLATFORM_KEY_REQUIRED'=>$e->getMessage(),
    default=>'failure'}];
  }
  $_SESSION['psi'][$project]=[$page,$result];
  if($inline)return;
  $params=['project_id'=>$project,'lang'=>$lang,'focus_service'=>'pagespeed']+($page?['url_id'=>$page]:[]);
  header('Location: /aivisiory/analysis-workspace?'.http_build_query($params).'#pagespeed-connect',true,303);
  exit;
 }
 public static function render(ClientPageSpeed $client,int $project,array $selected,string $csrf,string $lang,bool $open,bool $google=false):void {
  $t=static fn($en,$ru,$uk)=>match($lang){'ru'=>$ru,'uk','ua'=>$uk,default=>$en};
  $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $page=(int)$selected['id'];
  [$last,$flash]=$_SESSION['psi'][$project]??[null,[]];
  unset($_SESSION['psi'][$project]);
  if($last!==$page)$flash=[];
  try{$state=$client->state();}catch(\Throwable){$state='offline';}
  $texts=[
   'unreadable'=>$t('Cannot read saved key. Replace or delete it.','Не удалось прочитать ключ. Замените или удалите его.','Не вдалося прочитати ключ. Замініть або видаліть його.'),
   'empty'=>$t('No key','Ключ не добавлен','Ключ не додано'),
   'saved'=>$t('Key saved. Run a test to verify it.','Ключ сохранён. Запустите проверку.','Ключ збережено. Запустіть перевірку.'),
   'verified'=>$t('Previously verified','Ключ ранее проверен','Ключ раніше перевірено'),
   'removed'=>$t('Key deleted','Ключ удалён','Ключ видалено'),
   'KEY_FORMAT'=>$t('Check the API key format.','Проверьте формат ключа.','Перевірте формат ключа.'),
   'PSI_NETWORK'=>$t('Google did not return a usable response.','Нет ответа от Google.','Немає відповіді від Google.'),
   'PSI_ACCESS'=>$t('Check the key, API access and URL.','Проверьте ключ, доступ к API и URL.','Перевірте ключ, доступ до API та URL.'),
   'PSI_QUOTA'=>$t('Google quota exceeded.','Квота Google исчерпана.','Квоту Google вичерпано.'),
   'PSI_WAIT'=>$t('Allow one minute between tests.','Между проверками нужна минута.','Між перевірками потрібна хвилина.'),
   'PAGESPEED_SCOPE_MISMATCH'=>$t('Google returned another URL or device.','Google вернул другой URL или устройство.','Google повернув інший URL або пристрій.'),
   'failure'=>$t('Test failed. No new report.','Ошибка. Новый отчёт не создан.','Помилка. Новий звіт не створено.'),
   'offline'=>$t('Server setup required.','Требуется настройка сервера.','Потрібне налаштування сервера.')
  ];
  $texts['PLATFORM_KEY_REQUIRED']=$texts['offline'];
  $common='<input type="hidden" name="csrf" value="'.$e($csrf).'"><input class="psi-page" type="hidden" name="page" value="'.$page.'">';
  $action='/aivisiory/analysis-workspace?'.($google?'google=1&amp;':'').'psi=1&amp;project_id='.$project.'&amp;lang='.$e($lang);
  ?>
  <section class="panel" id="pagespeed-connect"><details <?=($open||$flash)?'open':''?>>
   <summary>Google PageSpeed Insights · <?=$e($texts[$state])?></summary>
   <?php if(isset($flash['notice'])&&$flash['notice']!==$state):?><p role="status"><?=$e($texts[$flash['notice']]??$texts['failure'])?></p><?php endif?>
   <?php if(isset($flash['id'])):?><p class="psi-result" data-page="<?=$page?>" role="status">Lighthouse · <?=$e($flash['device'])?> · <?=$e($flash['score'])?>/100
    <?=$flash['lcp']!==null?' · LCP '.$e($flash['lcp']).' ms':''?>
    <?=$e(OfflinePageSpeed::metricSuffix($flash['lab_metrics']??[]))?>
    <a href="<?=$e(Text::link($project,$lang,$flash['id']).'#service-content')?>"><?=$t('Open report','Открыть отчёт','Відкрити звіт')?></a></p><?php endif?>
   <?php if($state!=='offline'):?>
   <p><?=$t('Use your own Google Cloud key restricted to PageSpeed Insights API. Only this project and your account can use it.',
    'Создайте свой ключ Google Cloud и ограничьте его сервисом PageSpeed Insights API. Он доступен только вам в этом проекте.',
    'Створіть власний ключ Google Cloud та обмежте його сервісом PageSpeed Insights API. Він доступний лише вам у цьому проєкті.')?>
   <?=$t('The server sends this request. Website-restricted browser keys cannot be used here.',
    'Запрос отправляет сервер. Ключ с ограничением Websites для браузера здесь не подходит.',
    'Запит надсилає сервер. Ключ з обмеженням Websites для браузера тут не підходить.')?>
   <a rel="noopener noreferrer" target="_blank" href="https://developers.google.com/speed/docs/insights/v5/get-started#APIKey"><?=$t('Get a key','Получить ключ','Отримати ключ')?></a></p>
   <form method="post" class="line" action="<?=$action?>" autocomplete="off"><?=$common?>
    <label>Google PageSpeed API key <input type="password" autocomplete="new-password" name="key" required minlength="30" maxlength="128"></label>
    <button name="action" value="save"><?=$state==='empty'?$t('Save key','Сохранить ключ','Зберегти ключ'):$t('Replace key','Заменить ключ','Замінити ключ')?></button>
   </form>
   <?php if($state!=='empty'):?>
   <form method="post" action="<?=$action?>"><?=$common?><button class="secondary" name="action" value="remove"><?=$t('Disconnect and delete key','Отключить и удалить ключ','Відключити й видалити ключ')?></button></form>
   <?php if($state!=='unreadable'):?>
   <p><?=$t('Google receives this full URL. Use public pages only. One run uses your quota.','Google получит полный URL. Выбирайте только публичные страницы. Проверка использует вашу квоту.','Google отримає повний URL. Обирайте лише публічні сторінки. Перевірка використовує вашу квоту.')?></p>
   <p id="psi-select" <?=$page?'hidden':''?>><?=$t('Select a saved page above.','Выберите сохранённую страницу выше.','Виберіть збережену сторінку вище.')?></p>
   <p id="psi-target"><?=$e($selected['url'])?></p>
   <form method="post" class="line" action="<?=$action?>"><?=$common?>
    <label><?=$t('Device','Устройство','Пристрій')?> <select name="device"><option value="mobile"><?=$t('Mobile','Телефон','Телефон')?></option><option value="desktop"><?=$t('Desktop','Компьютер','Комп’ютер')?></option></select></label>
    <button id="psi-run" name="action" value="run" <?=$page?'':'disabled'?>><?=$t('Test selected page','Проверить выбранную страницу','Перевірити вибрану сторінку')?></button>
   </form>
   <?php endif;endif;endif?>
  </details></section>
  <?php
 }
}
