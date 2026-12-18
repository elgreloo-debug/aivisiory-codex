<?php
declare(strict_types=1);
namespace AIVisiory\Growth;

final class HttpError {
 public static function respond(\Throwable $e):void {
  $code=match($e->getMessage()){
   'METHOD_NOT_ALLOWED'=>405,
   'UNAUTHENTICATED','SESSION_EXPIRED'=>401,
   'CSRF_INVALID','FORBIDDEN'=>403,
   'GOOGLE_RESOURCE_NOT_CONNECTED','GOOGLE_BINDING_CHANGED','ACTION_CHANGED',
   'ACTION_NOT_IN_CURRENT_GSC_PLAN','ACTION_NOT_IMPLEMENTED'=>409,
   'INVALID_REQUEST'=>422,
   default=>$e instanceof \InvalidArgumentException?422:503,
  };
  if($code===405)header('Allow: POST');
  if($code===503)error_log('Growth request: '.get_class($e));
  http_response_code($code);
  echo json_encode(['status'=>'ERROR','error'=>match($code){
   401=>'SESSION_EXPIRED',403=>'FORBIDDEN',405=>'METHOD_NOT_ALLOWED',
   409=>str_starts_with($e->getMessage(),'GOOGLE_')?'NEEDS_CONNECTION':'ACTION_CHANGED',
   422=>'INVALID_REQUEST',default=>'UNAVAILABLE',
  }],JSON_THROW_ON_ERROR);
 }
}
