<?php
declare(strict_types=1);
namespace AIVisiory\Http;
require_once __DIR__.'/../ServiceWorkbench/RawSourceImport.php';require_once __DIR__.'/../Security.php';require_once __DIR__.'/../SessionGuard.php';require_once __DIR__.'/../Db.php';require_once __DIR__.'/../ServiceWorkbench/BatchImportText.php';
require_once __DIR__.'/TemporaryStorageGate.php';
use AIVisiory\ServiceWorkbench\{RawSourceImport as R,PilotLimits,BatchImportText as T,LargeDatasetText,SourceLineException};use AIVisiory\Security\{Security,SessionGuard};use AIVisiory\Infrastructure\Db;
final class RawSourceImportEndpoint {
 public static function respond(string $kind):never {
  Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');$lang='en';$stream=null;
  try{
   if(!PilotLimits::enabled())throw new \RuntimeException('RAW_SOURCE_DISABLED');if(($_SERVER['REQUEST_METHOD']??'')!=='POST')throw new \InvalidArgumentException('METHOD_NOT_ALLOWED');
   if(!in_array(strtolower(trim($_SERVER['HTTP_CONTENT_ENCODING']??'identity')),['','identity'],true))throw new \InvalidArgumentException('UNSUPPORTED_CONTENT_TYPE');if((int)($_SERVER['CONTENT_LENGTH']??0)>PilotLimits::MAX_SOURCE_FILE_BYTES+R::HEADER_BYTES)throw new \LengthException('REQUEST_TOO_LARGE');
   TemporaryStorageGate::check($_GET['lang']??'en');
   session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));SessionGuard::touch();$who=Security::requireIdentity($_SESSION);$stream=fopen('php://input','rb');if(!$stream)throw new \RuntimeException('SOURCE_READ_FAILED');$h=R::header($stream);if(!is_string($h['lang']??'en'))throw new \InvalidArgumentException('INVALID_SOURCE_HEADER');$lang=T::locale($h['lang']??'en');Security::requireCsrf($h['csrf']??null);session_write_close();
   echo \AIVisiory\Serialization\Json::encode(R::run(Db::connect(),$who['tenant_id'],$who['user_id'],$kind,$h,$stream),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  }catch(\Throwable $e){
   $code=$e instanceof \JsonException?'INVALID_SOURCE_HEADER':(preg_match('/^[A-Z][A-Z0-9_]{2,79}$/D',$e->getMessage())?$e->getMessage():'SERVICE_UNAVAILABLE');
   $status=$e instanceof \LengthException?413:match($code){'METHOD_NOT_ALLOWED'=>405,'RAW_SOURCE_DISABLED'=>404,'FORBIDDEN','CSRF_INVALID'=>403,'UNAUTHENTICATED','SESSION_EXPIRED'=>401,'IMPORT_RATE_LIMIT'=>429,'UNSUPPORTED_CONTENT_TYPE'=>415,default=>$e instanceof \DomainException?409:($e instanceof \InvalidArgumentException?422:503)};http_response_code($status);if($status===405)header('Allow: POST');if($status===429)header('Retry-After: 600');$body=['error'=>$code,'message'=>T::message($code,$lang),'language'=>$lang];
   if($e instanceof SourceLineException){
    $body['source_line']=$e->sourceLine;
    $body['message']=sprintf(LargeDatasetText::dictionary($lang)['upload']['invalid_json_line'],$e->sourceLine);
   }
   echo json_encode($body,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  }finally{if(is_resource($stream))fclose($stream);}
  exit;
 }
}
