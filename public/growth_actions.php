<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Growth/ActionTracker.php';
require_once __DIR__.'/../src/Growth/OpportunityEngine.php';
require_once __DIR__.'/../src/Growth/ActionPlan.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;

use AIVisiory\Growth\ActionTracker;
Security::headers();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST')throw new \RuntimeException('METHOD_NOT_ALLOWED');
 $db=SessionGuard::touchAndConnect();
 $identity=Security::requireIdentity($_SESSION);
 Security::requireCsrf($_POST['csrf']??null);session_write_close();
 $project=filter_var($_POST['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if(!$project)throw new \InvalidArgumentException('INVALID_PROJECT');
 $op=$_POST['operation']??'';

 if($op==='list') {
  $before=filter_var($_POST['before_id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
  if($before===false)throw new \InvalidArgumentException('INVALID_CURSOR');
  $rows=ActionTracker::list($db,$identity['tenant_id'],$identity['user_id'],$project,31,$before);
  $hasMore=count($rows)>30;if($hasMore)array_pop($rows);
  $result=['status'=>'OK','actions'=>$rows,'next_before_id'=>$hasMore?(int)end($rows)['id']:null];
 }elseif($op==='status') {
  $actionId=filter_var($_POST['action_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  $expected=$_POST['expected']??null;$next=$_POST['next']??null;
  if(!$actionId||!is_string($expected)||!is_string($next))throw new \InvalidArgumentException('INVALID_TRANSITION');
  $changed=ActionTracker::changeStatus($db,$identity['tenant_id'],$identity['user_id'],$project,$actionId,$expected,$next,$updatedAt);
  $result=['status'=>'OK','changed'=>$changed,'updated_at'=>$updatedAt];
 }else throw new \InvalidArgumentException('INVALID_OPERATION');
 echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
}catch(\Throwable $e){
 require_once __DIR__.'/../src/Growth/HttpError.php';
 \AIVisiory\Growth\HttpError::respond($e);
}
