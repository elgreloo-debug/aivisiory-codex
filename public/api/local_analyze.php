<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/HistoryNumberPrecision.php';
require_once __DIR__.'/../../src/Http/AnalysisMemoryGuard.php';
\AIVisiory\Http\AnalysisMemoryGuard::install();
require_once __DIR__.'/../../src/Json.php';
require_once __DIR__.'/../../src/Http/HttpWallDeadline.php';\AIVisiory\Http\HttpWallDeadline::beginForRequest();
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/SessionGuard.php';
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/LocalAnalysis/SynchronousAnalysisGate.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Text.php';
require_once __DIR__.'/../../src/Services/OfflineServiceGateway.php';
require_once __DIR__.'/../../src/Services/LocalPageBundle.php';
require_once __DIR__.'/../../src/LocalAnalysis/LocalReportStore.php';
require_once __DIR__.'/../../src/LocalAnalysis/WorkspaceText.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
use AIVisiory\Infrastructure\Db;
use AIVisiory\Services\OfflineServiceGateway;
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);echo \AIVisiory\Serialization\Json::encode(['error'=>'METHOD_NOT_ALLOWED']);exit;}
if((int)($_SERVER['CONTENT_LENGTH']??0)>1100000){http_response_code(413);echo \AIVisiory\Serialization\Json::encode(['error'=>'REQUEST_TOO_LARGE']);exit;}
if($_SERVER['REQUEST_METHOD']==='POST'){require_once __DIR__.'/../../src/Http/TemporaryStorageGate.php';\AIVisiory\Http\TemporaryStorageGate::check($_GET['lang']??'en');}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
$syncAdmission=null;$db=null;
try {
 SessionGuard::touch();$identity=Security::requireIdentity($_SESSION);
 Security::requireJsonContentType($_SERVER['CONTENT_TYPE']??null);
 $raw=file_get_contents('php://input',false,null,0,1100002);
 if(!is_string($raw)||strlen($raw)>1100000)throw new InvalidArgumentException('REQUEST_TOO_LARGE');
 $request=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
 if(!is_array($request))throw new InvalidArgumentException('INVALID_BODY');
 Security::requireCsrf($request['csrf']??null);
 $project=filter_var($request['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if(!$project)throw new InvalidArgumentException('INVALID_PROJECT');
 if(\AIVisiory\ServiceWorkbench\PilotLimits::enabled()&&session_status()===PHP_SESSION_ACTIVE&&!session_write_close())throw new RuntimeException('SESSION_RELEASE_FAILED');
 $db=Db::connect();
 if(!Security::projectAccess($db,$identity['tenant_id'],$identity['user_id'],$project))throw new RuntimeException('FORBIDDEN');
 $syncAdmission=\AIVisiory\LocalAnalysis\SynchronousAnalysisGate::acquire($db,$identity['tenant_id'],$identity['user_id'],$project);
 $service=$request['service']??null;$input=$request['input']??null;
 if(!is_string($service)||!is_array($input))throw new InvalidArgumentException('INVALID_INPUT');
 if(isset($input['html'])&&is_string($input['html'])&&strlen($input['html'])>1048576)throw new InvalidArgumentException('HTML_TOO_LARGE');
 if($service==='decline_detection')\AIVisiory\Serialization\HistoryNumberPrecision::requireRoundTripNumbers($raw);
 $gateway=new OfflineServiceGateway(__DIR__.'/../../config/services.json');
 if($service==='page_bundle'&&isset($input['diagnostic_version'])){
  $scope=\AIVisiory\LocalAnalysis\LocalReportStore::project($db,$identity['tenant_id'],$identity['user_id'],$project);
  if(!is_string($input['url']??null))throw new InvalidArgumentException('INVALID_URL');
  $input['url']=\AIVisiory\Dashboard\UrlIntake::normalize($input['url'],$scope['hostname']);
  $input['project_id']=$project;$input['lang']=\AIVisiory\LocalAnalysis\WorkspaceText::locale($input['lang']??'en');$input['diagnostic_version']='v272';
 }
 $result=$service==='page_bundle' ? \AIVisiory\Services\LocalPageBundle::run($input) : $gateway->executeVerified($service,$input);
 echo \AIVisiory\Serialization\Json::encode(['billing_status'=>'NOT_BILLABLE','charged_cents'=>0,'result'=>$result],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
} catch(InvalidArgumentException|JsonException $e){$media=$e->getMessage()==='UNSUPPORTED_CONTENT_TYPE';http_response_code($media?415:422);echo \AIVisiory\Serialization\Json::encode(['error'=>$media?'UNSUPPORTED_MEDIA_TYPE':(in_array($e->getMessage(),['HISTORY_PRECISION_LOSS','CONTENT_LIMIT_EXCEEDED','HTML_COMPLEXITY_LIMIT'],true)?$e->getMessage():'INVALID_REQUEST')]);}
catch(Throwable $e){
 $busy=$e->getMessage()==='SYNCHRONOUS_ANALYSIS_BUSY';$status=$busy?429:Security::errorCode($e);if($busy)header('Retry-After: 1');http_response_code($status===500?503:$status);
 $body=['error'=>match($status){401=>'UNAUTHENTICATED',403=>'FORBIDDEN',429=>'SYNCHRONOUS_ANALYSIS_BUSY',500=>'LOCAL_ANALYSIS_UNAVAILABLE',default=>'REQUEST_FAILED'}];
 if($busy)$body['message']=\AIVisiory\ServiceWorkbench\Text::errors(\AIVisiory\LocalAnalysis\WorkspaceText::locale(is_string($request['lang']??null)?$request['lang']:'en'))['analysis_busy'];
 echo \AIVisiory\Serialization\Json::encode($body);
}finally{if($syncAdmission!==null&&$db instanceof PDO)try{\AIVisiory\LocalAnalysis\SynchronousAnalysisGate::release($db,$syncAdmission);}catch(Throwable $cleanup){error_log('LOCAL_ANALYSIS_SLOT_RELEASE_FAILED');}}
