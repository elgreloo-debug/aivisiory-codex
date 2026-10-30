<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Security.php';require_once __DIR__.'/../../src/SessionGuard.php';require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/ServiceWorkbench/BatchImport.php';
use AIVisiory\Security\{Security,SessionGuard};use AIVisiory\Infrastructure\Db;use AIVisiory\ServiceWorkbench\BatchImport as B;
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');$method=$_SERVER['REQUEST_METHOD']??'';
if(!in_array($method,['GET','POST'],true)){http_response_code(405);header('Allow: GET, POST');echo '{"error":"METHOD_NOT_ALLOWED"}';exit;}
try{
 if((int)($_SERVER['CONTENT_LENGTH']??0)>600000)throw new LengthException('REQUEST_TOO_LARGE');session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));SessionGuard::touch();$who=Security::requireIdentity($_SESSION);$r=$_GET;
 if($method==='POST'){Security::requireJsonContentType($_SERVER['CONTENT_TYPE']??null);$raw=file_get_contents('php://input',false,null,0,600001);if(!is_string($raw)||strlen($raw)>600000)throw new LengthException('REQUEST_TOO_LARGE');$r=json_decode($raw,true,24,JSON_THROW_ON_ERROR);if(!is_array($r)||array_is_list($r))throw new InvalidArgumentException('INVALID_BODY');Security::requireCsrf($r['csrf']??null);}
 $project=filter_var($r['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$project)throw new InvalidArgumentException('INVALID_PROJECT');$action=$r['action']??'status';if(!is_string($action))throw new InvalidArgumentException('INVALID_ACTION');$db=Db::connect();$t=$who['tenant_id'];$u=$who['user_id'];$id=$r['id']??'';if(!is_string($id))throw new InvalidArgumentException('INVALID_IMPORT_ID');
 if($method==='GET'&&$action==='list')$result=B::listing($db,$t,$u,$project);
 elseif($method==='GET'&&$action==='status')$result=B::status($db,$t,$u,$project,$id);
 elseif($method==='POST'&&$action==='inspect'){if(!Security::projectAccess($db,$t,$u,$project))throw new RuntimeException('FORBIDDEN');if(!is_string($r['service']??null)||!is_array($r['native']??null)||!is_array($r['native']['header']??null)||!is_int($r['native']['rows']??null)||array_diff(array_keys($r['native']),['header','rows']))throw new InvalidArgumentException('INVALID_NATIVE_MANIFEST');$result=['service'=>$r['service'],'metadata'=>\AIVisiory\ServiceWorkbench\NativeBatchImport::describe($r['service'],$r['native']['header'],$r['native']['rows'])];}
 elseif($method==='POST'&&$action==='create'){if(!is_string($r['service']??null)||!is_array($r['metadata']??null)||!is_string($r['request_key']??null)||!is_string($r['lang']??'en'))throw new InvalidArgumentException('INVALID_IMPORT_METADATA');$result=B::create($db,$t,$u,$project,$r['service'],$r['metadata'],$r['request_key'],$r['lang']??'en');}
 elseif($method==='POST'&&$action==='append'){if(!is_int($r['sequence']??null)||!is_array($r['payload']??null))throw new InvalidArgumentException('INVALID_IMPORT_CHUNK');$result=B::append($db,$t,$u,$project,$id,$r['sequence'],$r['payload']);}
 elseif($method==='POST'&&$action==='finish'){if(!is_int($r['expected_rows']??null)||!is_int($r['expected_sequence']??null))throw new InvalidArgumentException('INVALID_COMPLETION');$result=B::finish($db,$t,$u,$project,$id,$r['expected_rows'],$r['expected_sequence']);}
 elseif($method==='POST'&&$action==='cancel')$result=B::cancel($db,$t,$u,$project,$id);
 elseif($method==='POST'&&$action==='delete_completed')$result=B::deleteCompleted($db,$t,$u,$project,$id);
 else throw new InvalidArgumentException('INVALID_ACTION');echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}catch(LengthException $e){http_response_code(413);echo '{"error":"REQUEST_TOO_LARGE"}';}
catch(InvalidArgumentException|JsonException $e){http_response_code($e->getMessage()==='UNSUPPORTED_CONTENT_TYPE'?415:422);echo json_encode(['error'=>$e instanceof JsonException?'INVALID_JSON':$e->getMessage()]);}
catch(DomainException $e){http_response_code(409);echo json_encode(['error'=>$e->getMessage()]);}
catch(Throwable $e){$code=match($e->getMessage()){'IMPORT_NOT_FOUND'=>404,'IMPORT_RATE_LIMIT','LOCAL_ANALYSIS_RATE_LIMIT'=>429,default=>Security::errorCode($e)};http_response_code($code===500?503:$code);if($code===429)header('Retry-After: 600');echo json_encode(['error'=>match($code){401=>'UNAUTHENTICATED',403=>'FORBIDDEN',404=>'NOT_FOUND',429=>'RATE_LIMIT',default=>'SERVICE_UNAVAILABLE'}]);}
