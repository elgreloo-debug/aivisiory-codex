<?php
declare(strict_types=1);
namespace AIVisiory\Platform;
/** Pure offline classifier for a future authenticated, bounded provider probe.
 * Never includes response bodies, URLs, headers or secrets in persisted messages.
 * Classification alone does not execute a network request.
 */
final class ProviderConnectionResult {
 public static function fromHttp(string $provider, int $httpStatus, ?string $transportError=null):array {
  ProviderProfiles::fields($provider);
  if ($transportError !== null) {
   $code=match($transportError){
    'timeout'=>'CONNECTION_TIMEOUT', 'dns'=>'DNS_FAILURE', 'tls'=>'TLS_FAILURE',
    'connection'=>'CONNECTION_FAILED', default=>'NETWORK_ERROR'
   };
   $message=match($code){
    'CONNECTION_TIMEOUT'=>'Превышено время ожидания ответа API.',
    'DNS_FAILURE'=>'Не удалось разрешить DNS-имя сервиса.',
    'TLS_FAILURE'=>'Ошибка защищённого TLS-соединения.',
    default=>'Не удалось установить соединение с API.'
   };
   return self::result('error',$code,$message,false);
  }
  if($httpStatus<100 || $httpStatus>599)throw new \InvalidArgumentException('INVALID_HTTP_STATUS');
  if($httpStatus===401)return self::result('error','AUTH_INVALID','API отклонил данные авторизации (HTTP 401). Проверьте ключ или токен.',true);
  if($httpStatus===403)return self::result('error','ACCESS_DENIED','Доступ запрещён (HTTP 403). Проверьте права и доступность API для аккаунта.',true);
  if($httpStatus===429)return self::result('error','RATE_LIMITED','Превышен лимит запросов API (HTTP 429). Повторите позже.',true);
  if($httpStatus===402)return self::result('error','PAYMENT_REQUIRED','Провайдер требует оплату или доступ к платному тарифу (HTTP 402).',true);
  if($httpStatus>=500)return self::result('error','PROVIDER_UNAVAILABLE','Сервер провайдера вернул ошибку (HTTP '.$httpStatus.').',true);
  if($httpStatus>=300 && $httpStatus<400)return self::result('error','UNEXPECTED_REDIRECT','API вернул перенаправление (HTTP '.$httpStatus.'). Переход по нему запрещён.',true);
  if($httpStatus>=400)return self::result('error','PROBE_REJECTED','Проверочный запрос отклонён (HTTP '.$httpStatus.').',true);
  // A generic 2xx response cannot prove that the credential was authenticated.
  return self::result('not_tested','AUTH_NOT_VERIFIED','Сервер ответил (HTTP '.$httpStatus.'), но корректность авторизации не подтверждена.',true);
 }
 private static function result(string $status,string $code,string $message,bool $httpReceived):array {
  return ['status'=>$status,'code'=>$code,'message'=>$message,'connection_tested'=>$httpReceived,'authenticated'=>false];
 }
}
