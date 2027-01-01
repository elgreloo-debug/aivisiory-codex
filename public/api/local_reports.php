<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/HistoryNumberPrecision.php';
require_once __DIR__.'/../../src/Http/AnalysisMemoryGuard.php';
\AIVisiory\Http\AnalysisMemoryGuard::install();
require_once __DIR__.'/../../src/Json.php';
require_once __DIR__.'/../../src/Http/HttpWallDeadline.php';\AIVisiory\Http\HttpWallDeadline::beginForRequest();
require_once __DIR__.'/../../src/Security.php';require_once __DIR__.'/../../src/SessionGuard.php';require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/LocalAnalysis/LocalReportStore.php';require_once __DIR__.'/../../src/LocalAnalysis/WorkspaceText.php';
require_once __DIR__.'/../../src/LocalAnalysis/SynchronousAnalysisGate.php';
require_once __DIR__.'/../../src/NetworkAnalysis/NetworkReportStore.php';
require_once __DIR__.'/../../src/PageSet/PageSetStore.php';require_once __DIR__.'/../../src/PageSet/PageSetPdf.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';require_once __DIR__.'/../../src/ServiceWorkbench/MonitoringStore.php';require_once __DIR__.'/../../src/ServiceWorkbench/Csv.php';require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../../src/ServiceWorkbench/DatasetComparisonStore.php';require_once __DIR__.'/../../src/ServiceWorkbench/SavedMetricComparison.php';
require_once __DIR__.'/../../src/ServiceWorkbench/ServiceJourney.php';
use AIVisiory\ServiceWorkbench\Store as ServiceStore;use AIVisiory\PageSet\PageSetStore;use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Infrastructure\Db;use AIVisiory\LocalAnalysis\LocalReportStore;
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
$method=$_SERVER['REQUEST_METHOD']??'';if(!in_array($method,['GET','POST'],true)){http_response_code(405);header('Allow: GET, POST');echo '{"error":"METHOD_NOT_ALLOWED"}';exit;}
if((int)($_SERVER['CONTENT_LENGTH']??0)>1100000){http_response_code(413);echo '{"error":"REQUEST_TOO_LARGE"}';exit;}
if($method==='POST'){require_once __DIR__.'/../../src/Http/TemporaryStorageGate.php';AIVisiory\Http\TemporaryStorageGate::check($_GET['lang']??'en');}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
$syncAdmission=null;$db=null;
try {
 SessionGuard::touch();$identity=Security::requireIdentity($_SESSION);$request=$_GET;
 if($method==='POST'){
  Security::requireJsonContentType($_SERVER['CONTENT_TYPE']??null);$raw=file_get_contents('php://input',false,null,0,1100001);
  if(!is_string($raw)||strlen($raw)>1100000)throw new InvalidArgumentException('REQUEST_TOO_LARGE');
  $request=json_decode($raw,true,32,JSON_THROW_ON_ERROR);if(!is_array($request)||array_is_list($request))throw new InvalidArgumentException('INVALID_BODY');Security::requireCsrf($request['csrf']??null);
 }
 $project=filter_var($request['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$project)throw new InvalidArgumentException('INVALID_PROJECT');
 if(\AIVisiory\ServiceWorkbench\PilotLimits::enabled()&&session_status()===PHP_SESSION_ACTIVE&&!@session_write_close())throw new RuntimeException('SESSION_RELEASE_FAILED');
 $db=Db::connect();$tenant=$identity['tenant_id'];$user=$identity['user_id'];
 $kind=$request['report_kind']??'local';if(!is_string($kind)||!in_array($kind,['local','network','page_set','service'],true)||($method==='POST'&&$kind==='network'))throw new InvalidArgumentException('INVALID_REPORT_KIND');
 if(\AIVisiory\LocalAnalysis\SynchronousAnalysisGate::applies($method,$kind,$request))$syncAdmission=\AIVisiory\LocalAnalysis\SynchronousAnalysisGate::acquire($db,$tenant,$user,$project);
 if($kind==='service'){
  if($method==='POST'&&($request['service']??null)==='decline_detection')\AIVisiory\Serialization\HistoryNumberPrecision::requireRoundTripNumbers($raw);
  if(array_key_exists('groq_action',$request)){
   if($method!=='POST')throw new InvalidArgumentException('INVALID_GROQ_IMPORT');
   require_once __DIR__.'/../../src/AI/GroqImportRequest.php';
   $result=\AIVisiory\AI\GroqImportRequest::handle($db,$tenant,$user,$project,$request);http_response_code(!str_starts_with((string)$request['groq_action'],'job_')&&isset($result['report_id'])&&!($result['replayed']??false)?201:200);echo \AIVisiory\Serialization\Json::encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  }elseif(isset($request['monitor_action'])){
   $action=$request['monitor_action'];if(!is_string($action))throw new InvalidArgumentException('INVALID_MONITOR_ACTION');
   if($method==='POST'&&$action==='toggle'){$id=filter_var($request['monitor_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$enabled=$request['enabled']??null;if(!$id||!is_bool($enabled))throw new InvalidArgumentException('INVALID_MONITOR');$result=\AIVisiory\ServiceWorkbench\MonitoringStore::toggle($db,$tenant,$user,$project,$id,$enabled);}
   elseif($method==='GET'&&in_array($action,['rules','alerts'],true)){$page=filter_var($request['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);if(!$page)throw new InvalidArgumentException('INVALID_PAGE');$result=\AIVisiory\ServiceWorkbench\MonitoringStore::page($db,$tenant,$user,$project,$action,$page);}
   else throw new InvalidArgumentException('INVALID_MONITOR_ACTION');echo \AIVisiory\Serialization\Json::encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  }elseif($method==='GET'&&isset($request['compare_baseline'])){
   $baseline=filter_var($request['compare_baseline'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$current=filter_var($request['compare_current']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$page=filter_var($request['comparison_page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
   if(!$baseline||!$current||!$page||!is_string($request['group_by']??null)||strlen($request['group_by'])>100)throw new InvalidArgumentException('INVALID_COMPARISON');
   $filters=$request['comparison_filters']??[];if(!is_array($filters))throw new InvalidArgumentException('INVALID_COMPARISON_FILTERS');
   $scalar=$request['group_by']==='__metrics';$comparison=$scalar?\AIVisiory\ServiceWorkbench\SavedMetricComparison::get($db,$tenant,$user,$project,$baseline,$current,$filters,$page):\AIVisiory\ServiceWorkbench\DatasetComparisonStore::get($db,$tenant,$user,$project,$baseline,$current,explode(',',$request['group_by']),$filters,$page);
   $lang=\AIVisiory\LocalAnalysis\WorkspaceText::locale($request['lang']??'en');$record=$scalar?\AIVisiory\ServiceWorkbench\SavedMetricComparison::record($comparison,$project,$lang):\AIVisiory\ServiceWorkbench\DatasetComparisonStore::record($comparison,$project,$lang);
   if(($request['format']??null)==='pdf'){$pdf=\AIVisiory\ServiceWorkbench\Pdf::render($record,$lang);header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="AIVisiory-comparison-'.$baseline.'-'.$current.'-page-'.$page.'.pdf"');echo $pdf;}else echo \AIVisiory\Serialization\Json::encode(['comparison'=>$comparison,'display'=>$record['result']['detail']['metric_comparison']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  }elseif($method==='POST'){$service=$request['service']??null;$data=$request['data']??null;$key=$request['request_key']??null;$urlId=isset($request['url_id'])?filter_var($request['url_id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):null;if(!is_string($service)||!is_array($data)||!is_string($key)||$urlId===false)throw new InvalidArgumentException('INVALID_SERVICE_INPUT');$saved=ServiceStore::save($db,$tenant,$user,$project,$service,$data,$key,\AIVisiory\LocalAnalysis\WorkspaceText::locale($request['lang']??'en'),$urlId);
   $record=\AIVisiory\ServiceWorkbench\ServiceJourney::read($db,$tenant,$user,$project,$saved['report_id'],\AIVisiory\LocalAnalysis\WorkspaceText::locale($request['lang']??'en'));
   if(isset($_SERVER['HTTP_X_AIV_REPORT_DETAILS'])){
    require_once __DIR__.'/../../src/ServiceWorkbench/CompactServiceResponse.php';
    $record=\AIVisiory\ServiceWorkbench\CompactServiceResponse::prepare($record,$_SERVER['HTTP_X_AIV_REPORT_DETAILS']);
   }
   http_response_code($saved['replayed']?200:201);
   echo \AIVisiory\Serialization\Json::encode($saved+['saved'=>$record,'billing_status'=>'NOT_BILLABLE','charged_cents'=>0],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  }elseif(isset($request['report_id'])){$id=filter_var($request['report_id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id)throw new InvalidArgumentException('INVALID_REPORT');$record=ServiceStore::get($db,$tenant,$user,$project,$id);if(($request['format']??null)==='csv'){$csv=\AIVisiory\ServiceWorkbench\Csv::render($record);header('Content-Type: text/csv; charset=UTF-8');header('X-Content-Type-Options: nosniff');header('Content-Disposition: attachment; filename="AIVisiory-report-'.$id.'.csv"');echo $csv;}elseif(($request['format']??null)==='pdf'){$pdf=\AIVisiory\ServiceWorkbench\Pdf::render($record,\AIVisiory\LocalAnalysis\WorkspaceText::locale($request['lang']??'en'));header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="AIVisiory-report-'.$id.'.pdf"');echo $pdf;}else echo \AIVisiory\Serialization\Json::encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  }else{
   $page=filter_var($request['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
   $snapshot=isset($request['snapshot'])?filter_var($request['snapshot'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):null;
   $service=$request['service']??'all';$state=$request['state']??'all';$sort=$request['sort']??'newest';$q=$request['q']??'';
   if(!$page||$snapshot===false||!is_string($service)||!is_string($state)||!is_string($sort)||!is_string($q))throw new InvalidArgumentException('INVALID_FILTER');
   $lang=\AIVisiory\LocalAnalysis\WorkspaceText::locale($request['lang']??'en');
   $history=ServiceStore::page($db,$tenant,$user,$project,$page,$service,$state,$sort,$q,null,$lang,$snapshot);
   echo \AIVisiory\Serialization\Json::encode($history,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  }
 }elseif($kind==='page_set'){
  if($method==='POST'){$pages=$request['pages']??null;$key=$request['request_key']??null;if(!is_array($pages)||!is_string($key))throw new InvalidArgumentException('INVALID_PAGE_SET');$saved=PageSetStore::save($db,$tenant,$user,$project,$pages,$key,\AIVisiory\LocalAnalysis\WorkspaceText::locale($request['lang']??'en'));http_response_code($saved['replayed']?200:201);echo \AIVisiory\Serialization\Json::encode($saved+['saved'=>PageSetStore::get($db,$tenant,$user,$project,$saved['report_id']),'billing_status'=>'NOT_BILLABLE','charged_cents'=>0],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  }elseif(isset($request['report_id'])){$id=filter_var($request['report_id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id)throw new InvalidArgumentException('INVALID_REPORT');$record=PageSetStore::get($db,$tenant,$user,$project,$id);if(($request['format']??null)==='pdf'){$pdf=\AIVisiory\PageSet\PageSetPdf::render($record,\AIVisiory\LocalAnalysis\WorkspaceText::locale($request['lang']??'en'));header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="AIVisiory-page-set-'.$id.'.pdf"');echo $pdf;}else echo \AIVisiory\Serialization\Json::encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  }else{$page=filter_var($request['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);$q=$request['q']??'';$state=$request['state']??'all';$sort=$request['sort']??'newest';if(!$page||!is_string($q)||!is_string($state)||!is_string($sort))throw new InvalidArgumentException('INVALID_FILTER');echo \AIVisiory\Serialization\Json::encode(PageSetStore::page($db,$tenant,$user,$project,$page,$q,$state,$sort),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
 }elseif($method==='GET'&&$kind==='network'){
  if(isset($request['report_id'])){$networkId=filter_var($request['report_id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$networkId)throw new InvalidArgumentException('INVALID_REPORT');$network=\AIVisiory\NetworkAnalysis\NetworkReportStore::get($db,$tenant,$user,$project,$networkId);}else{$networkPage=filter_var($request['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);if(!$networkPage)throw new InvalidArgumentException('INVALID_PAGE');$nq=$request['q']??'';$ns=$request['state']??'all';$no=$request['sort']??'newest';if(!is_string($nq)||!is_string($ns)||!is_string($no))throw new InvalidArgumentException('INVALID_FILTER');$network=\AIVisiory\NetworkAnalysis\NetworkReportStore::page($db,$tenant,$user,$project,$networkPage,$nq,$ns,$no);}
  echo \AIVisiory\Serialization\Json::encode($network,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 }elseif($method==='POST'){
  $url=filter_var($request['url_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$html=$request['html']??null;$key=$request['request_key']??null;
  if(!$url||!is_string($html)||!is_string($key))throw new InvalidArgumentException('INVALID_INPUT');
  $httpEvidence=$request['http_evidence']??[];if(!is_array($httpEvidence))throw new InvalidArgumentException('INVALID_HTTP_EVIDENCE');
  $crawlEvidence=$request['crawl_evidence']??[];if(!is_array($crawlEvidence))throw new InvalidArgumentException('INVALID_CRAWL_EVIDENCE');
  $saved=LocalReportStore::save($db,$tenant,$user,$project,$url,$html,$key,\AIVisiory\LocalAnalysis\WorkspaceText::locale($request['lang']??'en'),$httpEvidence,$crawlEvidence);$data=LocalReportStore::get($db,$tenant,$user,$project,$saved['report_id']);
  http_response_code($saved['replayed']?200:201);echo \AIVisiory\Serialization\Json::encode($saved+['saved'=>$data,'billing_status'=>'NOT_BILLABLE','charged_cents'=>0],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 }elseif(isset($request['report_id'])){
  $id=filter_var($request['report_id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id)throw new InvalidArgumentException('INVALID_REPORT');echo \AIVisiory\Serialization\Json::encode(LocalReportStore::get($db,$tenant,$user,$project,$id),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 }else{
  $page=filter_var($request['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);$q=$request['q']??'';$state=$request['state']??'all';$sort=$request['sort']??'newest';if(!$page||!is_string($q)||!is_string($state)||!is_string($sort))throw new InvalidArgumentException('INVALID_FILTER');echo \AIVisiory\Serialization\Json::encode(LocalReportStore::page($db,$tenant,$user,$project,'reports',$page,$q,$state,$sort),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 }
}catch(InvalidArgumentException|JsonException $e){http_response_code($e->getMessage()==='UNSUPPORTED_CONTENT_TYPE'?415:422);echo \AIVisiory\Serialization\Json::encode(['error'=>in_array($e->getMessage(),['OVERLAPPING_GSC_ROWS','SELECTED_PAGE_MISMATCH','HISTORY_PRECISION_LOSS','INVALID_HISTORY','INVALID_CONTENT_CONTEXT','INVALID_SOURCE_CONTEXT','INVALID_SOURCE_TIMEZONE','INVALID_SOURCE_FILTERS','INVALID_GROQ_IMPORT','GROQ_INPUT_BINDING_MISMATCH','NATIVE_EVENT_METRIC_CONFLICT','INVALID_HTML','INVALID_HTML_INPUT','HTML_COMPLEXITY_LIMIT','CONTENT_LIMIT_EXCEEDED','INPUT_TOO_LARGE'],true)?$e->getMessage():'INVALID_REQUEST']);}
catch(DomainException $e){http_response_code(409);$known=['GROQ_CONSENT_INVALID','GROQ_CONSENT_MISMATCH_OR_EXPIRED','GROQ_QUOTE_EXPIRED','GROQ_QUOTE_EXPIRED_OR_CANCELLED','GROQ_EXECUTION_ALREADY_STARTED','INSUFFICIENT_FUNDS'];echo \AIVisiory\Serialization\Json::encode(['error'=>in_array($e->getMessage(),$known,true)?$e->getMessage():'IDEMPOTENCY_CONFLICT']);}
catch(Throwable $e){
 $busy=$e->getMessage()==='SYNCHRONOUS_ANALYSIS_BUSY';
 $code=match($e->getMessage()){'SYNCHRONOUS_ANALYSIS_BUSY','LOCAL_ANALYSIS_RATE_LIMIT','GROQ_ACTIVE_QUOTA','GROQ_PROJECT_QUEUE_LIMIT','GROQ_PROJECT_BUSY'=>429,'LOCAL_REPORT_NOT_FOUND','GROQ_JOB_NOT_FOUND'=>404,default=>Security::errorCode($e)};
 if($code===429)header('Retry-After: '.($busy?'1':'600'));
 http_response_code($code===500?503:$code);
 $body=['error'=>match($code){401=>'UNAUTHENTICATED',403=>'FORBIDDEN',404=>'NOT_FOUND',429=>$busy?'SYNCHRONOUS_ANALYSIS_BUSY':'RATE_LIMIT',default=>in_array($e->getMessage(),['GROQ_PRODUCTION_DISABLED','EXTERNAL_INTEGRATION_NOT_APPROVED','GROQ_TEST_DATABASE_REQUIRED'],true)?'GROQ_PRODUCTION_DISABLED':'SERVICE_UNAVAILABLE'}];
 // Preserve the existing error code for older clients.
 if($method==='POST'&&$code===403&&$e->getMessage()==='CSRF_INVALID')$body['reason']='FORM_EXPIRED';
 if($busy)$body['message']=\AIVisiory\ServiceWorkbench\Text::errors(\AIVisiory\LocalAnalysis\WorkspaceText::locale(is_string($request['lang']??null)?$request['lang']:'en'))['analysis_busy'];
 if($busy&&$method==='GET'&&($_SERVER['HTTP_SEC_FETCH_MODE']??'')==='navigate'){
  // Navigation errors must be readable without exposing internal codes or reflecting the URL.
  $lang=\AIVisiory\LocalAnalysis\WorkspaceText::locale(is_string($request['lang']??null)?$request['lang']:'en');
  $message=htmlspecialchars($body['message'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  header('Content-Type: text/html; charset=utf-8');
  echo '<!doctype html><html lang="'.$lang.'"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.$message.'</title><main><h1>'.$message.'</h1></main></html>';
 }else echo \AIVisiory\Serialization\Json::encode($body,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}finally{
 if($syncAdmission!==null&&$db instanceof PDO)try{\AIVisiory\LocalAnalysis\SynchronousAnalysisGate::release($db,$syncAdmission);}catch(Throwable $cleanup){error_log('SYNCHRONOUS_ADMISSION_RELEASE_FAILED');}
}
