<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/SessionGuard.php';
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/ServiceWorkbench/LargeDataset.php';
use AIVisiory\Security\{Security,SessionGuard};
use AIVisiory\Infrastructure\Db;
use AIVisiory\ServiceWorkbench\LargeDataset as D;
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
$method=$_SERVER['REQUEST_METHOD']??'';
if(!in_array($method,['GET','POST'],true)){http_response_code(405);header('Allow: GET, POST');echo '{"error":"METHOD_NOT_ALLOWED"}';exit;}
try{
 if((int)($_SERVER['CONTENT_LENGTH']??0)>600000)throw new LengthException('REQUEST_TOO_LARGE');
 session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));SessionGuard::touch();$who=Security::requireIdentity($_SESSION);$r=$_GET;
 if($method==='POST'){
  Security::requireJsonContentType($_SERVER['CONTENT_TYPE']??null);$raw=file_get_contents('php://input',false,null,0,600001);if(!is_string($raw)||strlen($raw)>600000)throw new LengthException('REQUEST_TOO_LARGE');
  $r=json_decode($raw,true,24,JSON_THROW_ON_ERROR);if(!is_array($r)||array_is_list($r))throw new InvalidArgumentException('INVALID_BODY');Security::requireCsrf($r['csrf']??null);
 }
 session_write_close();$project=filter_var($r['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$project)throw new InvalidArgumentException('INVALID_PROJECT');
 $action=$r['action']??'summary';$id=$r['id']??'';if(!is_string($action)||!is_string($id))throw new InvalidArgumentException('INVALID_BODY');
 $base=['csrf','project_id','action','id'];$fields=match($action){'create'=>['service','metadata','source_sha256','request_key'],'append'=>['sequence','rows'],'finish'=>['rows','chunks','source_sha256'],'rows'=>['after','limit'],'groups'=>['dimension','after','limit'],'erase'=>['confirmation'],'status','summary','factors'=>[],default=>throw new InvalidArgumentException('INVALID_ACTION')};
 if(array_diff(array_keys($r),array_merge($base,$fields)))throw new InvalidArgumentException('UNKNOWN_DATASET_FIELD');
 $db=Db::connect();$t=$who['tenant_id'];$u=$who['user_id'];
 $integer=static function(string $field,int $default,int $min,int $max)use($r):int{$v=filter_var($r[$field]??$default,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);if($v===false)throw new InvalidArgumentException('INVALID_DATASET_INTEGER');return $v;};
 $text=static function(string $field)use($r):string{if(!is_string($r[$field]??null))throw new InvalidArgumentException('INVALID_BODY');return $r[$field];};
 if($method==='GET')$result=match($action){
  'status'=>D::status($db,$t,$u,$project,$id),
  'summary'=>D::summary($db,$t,$u,$project,$id),
  'rows'=>D::rows($db,$t,$u,$project,$id,$integer('after',0,0,D::MAX_ROWS),$integer('limit',100,1,500)),
  'groups'=>D::groups($db,$t,$u,$project,$id,$text('dimension'),isset($r['after'])?$text('after'):'',$integer('limit',25,1,50)),
  'factors'=>D::factors($db,$t,$u,$project,$id),
  default=>throw new InvalidArgumentException('INVALID_READ_ACTION')};
 else{
  if($action==='create'){if(!is_array($r['metadata']??null)||array_is_list($r['metadata']))throw new InvalidArgumentException('INVALID_BODY');$result=D::create($db,$t,$u,$project,$text('service'),$r['metadata'],$text('source_sha256'),$text('request_key'));}
  elseif($action==='append'){if(!is_array($r['rows']??null)||!is_int($r['sequence']??null))throw new InvalidArgumentException('INVALID_BODY');$result=D::append($db,$t,$u,$project,$id,$r['sequence'],$r['rows']);}
  elseif($action==='finish'){if(!is_int($r['rows']??null)||!is_int($r['chunks']??null))throw new InvalidArgumentException('INVALID_BODY');$result=D::finish($db,$t,$u,$project,$id,$r['rows'],$r['chunks'],$text('source_sha256'));}
  elseif($action==='erase'){if(($r['confirmation']??null)!=='DELETE LARGE DATASET')throw new InvalidArgumentException('CONFIRMATION_REQUIRED');D::erase($db,$t,$u,$project,$id);$result=['deleted'=>true];}
  else throw new InvalidArgumentException('INVALID_WRITE_ACTION');
 }
 echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}catch(LengthException $e){http_response_code(413);echo '{"error":"REQUEST_TOO_LARGE"}';}
catch(InvalidArgumentException|JsonException $e){http_response_code($e->getMessage()==='UNSUPPORTED_CONTENT_TYPE'?415:422);echo json_encode(['error'=>$e instanceof JsonException?'INVALID_JSON':$e->getMessage()]);}
catch(DomainException $e){http_response_code(409);echo json_encode(['error'=>$e->getMessage()]);}
catch(Throwable $e){$code=in_array($e->getMessage(),['LARGE_DATASET_NOT_FOUND','LARGE_DATASET_DISABLED'],true)?404:Security::errorCode($e);http_response_code($code===500?503:$code);echo json_encode(['error'=>match($code){401=>'UNAUTHENTICATED',403=>'FORBIDDEN',404=>'NOT_FOUND',default=>'SERVICE_UNAVAILABLE'}]);}
