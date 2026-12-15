<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Navigation/Breadcrumbs.php';require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';require_once __DIR__.'/../src/Finance/DemoQuote.php';
require_once __DIR__.'/../src/Dashboard/DashboardLocalization.php';
require_once __DIR__.'/../src/ServiceWorkbench/Catalog.php';
use AIVisiory\Dashboard\DashboardLocalization;
use AIVisiory\Navigation\Breadcrumbs;
use AIVisiory\ServiceWorkbench\Catalog;
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Infrastructure\Db;use AIVisiory\Dashboard\ProjectRepository;use AIVisiory\Finance\DemoQuote;
Security::headers();header('Cache-Control: no-store');session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
$locale=DashboardLocalization::locale($_GET['lang']??null);
$t=match($locale){
 'en'=>['title'=>'Demo service costs','dashboard'=>'Dashboard','admin'=>'Account operations','warning'=>'Demo values apply only to this account. No charges are made.','cost'=>'Demo cost per URL (microdollars)','enabled'=>'Available','yes'=>'Yes','no'=>'No','save'=>'Save','denied'=>'Access denied.','error'=>'Demo costs are unavailable or the request is invalid.'],
 'uk'=>['title'=>'Демонстраційна собівартість сервісів','dashboard'=>'Особистий кабінет','admin'=>'Керування акаунтом','warning'=>'Демонстраційні значення діють лише для цього акаунта. Кошти не списуються.','cost'=>'Умовна собівартість за URL (мікродолари)','enabled'=>'Доступний','yes'=>'Так','no'=>'Ні','save'=>'Зберегти','denied'=>'Доступ заборонено.','error'=>'Демонстраційна собівартість недоступна або запит некоректний.'],
 default=>['title'=>'Демо-себестоимость сервисов','dashboard'=>'Личный кабинет','admin'=>'Управление аккаунтом','warning'=>'Демонстрационные значения действуют только для этого аккаунта. Средства не списываются.','cost'=>'Условная себестоимость за URL (микродоллары)','enabled'=>'Доступен','yes'=>'Да','no'=>'Нет','save'=>'Сохранить','denied'=>'Доступ запрещён.','error'=>'Демо-себестоимость недоступна или запрос некорректен.'],
};
try {SessionGuard::touch();$id=Security::requireIdentity($_SESSION);$db=Db::connect();$role=ProjectRepository::membershipRole($db,$id['tenant_id'],$id['user_id']);if(!in_array($role,['owner','admin'],true)){http_response_code(403);exit($t['denied']);}
 $cat=DemoQuote::catalogue(__DIR__.'/../config/demo_prices_v61.json');$services=$cat['services'];
 if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
  Security::requireCsrf($_POST['csrf']??null);$service=$_POST['service_id']??'';$raw=$_POST['cost_microusd']??null;$enabled=($_POST['enabled']??'0')==='1'?1:0;
  if(!is_string($service)||!isset($services[$service])||!is_string($raw)||!preg_match('/^(0|[1-9][0-9]{0,8})$/D',$raw)||(int)$raw>100000000)throw new InvalidArgumentException('INVALID_PRICE');
  $q=$db->prepare('INSERT INTO demo_service_prices (tenant_id,service_id,cost_microusd,enabled,updated_by) VALUES (:t,:s,:c,:e,:u) ON DUPLICATE KEY UPDATE cost_microusd=VALUES(cost_microusd),enabled=VALUES(enabled),updated_by=VALUES(updated_by)');
  $q->execute(['t'=>$id['tenant_id'],'s'=>$service,'c'=>(int)$raw,'e'=>$enabled,'u'=>$id['user_id']]);header('Location: /aivisiory/demo-prices-admin?saved=1&lang='.$locale,true,303);exit;
 }
 $rows=DemoQuote::overrides($db,$id['tenant_id'],array_keys($services));$esc=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
 $crumbs=Breadcrumbs::render([Breadcrumbs::home($locale), ['label'=>$t['dashboard'],'url'=>'/aivisiory/dashboard?lang='.$locale], ['label'=>$t['title']]], $locale);
 $catalog=Catalog::all();
 header('Content-Type: text/html; charset=UTF-8');
 echo '<!doctype html><html lang="'.$esc($locale).'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
  .'<title>AIVisiory — '.$esc($t['title']).'</title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"></head>'
  .'<body><main class="shell">'.$crumbs.'<p><a href="/aivisiory/account/admin?lang='.$esc($locale).'">← '.$esc($t['admin']).'</a></p>'
  .'<h1>'.$esc($t['title']).'</h1><p>'.$esc($t['warning']).'</p>';
 foreach($services as $key=>$row){
  $cost=$rows[$key]['cost_microusd']??$row['cost_microusd'];$on=$rows[$key]['enabled']??(int)$row['enabled'];
  echo '<section class="panel"><form method="post"><h2>'.$esc(Catalog::title($key,$locale,$catalog)).'</h2>'
   .'<input type="hidden" name="csrf" value="'.$esc(Security::csrfToken()).'"><input type="hidden" name="service_id" value="'.$esc($key).'">'
   .'<label>'.$esc($t['cost']).' <input type="number" min="0" max="100000000" name="cost_microusd" value="'.$esc($cost).'" required></label>'
   .'<label>'.$esc($t['enabled']).' <select name="enabled"><option value="1"'.($on?' selected':'').'>'.$esc($t['yes']).'</option>'
   .'<option value="0"'.(!$on?' selected':'').'>'.$esc($t['no']).'</option></select></label><button type="submit">'.$esc($t['save']).'</button></form></section>';
 }
 echo '</main></body></html>';
} catch(Throwable $e){error_log('Demo price admin failed: '.get_class($e));http_response_code(503);echo $t['error'];}
