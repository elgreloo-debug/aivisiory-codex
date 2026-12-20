<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Http/HttpWallDeadline.php';\AIVisiory\Http\HttpWallDeadline::beginForRequest();
require_once __DIR__.'/../../src/Security.php';require_once __DIR__.'/../../src/SessionGuard.php';require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/ServiceWorkbench/BatchImport.php';
require_once __DIR__.'/../../src/ServiceWorkbench/BatchImportText.php';
use AIVisiory\Security\{Security,SessionGuard};use AIVisiory\Infrastructure\Db;use AIVisiory\ServiceWorkbench\BatchImport as B;
use AIVisiory\ServiceWorkbench\BatchImportText as T;
if(($_SERVER['CONTENT_TYPE']??'')==='application/vnd.aivisiory.source'){require_once __DIR__.'/../../src/Http/RawSourceImportEndpoint.php';\AIVisiory\Http\RawSourceImportEndpoint::respond('batch');}
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');$method=$_SERVER['REQUEST_METHOD']??'';
$lang=T::locale($_GET['lang']??'en');$send=static function(string $code,int $status)use(&$lang):void{http_response_code($status);echo json_encode(['error'=>$code,'message'=>T::message($code,$lang),'language'=>$lang],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);};
if(!in_array($method,['GET','POST'],true)){header('Allow: GET, POST');$send('METHOD_NOT_ALLOWED',405);exit;}
try{
 if((int)($_SERVER['CONTENT_LENGTH']??0)>600000)throw new LengthException('REQUEST_TOO_LARGE');session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));SessionGuard::touch();$who=Security::requireIdentity($_SESSION);$r=$_GET;
 if($method==='POST'){Security::requireJsonContentType($_SERVER['CONTENT_TYPE']??null);$raw=file_get_contents('php://input',false,null,0,600001);if(!is_string($raw)||strlen($raw)>600000)throw new LengthException('REQUEST_TOO_LARGE');$r=json_decode($raw,true,24,JSON_THROW_ON_ERROR);if(!is_array($r)||array_is_list($r))throw new InvalidArgumentException('INVALID_BODY');$lang=T::locale($r['lang']??$lang);Security::requireCsrf($r['csrf']??null);}
 session_write_close();
 $action=$r['action']??'status';if(!is_string($action))throw new InvalidArgumentException('INVALID_ACTION');
 $fields=$method==='GET'?match($action){'list'=>[],'status'=>['id'],default=>throw new InvalidArgumentException('INVALID_ACTION')}:match($action){'inspect'=>['service','native'],'create'=>['service','metadata','request_key'],'append'=>['id','sequence','payload'],'finish'=>['id','expected_rows','expected_sequence'],'cancel','delete_completed'=>['id'],default=>throw new InvalidArgumentException('INVALID_ACTION')};
 if(array_diff(array_keys($r),array_merge(['csrf','project_id','action','lang'],$fields)))throw new InvalidArgumentException('UNKNOWN_IMPORT_FIELD');
 $project=filter_var($r['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$project)throw new InvalidArgumentException('INVALID_PROJECT');$action=$r['action']??'status';if(!is_string($action))throw new InvalidArgumentException('INVALID_ACTION');$db=Db::connect();$t=$who['tenant_id'];$u=$who['user_id'];$id=$r['id']??'';if(!is_string($id))throw new InvalidArgumentException('INVALID_IMPORT_ID');
 if($method==='POST'&&\AIVisiory\ServiceWorkbench\PilotLimits::enabled()&&in_array($action,['create','append','finish'],true)){if(!\AIVisiory\Dashboard\ProjectRepository::activeProject($db,$t,$u,$project))throw new RuntimeException('FORBIDDEN');throw new DomainException('RAW_SOURCE_REQUIRED');}
 if($method==='GET'&&$action==='list')$result=B::listing($db,$t,$u,$project);
 elseif($method==='GET'&&$action==='status')$result=B::status($db,$t,$u,$project,$id);
 elseif($method==='POST'&&$action==='inspect'){if(!\AIVisiory\Dashboard\ProjectRepository::activeProject($db,$t,$u,$project))throw new RuntimeException('FORBIDDEN');if(!is_string($r['service']??null)||!is_array($r['native']??null)||!is_array($r['native']['header']??null)||!is_int($r['native']['rows']??null)||array_diff(array_keys($r['native']),['header','rows']))throw new InvalidArgumentException('INVALID_NATIVE_MANIFEST');$result=['service'=>$r['service'],'metadata'=>\AIVisiory\ServiceWorkbench\NativeBatchImport::describe($r['service'],$r['native']['header'],$r['native']['rows'])];}
 elseif($method==='POST'&&$action==='create'){if(!is_string($r['service']??null)||!is_array($r['metadata']??null)||!is_string($r['request_key']??null)||!is_string($r['lang']??'en'))throw new InvalidArgumentException('INVALID_IMPORT_METADATA');$result=B::create($db,$t,$u,$project,$r['service'],$r['metadata'],$r['request_key'],$r['lang']??'en');}
 elseif($method==='POST'&&$action==='append'){if(!is_int($r['sequence']??null)||!is_array($r['payload']??null))throw new InvalidArgumentException('INVALID_IMPORT_CHUNK');$result=B::append($db,$t,$u,$project,$id,$r['sequence'],$r['payload']);}
 elseif($method==='POST'&&$action==='finish'){if(!is_int($r['expected_rows']??null)||!is_int($r['expected_sequence']??null))throw new InvalidArgumentException('INVALID_COMPLETION');$result=B::finish($db,$t,$u,$project,$id,$r['expected_rows'],$r['expected_sequence']);}
 elseif($method==='POST'&&$action==='cancel')$result=B::cancel($db,$t,$u,$project,$id);
 elseif($method==='POST'&&$action==='delete_completed')$result=B::deleteCompleted($db,$t,$u,$project,$id);
 else throw new InvalidArgumentException('INVALID_ACTION');echo \AIVisiory\Serialization\Json::encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}catch(LengthException $e){$send('REQUEST_TOO_LARGE',413);}
catch(InvalidArgumentException|JsonException $e){$code=$e instanceof JsonException?'INVALID_JSON':(preg_match('/^[A-Z][A-Z0-9_]{2,79}$/D',$e->getMessage())?$e->getMessage():'INVALID_DATA');$send($code,$code==='UNSUPPORTED_CONTENT_TYPE'?415:422);}
catch(DomainException $e){$code=preg_match('/^[A-Z][A-Z0-9_]{2,79}$/D',$e->getMessage())?$e->getMessage():'OPERATION_CONFLICT';$send($code,409);}
catch(Throwable $e){$code=match($e->getMessage()){'IMPORT_NOT_FOUND'=>404,'IMPORT_RATE_LIMIT','LOCAL_ANALYSIS_RATE_LIMIT'=>429,default=>Security::errorCode($e)};if($code===429)header('Retry-After: 600');$send(match($code){401=>'UNAUTHENTICATED',403=>'FORBIDDEN',404=>'NOT_FOUND',429=>'RATE_LIMIT',default=>'SERVICE_UNAVAILABLE'},$code===500?503:$code);}
