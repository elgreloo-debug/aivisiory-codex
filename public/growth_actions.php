<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Growth/ActionTracker.php';
require_once __DIR__.'/../src/Growth/TrustedActionSelection.php';
require_once __DIR__.'/../src/Growth/GscOpportunityService.php';
require_once __DIR__.'/../src/Growth/OpportunityEngine.php';
require_once __DIR__.'/../src/Growth/ActionPlan.php';
require_once __DIR__.'/../src/Google/GoogleConnections.php';
require_once __DIR__.'/../src/Google/GoogleMetrics.php';
require_once __DIR__.'/../src/Google/GoogleOAuth.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
use AIVisiory\Infrastructure\Db;
use AIVisiory\Growth\ActionTracker;
use AIVisiory\Growth\TrustedActionSelection;
use AIVisiory\Growth\GscOpportunityService;
Security::headers();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST')throw new \RuntimeException('METHOD_NOT_ALLOWED');
 SessionGuard::touch();
 $identity=Security::requireIdentity($_SESSION);
 Security::requireCsrf($_POST['csrf']??null);
 $project=filter_var($_POST['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if(!$project)throw new \InvalidArgumentException('INVALID_PROJECT');
 $op=$_POST['operation']??'';
 $db=Db::connect();
 if($op==='list') {
  $before=filter_var($_POST['before_id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
  if($before===false)throw new \InvalidArgumentException('INVALID_CURSOR');
  $rows=ActionTracker::list($db,$identity['tenant_id'],$identity['user_id'],$project,30,$before);
  $result=['status'=>'OK','actions'=>$rows,'next_before_id'=>count($rows)===30?(int)end($rows)['id']:null];
 }elseif($op==='save') {
  // Browser supplies an opaque key only. Evidence is refreshed from the bound GSC account.
  $key=$_POST['action_key']??null;
  $days=filter_var($_POST['days']??null,FILTER_VALIDATE_INT);
  if(!is_string($key)||!in_array($days,[7,28,90],true))throw new \InvalidArgumentException('INVALID_ACTION_SELECTION');
  $verified=GscOpportunityService::fetch($db,$identity['tenant_id'],$identity['user_id'],$project,$days);
  $action=TrustedActionSelection::select($verified['action_plan']??[],$key);
  $result=['status'=>'OK','action'=>ActionTracker::save($db,$identity['tenant_id'],$identity['user_id'],$project,$action)];
 }elseif($op==='status') {
  $actionId=filter_var($_POST['action_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  $expected=$_POST['expected']??null;$next=$_POST['next']??null;
  if(!$actionId||!is_string($expected)||!is_string($next))throw new \InvalidArgumentException('INVALID_TRANSITION');
  $changed=ActionTracker::changeStatus($db,$identity['tenant_id'],$identity['user_id'],$project,$actionId,$expected,$next);
  $result=['status'=>'OK','changed'=>$changed];
 }else throw new \InvalidArgumentException('INVALID_OPERATION');
 echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
}catch(\Throwable $e){
 error_log('Growth actions: '.get_class($e).' '.$e->getMessage());
 http_response_code($e instanceof \InvalidArgumentException?422:400);
 echo json_encode(['status'=>'ERROR','error'=>'Не удалось выполнить действие. Проверьте права доступа или обновите список.'],JSON_UNESCAPED_UNICODE);
}
