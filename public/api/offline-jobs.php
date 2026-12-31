<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Dashboard/ProjectRepository.php';
require_once __DIR__.'/../../src/HistoryNumberPrecision.php';
require_once __DIR__.'/../../src/Http/HttpWallDeadline.php';\AIVisiory\Http\HttpWallDeadline::beginForRequest();
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/SessionGuard.php';
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Services/MySqlOfflineJobRepository.php';
require_once __DIR__.'/../../src/Services/OfflineJobResultStore.php';
require_once __DIR__.'/../../src/Services/OfflineJobQueue.php';require_once __DIR__.'/../../src/Finance/MockWorkflow.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
use AIVisiory\Infrastructure\Db;
use AIVisiory\Services\MySqlOfflineJobRepository as Jobs;
Security::headers();header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
$method=$_SERVER['REQUEST_METHOD']??'';
if(!in_array($method,['GET','POST'],true)){http_response_code(405);header('Allow: GET, POST');echo '{"error":"METHOD_NOT_ALLOWED"}';exit;}
if((int)($_SERVER['CONTENT_LENGTH']??0)>2200000){http_response_code(413);echo '{"error":"REQUEST_TOO_LARGE"}';exit;}
if(session_status()!==PHP_SESSION_ACTIVE)session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {
 SessionGuard::touch();$identity=Security::requireIdentity($_SESSION);
 $request=$_GET;
 if($method==='POST'){
  Security::requireJsonContentType($_SERVER['CONTENT_TYPE']??null);
  $raw=file_get_contents('php://input',false,null,0,2200001);
  if(!is_string($raw)||strlen($raw)>2200000)throw new InvalidArgumentException('REQUEST_TOO_LARGE');
  $request=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
  if(!is_array($request)||array_is_list($request))throw new InvalidArgumentException('INVALID_BODY');
  Security::requireCsrf($request['csrf']??null);
 }
 $project=filter_var($request['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if(!$project)throw new InvalidArgumentException('INVALID_PROJECT');
 $db=Db::connect();
 if(!\AIVisiory\Dashboard\ProjectRepository::activeProject($db,$identity['tenant_id'],$identity['user_id'],$project))throw new RuntimeException('FORBIDDEN');
 if($method==='POST'&&($request['action']??null)==='from_report'){
  require_once __DIR__.'/../../src/ServiceWorkbench/JobBridge.php';
  $report=filter_var($request['report_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  if(!$report||!is_array($request['data']??null)||!is_string($request['lang']??null))throw new InvalidArgumentException('INVALID_REPORT_INPUT');
  if(isset($request['data']['history']))\AIVisiory\Serialization\HistoryNumberPrecision::requireRoundTripNumbers($raw);
  $record=\AIVisiory\ServiceWorkbench\JobBridge::prepare($db,$identity['tenant_id'],$identity['user_id'],$project,$report,$request['data'],$request['lang']);
  echo json_encode(['job'=>$record,'billing_status'=>'NOT_BILLABLE','charged_cents'=>0],JSON_THROW_ON_ERROR);exit;
 }
 if($method==='GET'&&($request['action']??null)==='list'){
  require_once __DIR__.'/../../src/Services/JobHistory.php';$page=filter_var($request['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);if(!$page||!is_string($request['status']??'all'))throw new InvalidArgumentException('INVALID_JOB_FILTER');
  echo json_encode(\AIVisiory\Services\JobHistory::page($db,$identity['user_id'],$project,$page,$request['status']??'all')+['mock_enabled'=>\AIVisiory\Finance\MockWorkflow::enabled($db)],JSON_THROW_ON_ERROR);exit;
 }
 if($method==='POST'&&($request['action']??null)==='fund_mock_wallet'){
  echo json_encode(\AIVisiory\Finance\MockWorkflow::fund($db,$identity['user_id']),JSON_THROW_ON_ERROR);exit;
 }
 $jobId=$request['job_id']??null;
 if(!is_string($jobId)||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$jobId))throw new InvalidArgumentException('INVALID_JOB_ID');
 if($method==='GET'&&($request['format']??null)==='charged_pdf'){
  if(!preg_match('/^report-([1-9][0-9]{0,18})$/D',$jobId,$match))throw new DomainException('REPORT_UNAVAILABLE');
  $lang=$request['lang']??'en';
  if(!in_array($lang,['en','ru','uk','ua'],true))throw new InvalidArgumentException('INVALID_LANGUAGE');
  require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
  require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
  $user=$identity['user_id'];$tenant=$identity['tenant_id'];
  $id=(int)$match[1];
  session_write_close();
  $db->beginTransaction();
  try{
   Security::lockProjectAccess($db,$tenant,$user,$project,activeOnly:true);
   // Job, ledger and saved page must all belong to this account. Never render the free preview as a paid result.
   $q=$db->prepare("SELECT o.id,o.charged_cents,o.quote_snapshot_json,j.service_id,r.created_at
    FROM offline_job_billing_links l
    JOIN wallet_accounts w ON w.user_id=l.user_id AND w.currency='USD'
    JOIN billable_operations o ON o.id=l.operation_id AND o.wallet_id=w.id
    JOIN offline_analysis_jobs j ON j.user_id=l.user_id AND j.project_id=l.project_id AND j.job_id=l.job_id
    JOIN offline_analysis_job_results r ON r.user_id=j.user_id AND r.project_id=j.project_id AND r.job_id=j.job_id
    JOIN service_runs s ON s.id=? AND s.tenant_id=? AND s.project_id=l.project_id AND s.user_id=l.user_id AND s.service_id=j.service_id
    WHERE l.user_id=? AND l.project_id=? AND l.job_id=? AND j.status='SUCCEEDED' AND o.state='CHARGED'
     AND o.service_id=j.service_id AND o.charged_cents=o.quote_cents AND o.charged_cents>0 AND o.reserved_cents=0
     AND (SELECT COUNT(*) FROM wallet_ledger x WHERE x.wallet_id=w.id AND x.operation_id=o.id AND x.event_type='CHARGE_AND_RELEASE')=1
     AND (SELECT SUM(-x.available_delta_cents-x.reserved_delta_cents) FROM wallet_ledger x WHERE x.wallet_id=w.id AND x.operation_id=o.id AND x.event_type='CHARGE_AND_RELEASE')=o.charged_cents
     AND NOT EXISTS(SELECT 1 FROM wallet_ledger x WHERE x.wallet_id=w.id AND x.operation_id=o.id AND x.event_type='REFUND')");
   $q->execute([$id,$tenant,$user,$project,$jobId]);$paid=$q->fetch(PDO::FETCH_ASSOC);
   if(!$paid)throw new DomainException('REPORT_UNAVAILABLE');
   $quote=json_decode($paid['quote_snapshot_json'],true,64,JSON_THROW_ON_ERROR);
   $demo=($quote['mock']??false)===true;
   $result=\AIVisiory\Services\OfflineJobResultStore::read($db,$user,$project,$jobId);
   if(!$result||($result['service']??null)!==$paid['service_id']||($result['project_id']??null)!==$project
    ||($quote['service_id']??null)!==$paid['service_id']||($quote['client_price_cents']??null)!==(int)$paid['charged_cents']
    ||($quote['currency']??null)!=='USD'||($demo?!\AIVisiory\Finance\MockWorkflow::enabled($db):
        !\AIVisiory\Finance\OfflineJobSettlement::eligible($result,$paid['service_id'],$project)))
     throw new DomainException('REPORT_UNAVAILABLE');
   $saved=\AIVisiory\ServiceWorkbench\Store::get($db,$tenant,$user,$project,$id);
   if(($result['url']??null)!==($saved['result']['url']??null))throw new DomainException('REPORT_SCOPE_CHANGED');
   $db->commit();
  }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
  $saved['result']=$result;$saved['created_at']=$paid['created_at'];
  $pdf=\AIVisiory\ServiceWorkbench\Pdf::render($saved,$lang,['demo'=>$demo,'id'=>(int)$paid['id'],'cents'=>(int)$paid['charged_cents']]);
  header('Content-Type: application/pdf');
  header('Content-Disposition: attachment; filename="AIVisiory-'.($demo?'DEMO-':'').$jobId.'.pdf"');
  echo $pdf;exit;
 }
 if($method==='GET'){$record=Jobs::read($db,$identity['user_id'],$project,$jobId);if($record===null)throw new RuntimeException('JOB_NOT_FOUND');
  if(($request['include_result']??null)==='1' && $record['status']==='SUCCEEDED')$result=\AIVisiory\Services\OfflineJobResultStore::read($db,$identity['user_id'],$project,$jobId);}
 else {
  if(in_array($request['action']??null,['run_mock','review_mock'],true)){
   session_write_close();echo json_encode(\AIVisiory\Finance\MockWorkflow::execute($db,$identity['user_id'],$project,$jobId,$request['action']==='review_mock'),JSON_THROW_ON_ERROR);exit;
  }
  if(($request['action']??null)==='request_stop'){
   if(($request['confirm']??null)!==true)throw new InvalidArgumentException('CONFIRMATION_REQUIRED');
   require_once __DIR__.'/../../src/Services/OfflineJobStop.php';
   \AIVisiory\Services\OfflineJobStop::request($db,$identity['user_id'],$project,$jobId);
   http_response_code(202);
   echo '{"stop_state":"REQUESTED"}';exit;
  }
  if(($request['action']??null)==='cancel'){
   require_once __DIR__.'/../../src/Services/OfflineJobCancellation.php';
   echo json_encode(\AIVisiory\Services\OfflineJobCancellation::cancel($db,$identity['user_id'],$project,$jobId),JSON_THROW_ON_ERROR);exit;
  }
  // No client-controlled status transition: only server-owned executors may advance a job.
  if(!in_array(($request['action']??null),['create','enqueue'],true))throw new InvalidArgumentException('INVALID_ACTION');
  $action=$request['action'];
  if(str_starts_with($jobId,'report-'))throw new DomainException('RESERVED_JOB_PREFIX');
  if($action==='create' && !is_string($request['service']??null))throw new InvalidArgumentException('INVALID_ACTION');
  $service=$request['service']??null;
  $gatewayFile=__DIR__.'/../../src/Services/OfflineServiceGateway.php';require_once $gatewayFile;
  $gateway=new \AIVisiory\Services\OfflineServiceGateway(__DIR__.'/../../config/services.json');
  if($action==='create'){
   if(!in_array($service,$gateway->ids(),true))throw new InvalidArgumentException('UNKNOWN_SERVICE');
   $record=Jobs::create($db,$identity['user_id'],$project,\AIVisiory\Services\OfflineJobLifecycle::create($jobId,$service));
   http_response_code(201);
  }else{
   if(array_key_exists('service',$request)||!is_array($request['input']??null))throw new InvalidArgumentException('INVALID_ENQUEUE');
   if(isset($request['input']['history']))\AIVisiory\Serialization\HistoryNumberPrecision::requireRoundTripNumbers($raw);
   $record=\AIVisiory\Services\OfflineJobQueue::enqueue($db,$identity['user_id'],$project,$jobId,$request['input']);
  }
 }
 $billing=['billing_status'=>'NOT_BILLABLE','charged_cents'=>0];
 $q=$db->prepare('SELECT o.id,w.id AS wallet_id,o.state,o.charged_cents FROM offline_job_billing_links l JOIN billable_operations o ON o.id=l.operation_id JOIN wallet_accounts w ON w.id=o.wallet_id AND w.user_id=l.user_id WHERE l.user_id=? AND l.project_id=? AND l.job_id=?');$q->execute([$identity['user_id'],$project,$jobId]);$operation=$q->fetch(PDO::FETCH_ASSOC);
 if($operation){
  $q=$db->prepare("SELECT COALESCE(SUM(available_delta_cents),0) FROM wallet_ledger WHERE wallet_id=? AND operation_id=? AND event_type='REFUND'");$q->execute([$operation['wallet_id'],$operation['id']]);$refunded=(int)$q->fetchColumn();
  $q=$db->prepare("SELECT available_delta_cents AS amount_cents,created_at FROM wallet_ledger WHERE wallet_id=? AND operation_id=? AND event_type='REFUND' ORDER BY id DESC LIMIT 100");$q->execute([$operation['wallet_id'],$operation['id']]);$refunds=$q->fetchAll(PDO::FETCH_ASSOC);foreach($refunds as &$refund)$refund['amount_cents']=(int)$refund['amount_cents'];unset($refund);
  $billing=['billing_status'=>$operation['state'],'charged_cents'=>(int)$operation['charged_cents'],'refunded_cents'=>$refunded,'net_charged_cents'=>(int)$operation['charged_cents']-$refunded,'refund_history'=>$refunds,'refund_history_limit'=>100];
 }
 if(($record['stop_state']??null)==='AVAILABLE'&&($record['stop_until']??0)<=time())$record['stop_state']='REVIEW';
 echo json_encode(['job'=>$record,'mock_enabled'=>\AIVisiory\Finance\MockWorkflow::enabled($db)]+$billing+(isset($result)?['result'=>$result]:[]),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}catch(LengthException $e){http_response_code(413);echo '{"error":"REQUEST_TOO_LARGE"}';}
catch(InvalidArgumentException|JsonException $e){http_response_code($e->getMessage()==='UNSUPPORTED_CONTENT_TYPE'?415:422);echo '{"error":"INVALID_REQUEST"}';}
catch(DomainException $e){http_response_code(409);echo json_encode(['error'=>$e->getMessage()==='REPORT_METHOD_CHANGED'?'REPORT_METHOD_CHANGED':'JOB_CONFLICT']);}
catch(Throwable $e){$code=match($e->getMessage()){'UNAUTHENTICATED','SESSION_EXPIRED'=>401,'FORBIDDEN','CSRF_INVALID'=>403,'JOB_NOT_FOUND','LOCAL_REPORT_NOT_FOUND'=>404,'PROJECT_QUEUE_LIMIT','PROJECT_ACTIVE_LIMIT','PROJECT_QUEUE_BUSY'=>429,default=>503};http_response_code($code);echo json_encode(['error'=>match($code){401=>'UNAUTHENTICATED',403=>'FORBIDDEN',404=>'NOT_FOUND',429=>$e->getMessage(),default=>'SERVICE_UNAVAILABLE'}]);}
