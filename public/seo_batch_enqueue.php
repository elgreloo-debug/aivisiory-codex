<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Seo/PageCheckLimiter.php';require_once __DIR__.'/../src/Seo/SeoJobQueue.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Seo\PageCheckLimiter;use AIVisiory\Seo\SeoJobQueue;
require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';
use AIVisiory\Dashboard\ProjectRepository;
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');http_response_code(405);echo json_encode(['error'=>'METHOD_NOT_ALLOWED']);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try{
 $db=SessionGuard::touchAndConnect();$i=Security::requireIdentity($_SESSION);Security::requireCsrf($_POST['csrf']??null);
 $p=filter_var($_POST['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $rawIds=$_POST['url_ids']??null;
 $ids=is_string($rawIds)?json_decode($rawIds,false,4,JSON_THROW_ON_ERROR):null;
 if(!$p||!is_array($ids)||!array_is_list($ids)||count($ids)<1||count($ids)>10)throw new InvalidArgumentException('INVALID_SELECTION');
 $valid=[];foreach($ids as $raw){if(!is_int($raw)||$raw<1)throw new InvalidArgumentException('INVALID_URL_ID');$valid[$raw]=$raw;}
 if(!ProjectRepository::activeProject($db,$i['tenant_id'],$i['user_id'],$p))throw new RuntimeException('FORBIDDEN');
 $result=[];foreach($valid as $url){
  if(!Security::urlAccess($db,$i['tenant_id'],$p,$url)){$result[]=['url_id'=>$url,'status'=>'forbidden'];continue;}
  try{$job=SeoJobQueue::enqueueLimited($db,$i['tenant_id'],$p,$url,$i['user_id']);$result[]=['url_id'=>$url,'status'=>'queued','job_id'=>$job];}
  catch(Throwable $e){
   if($e->getMessage()==='FORBIDDEN'){$result[]=['url_id'=>$url,'status'=>'forbidden'];continue;}
   $result[]=['url_id'=>$url,'status'=>in_array($e->getMessage(),['SEO_CHECK_RATE_LIMIT','PROJECT_QUEUE_LIMIT','PROJECT_QUEUE_BUSY'],true)?'rate_limited':'unavailable'];}
 }
 http_response_code(207);echo json_encode(['results'=>$result,'charged'=>false]);
}catch(InvalidArgumentException|JsonException $e){http_response_code(422);echo json_encode(['error'=>'INVALID_REQUEST']);}
catch(Throwable $e){$status=Security::errorCode($e);http_response_code($status===500?503:$status);echo json_encode(['error'=>match($status){401=>'UNAUTHENTICATED',403=>'FORBIDDEN',default=>'QUEUE_UNAVAILABLE'}]);}
