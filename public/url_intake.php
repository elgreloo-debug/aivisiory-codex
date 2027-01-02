<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Dashboard/UrlIntake.php';require_once __DIR__.'/../src/Dashboard/UrlFileParser.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Dashboard\UrlIntake;use AIVisiory\Dashboard\UrlFileParser;
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);echo json_encode(['error'=>'METHOD_NOT_ALLOWED']);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try{
 $db=SessionGuard::touchAndConnect();$identity=Security::requireIdentity($_SESSION);Security::requireCsrf($_POST['csrf']??null);
 $project=filter_var($_POST['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$project)throw new InvalidArgumentException('INVALID_PROJECT');
 $q=$db->prepare('SELECT p.hostname FROM projects p JOIN project_memberships pm ON pm.project_id=p.id AND pm.tenant_id=p.tenant_id AND pm.user_id=:u AND pm.revoked_at IS NULL JOIN tenant_memberships tm ON tm.tenant_id=p.tenant_id AND tm.user_id=:u2 AND tm.revoked_at IS NULL WHERE p.id=:p AND p.tenant_id=:t AND p.archived_at IS NULL');
 $q->execute(['u'=>$identity['user_id'],'u2'=>$identity['user_id'],'p'=>$project,'t'=>$identity['tenant_id']]);$host=$q->fetchColumn();if(!is_string($host))throw new RuntimeException('FORBIDDEN');
 $action=$_POST['mode']??'preview';
 if($action==='check_availability'){
  $url=filter_var($_POST['url_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  if(!$url)throw new InvalidArgumentException('INVALID_URL_ID');
  if(!Security::urlAccess($db,$identity['tenant_id'],$project,$url))throw new RuntimeException('FORBIDDEN');
  require_once __DIR__.'/../src/Dashboard/CheckAvailability.php';
  echo json_encode(\AIVisiory\Dashboard\CheckAvailability::read($db,$identity['tenant_id'],$identity['user_id'],$url,time()),JSON_THROW_ON_ERROR);
  exit;
 }
 if($action==='service_pages'){
  require_once __DIR__.'/../src/Dashboard/ServicePages.php';
  echo json_encode(\AIVisiory\Dashboard\ServicePages::listing($db,$identity['tenant_id'],$project,$identity['user_id'],$_POST),JSON_THROW_ON_ERROR);
  exit;
 }
 if($action==='save_page'){
  $raw=$_POST['url']??null;
  if(!is_string($raw))throw new InvalidArgumentException('INVALID_URL');
  $url=UrlIntake::normalize($raw,$host);
  $added=UrlIntake::store($db,$identity['tenant_id'],$identity['user_id'],$project,[$url]);
  echo json_encode(['url'=>$url,'added'=>$added===1,'charged'=>false],JSON_THROW_ON_ERROR);
  exit;
 }
 $text=$_POST['urls']??'';if(!is_string($text)||strlen($text)>200000)throw new InvalidArgumentException('INVALID_INPUT');
 $lines=UrlFileParser::textRows($text);$file=$_FILES['file']??null;
 if(is_array($file)&&($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
  if(($file['error']??-1)!==UPLOAD_ERR_OK||($file['size']??0)>UrlFileParser::MAX_BYTES||!is_uploaded_file((string)$file['tmp_name']))throw new InvalidArgumentException('INVALID_FILE');
  $extension=strtolower(pathinfo((string)($file['name']??''),PATHINFO_EXTENSION));
  $lines=array_merge($lines,UrlFileParser::parse((string)$file['tmp_name'],$extension));
 }
 $preview=UrlIntake::preview($lines,$host);$mode=$_POST['mode']??'preview';if(!in_array($mode,['preview','save'],true))throw new InvalidArgumentException('INVALID_MODE');
 $saved=$mode==='save'?UrlIntake::store($db,$identity['tenant_id'],$identity['user_id'],$project,$preview['valid']):null;
 // No pricing claim: quote is deliberately unavailable until verified pricing/provider cost contracts are integrated.
 echo json_encode(['project_id'=>$project,'valid_count'=>$preview['count'],'duplicate_count'=>count($preview['duplicates']),'invalid_count'=>count($preview['invalid']),'valid'=>$preview['valid'],'duplicates'=>$preview['duplicates'],'invalid'=>$preview['invalid'],'saved_count'=>$saved,'quote_status'=>'NOT_AVAILABLE','charged'=>false],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
}catch(InvalidArgumentException $e){http_response_code(422);echo json_encode(['error'=>$e->getMessage()]);}
catch(Throwable $e){$code=Security::errorCode($e);http_response_code($code===500?503:$code);echo json_encode(['error'=>$code===500?'SERVICE_UNAVAILABLE':$e->getMessage()]);}
