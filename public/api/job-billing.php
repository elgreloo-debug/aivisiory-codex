<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Dashboard/ProjectRepository.php';
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/SessionGuard.php';
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Services/MySqlOfflineJobRepository.php';
require_once __DIR__.'/../../src/Finance/FixedJobQuoteRegistry.php';
require_once __DIR__.'/../../src/Finance/QuoteConfirmation.php';
require_once __DIR__.'/../../src/Finance/ConfirmedJobReservation.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
use AIVisiory\Infrastructure\Db;
use AIVisiory\Services\MySqlOfflineJobRepository as Jobs;
use AIVisiory\Finance\FixedJobQuoteRegistry as Pricing;
use AIVisiory\Finance\QuoteConfirmation;
use AIVisiory\Finance\ConfirmedJobReservation;
require_once __DIR__.'/../../src/Finance/MockWorkflow.php';
Security::headers();header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);header('Allow: POST');echo '{"error":"METHOD_NOT_ALLOWED"}';exit;}
if((int)($_SERVER['CONTENT_LENGTH']??0)>4096){http_response_code(413);echo '{"error":"REQUEST_TOO_LARGE"}';exit;}
if(session_status()!==PHP_SESSION_ACTIVE)session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {
 SessionGuard::touch();$identity=Security::requireIdentity($_SESSION);
 Security::requireJsonContentType($_SERVER['CONTENT_TYPE']??null);
 $raw=file_get_contents('php://input',false,null,0,4097);
 if(!is_string($raw)||strlen($raw)>4096)throw new \InvalidArgumentException('INVALID_BODY');
 $req=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
 if(!is_array($req)||array_is_list($req))throw new \InvalidArgumentException('INVALID_BODY');
 Security::requireCsrf($req['csrf']??null);
 $project=filter_var($req['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if(in_array($req['action']??null,['batch_quote','batch_confirm'],true)){
  if(!$project||!is_int($req['url_id']??null)||!is_array($req['job_ids']??null))throw new \InvalidArgumentException('INVALID_BATCH');
  $confirm=$req['action']==='batch_confirm';
  if($confirm&&(!is_string($req['confirmation_token']??null)||($req['consent']??null)!==true))throw new \InvalidArgumentException('EXPLICIT_CONSENT_REQUIRED');
  $db=Db::connect();
  if(!\AIVisiory\Dashboard\ProjectRepository::activeProject($db,$identity['tenant_id'],$identity['user_id'],$project))throw new \DomainException('FORBIDDEN');
  $result=ConfirmedJobReservation::batch($db,$identity['tenant_id'],$identity['user_id'],$project,$req['url_id'],$req['job_ids'],$confirm?$req['confirmation_token']:null);
  echo json_encode($result,JSON_THROW_ON_ERROR);exit;
 }
 $jobId=$req['job_id']??null;
 if(!$project||!is_string($jobId)||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$jobId))throw new \InvalidArgumentException('INVALID_IDENTITY');
 $action=$req['action']??null;
 if(!in_array($action,['quote','confirm'],true))throw new \InvalidArgumentException('INVALID_ACTION');
 $db=Db::connect();
 if(!\AIVisiory\Dashboard\ProjectRepository::activeProject($db,$identity['tenant_id'],$identity['user_id'],$project))throw new \DomainException('FORBIDDEN');
 $job=Jobs::read($db,$identity['user_id'],$project,$jobId);
 if(!$job||($action==='quote'&&!in_array($job['status'],['CREATED','VALIDATED'],true)))throw new \DomainException('JOB_NOT_QUOTABLE');
 $mock=\AIVisiory\Finance\MockWorkflow::enabled($db)&&str_starts_with($jobId,'report-');
 $quote=$mock?\AIVisiory\Finance\MockWorkflow::quote($job['service']):Pricing::commercial($job['service'],__DIR__.'/../../config/verified_fixed_prices.json');
 $secret=$mock?\AIVisiory\Finance\MockWorkflow::secret():(string)getenv('AIVISIORY_QUOTE_SIGNING_SECRET');
 if(strlen($secret)<32)throw new \DomainException('QUOTE_SIGNING_NOT_CONFIGURED');
 if($action==='quote'){
  $expires=time()+($mock?\AIVisiory\Finance\MockWorkflow::ttl():600);
  $token=QuoteConfirmation::issue($identity['user_id'],$project,$jobId,$quote,$expires,$secret);
  echo json_encode(['quote'=>$quote,'confirmation_token'=>$token,'expires_at'=>$expires,'requires_explicit_confirmation'=>true,'mock'=>$mock],JSON_THROW_ON_ERROR);
 }else{
  $token=$req['confirmation_token']??null;
  if(!is_string($token))throw new \InvalidArgumentException('MISSING_CONFIRMATION');
  $result=ConfirmedJobReservation::execute($db,$identity['user_id'],$project,$jobId,$quote,$token,time(),$secret,$identity['tenant_id']);
  echo json_encode(['reservation'=>$result,'charged_cents'=>0],JSON_THROW_ON_ERROR);
 }
}catch(\InvalidArgumentException|\JsonException $e){http_response_code(422);echo '{"error":"INVALID_REQUEST"}';}
catch(\DomainException $e){if($e->getMessage()==='MONTHLY_LIMIT_EXCEEDED'){http_response_code(409);echo '{"error":"MONTHLY_LIMIT_EXCEEDED"}';exit;}if($e->getMessage()==='CONFIRMATION_MISMATCH_OR_EXPIRED'){http_response_code(409);echo '{"error":"CONFIRMATION_EXPIRED"}';exit;}$status=$e->getMessage()==='FORBIDDEN'?403:409;http_response_code($status);echo json_encode(['error'=>$status===403?'FORBIDDEN':'QUOTE_OR_RESERVATION_UNAVAILABLE']);}
catch(\Throwable $e){
 $status=Security::errorCode($e);if($status===500)$status=503;
 http_response_code($status);
 echo json_encode(['error'=>match($status){401=>'UNAUTHENTICATED',403=>'FORBIDDEN',default=>'SERVICE_UNAVAILABLE'}]);
}
