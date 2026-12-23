<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Finance/DemoQuote.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Finance\DemoQuote;
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);echo json_encode(['error'=>'METHOD_NOT_ALLOWED']);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {
 $db=SessionGuard::touchAndConnect();$id=Security::requireIdentity($_SESSION);Security::requireCsrf($_POST['csrf']??null);session_write_close();
 $project=filter_var($_POST['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if(!$project)throw new InvalidArgumentException('INVALID_PROJECT');
 $selected=$_POST['services']??[];if(!is_array($selected))throw new InvalidArgumentException('INVALID_SERVICES');
 DemoQuote::validateSelection($selected);
 $cat=DemoQuote::catalogue(__DIR__.'/../config/demo_prices_v61.json');
 $db->beginTransaction();
 try{
  Security::lockProjectAccess($db,$id['tenant_id'],$id['user_id'],$project,activeOnly:true);
  $q=$db->prepare('SELECT COUNT(*) FROM project_urls WHERE tenant_id=? AND project_id=?');
  $q->execute([$id['tenant_id'],$project]);$count=(int)$q->fetchColumn();
  if(!$count)throw new InvalidArgumentException('NO_SAVED_URLS');
  $overrides=DemoQuote::overrides($db,$id['tenant_id'],$selected);
  $db->commit();
 }catch(Throwable $error){
  if($db->inTransaction())$db->rollBack();
  throw $error;
 }
 $quote=DemoQuote::calculate($count,$selected,$cat,$overrides);
 if(array_key_exists('failed_units',$_POST)){
  require_once __DIR__.'/../src/Finance/PartialQuote.php';
  if(!is_array($_POST['failed_units']))throw new InvalidArgumentException('INVALID_FAILED_COUNT');
  $failed=[];
  foreach($_POST['failed_units'] as $service=>$raw){
   if(!is_string($raw)||!preg_match('/^(0|[1-9][0-9]{0,4})$/D',$raw))throw new InvalidArgumentException('INVALID_FAILED_COUNT');
   $failed[$service]=(int)$raw;
  }
  $quote['partial_scenario']=\AIVisiory\Finance\PartialQuote::preview($count,$selected,$cat,$overrides,$failed);
 }
 echo json_encode(['project_id'=>$project,'quote'=>$quote,'notice'=>'ДЕМО: это предварительный расчёт по условным затратам; оплатить или запустить анализ нельзя.'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
} catch(InvalidArgumentException|DomainException $e){http_response_code(422);echo json_encode(['error'=>$e->getMessage()]);}
catch(Throwable $e){
 $status=match($e->getMessage()){
  'UNAUTHENTICATED','SESSION_EXPIRED'=>401,
  'CSRF_INVALID','FORBIDDEN'=>403,
  default=>503,
 };
 if($status===503)error_log('Demo quote failed: '.get_class($e));
 http_response_code($status);
 echo json_encode(['error'=>$status===503?'QUOTE_UNAVAILABLE':$e->getMessage()]);
}
