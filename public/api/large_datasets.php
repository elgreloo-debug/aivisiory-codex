<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Http/HttpWallDeadline.php';\AIVisiory\Http\HttpWallDeadline::beginForRequest();
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/SessionGuard.php';
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/ServiceWorkbench/LargeDataset.php';require_once __DIR__.'/../../src/ServiceWorkbench/LargeDatasetText.php';require_once __DIR__.'/../../src/ServiceWorkbench/JsonDatasetChunk.php';
use AIVisiory\Security\{Security,SessionGuard};
use AIVisiory\Infrastructure\Db;
use AIVisiory\ServiceWorkbench\LargeDataset as D;use AIVisiory\ServiceWorkbench\LargeDatasetText as T;
if(($_SERVER['CONTENT_TYPE']??'')==='application/vnd.aivisiory.source'){require_once __DIR__.'/../../src/Http/RawSourceImportEndpoint.php';\AIVisiory\Http\RawSourceImportEndpoint::respond('large');}
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
$lang=T::locale($_GET['lang']??'en');$send=static function(string $error,int $status)use(&$lang):void{http_response_code($status);echo json_encode(['error'=>$error,'message'=>T::message($error,$lang),'language'=>$lang],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);};
$method=$_SERVER['REQUEST_METHOD']??'';
if(!in_array($method,['GET','POST'],true)){header('Allow: GET, POST');$send('METHOD_NOT_ALLOWED',405);exit;}
try{
 if((int)($_SERVER['CONTENT_LENGTH']??0)>600000)throw new LengthException('REQUEST_TOO_LARGE');
 session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));SessionGuard::touch();$who=Security::requireIdentity($_SESSION);$r=$_GET;
 if($method==='POST'){
  Security::requireJsonContentType($_SERVER['CONTENT_TYPE']??null);$raw=file_get_contents('php://input',false,null,0,600001);if(!is_string($raw)||strlen($raw)>600000)throw new LengthException('REQUEST_TOO_LARGE');
  $r=json_decode($raw,true,24,JSON_THROW_ON_ERROR);if(!is_array($r)||array_is_list($r))throw new InvalidArgumentException('INVALID_BODY');$lang=T::locale($r['lang']??$lang);Security::requireCsrf($r['csrf']??null);
 }
 session_write_close();$project=filter_var($r['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$project)throw new InvalidArgumentException('INVALID_PROJECT');
 $action=$r['action']??'summary';$id=$r['id']??'';if(!is_string($action)||!is_string($id))throw new InvalidArgumentException('INVALID_BODY');
 $base=['csrf','project_id','action','id','lang'];$fields=match($action){'create'=>['service','metadata','source_sha256','request_key'],'append'=>['sequence','rows','csv','json_rows','native','native_json'],'finish'=>['rows','chunks','source_sha256'],'rows'=>['after','limit'],'groups'=>['dimension','after','limit'],'erase'=>['confirmation','expected_state'],'factors'=>['dimensions'],'status','summary','list'=>[],default=>throw new InvalidArgumentException('INVALID_ACTION')};
 if(array_diff(array_keys($r),array_merge($base,$fields)))throw new InvalidArgumentException('UNKNOWN_DATASET_FIELD');
 $db=Db::connect();$t=$who['tenant_id'];$u=$who['user_id'];
 if($method==='POST'&&\AIVisiory\ServiceWorkbench\PilotLimits::enabled()&&in_array($action,['create','append','finish'],true)){if(!Security::projectAccess($db,$t,$u,$project))throw new RuntimeException('FORBIDDEN');throw new DomainException('RAW_SOURCE_REQUIRED');}
 $integer=static function(string $field,int $default,int $min,int $max)use($r):int{$v=filter_var($r[$field]??$default,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);if($v===false)throw new InvalidArgumentException('INVALID_DATASET_INTEGER');return $v;};
 $text=static function(string $field)use($r):string{if(!is_string($r[$field]??null))throw new InvalidArgumentException('INVALID_BODY');return $r[$field];};
 if($method==='GET')$result=match($action){
  'list'=>D::listing($db,$t,$u,$project),
  'status'=>D::status($db,$t,$u,$project,$id),
  'summary'=>D::summary($db,$t,$u,$project,$id),
  'rows'=>D::rows($db,$t,$u,$project,$id,$integer('after',0,0,D::MAX_ROWS),$integer('limit',100,1,500)),
  'groups'=>D::groups($db,$t,$u,$project,$id,$text('dimension'),isset($r['after'])?$text('after'):'',$integer('limit',25,1,50)),
  'factors'=>D::factors($db,$t,$u,$project,$id,$integer('dimensions',0,0,1)===1),
  default=>throw new InvalidArgumentException('INVALID_READ_ACTION')};
 else{
  if($action==='create'){if(!is_array($r['metadata']??null)||array_is_list($r['metadata']))throw new InvalidArgumentException('INVALID_BODY');$result=D::create($db,$t,$u,$project,$text('service'),$r['metadata'],$text('source_sha256'),$text('request_key'));}
  elseif($action==='append'){if(!is_int($r['sequence']??null))throw new InvalidArgumentException('INVALID_BODY');if(array_key_exists('native_json',$r)){if(array_key_exists('native',$r)||array_key_exists('rows',$r)||array_key_exists('csv',$r)||array_key_exists('json_rows',$r)||!is_string($r['native_json'])||strlen($r['native_json'])>200000)throw new InvalidArgumentException('INVALID_BODY');D::status($db,$t,$u,$project,$id);$r['native']=json_decode($r['native_json'],true,24,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);}if(array_key_exists('native',$r)){if(array_key_exists('rows',$r)||array_key_exists('csv',$r)||array_key_exists('json_rows',$r)||!is_array($r['native']))throw new InvalidArgumentException('INVALID_BODY');$result=D::appendNative($db,$t,$u,$project,$id,$r['sequence'],$r['native']);}else{if(array_key_exists('json_rows',$r)){if(array_key_exists('rows',$r)||array_key_exists('csv',$r))throw new InvalidArgumentException('INVALID_BODY');D::status($db,$t,$u,$project,$id);$r['rows']=AIVisiory\ServiceWorkbench\JsonDatasetChunk::decode($r['json_rows']);}elseif(array_key_exists('csv',$r)){if(array_key_exists('rows',$r)||!is_string($r['csv'])||strlen($r['csv'])>400000)throw new InvalidArgumentException('INVALID_BODY');$state=D::status($db,$t,$u,$project,$id);$r['rows']=AIVisiory\ServiceWorkbench\CsvDataset::parse($state['service'],$r['csv'])['rows'];}if(!is_array($r['rows']??null))throw new InvalidArgumentException('INVALID_BODY');$result=D::append($db,$t,$u,$project,$id,$r['sequence'],$r['rows']);}}
  elseif($action==='finish'){if(!is_int($r['rows']??null)||!is_int($r['chunks']??null))throw new InvalidArgumentException('INVALID_BODY');$result=D::finish($db,$t,$u,$project,$id,$r['rows'],$r['chunks'],$text('source_sha256'));}
  elseif($action==='erase'){if(($r['confirmation']??null)!=='DELETE LARGE DATASET')throw new InvalidArgumentException('CONFIRMATION_REQUIRED');
   $openOnly=array_key_exists('expected_state',$r);
   if($openOnly&&$r['expected_state']!=='OPEN')throw new InvalidArgumentException('INVALID_BODY');
   D::erase($db,$t,$u,$project,$id,$openOnly);
   $result=['deleted'=>true];
  }
  else throw new InvalidArgumentException('INVALID_WRITE_ACTION');
 }
 echo \AIVisiory\Serialization\Json::encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}catch(LengthException $e){$send('REQUEST_TOO_LARGE',413);}
catch(InvalidArgumentException|JsonException $e){$error=$e instanceof JsonException?'INVALID_JSON':(preg_match('/^[A-Z][A-Z0-9_]{2,79}$/D',$e->getMessage())?$e->getMessage():'INVALID_DATA');$send($error,$error==='UNSUPPORTED_CONTENT_TYPE'?415:422);}
catch(DomainException $e){$error=preg_match('/^[A-Z][A-Z0-9_]{2,79}$/D',$e->getMessage())?$e->getMessage():'OPERATION_CONFLICT';$send($error,409);}
catch(Throwable $e){if($e->getMessage()==='CSRF_INVALID'){$send('CSRF_INVALID',403);exit;}$code=in_array($e->getMessage(),['LARGE_DATASET_NOT_FOUND','LARGE_DATASET_DISABLED'],true)?404:Security::errorCode($e);$send(match($code){401=>'UNAUTHENTICATED',403=>'FORBIDDEN',404=>'NOT_FOUND',default=>'SERVICE_UNAVAILABLE'},$code===500?503:$code);}
