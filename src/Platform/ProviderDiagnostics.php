<?php
declare(strict_types=1);
namespace AIVisiory\Platform;
require_once __DIR__.'/PlatformAuth.php';
/** Fail-closed diagnostics. No paid requests and no false claims of connectivity. */
final class ProviderDiagnostics {
 public static function inspect(string $provider, array $profile, bool $decryptable=true):array {
  ProviderProfiles::fields($provider);
  if(!$decryptable)return ['status'=>'error','code'=>'DECRYPT_FAILED','message'=>'Не удалось расшифровать настройки. Проверьте AIVISIORY_PLATFORM_ENCRYPTION_KEY и целостность данных.','connection_tested'=>false];
  try{$clean=ProviderProfiles::validate($provider,$profile);}catch(\Throwable $e){return ['status'=>'error','code'=>'INVALID_CONFIGURATION','message'=>'Некорректные настройки: '.$e->getMessage(),'connection_tested'=>false];}
  $c=ProviderProfiles::completeness($provider,$clean);
  if(!$c['configured'])return ['status'=>'incomplete','code'=>'MISSING_FIELDS','message'=>'Отсутствуют обязательные поля: '.implode(', ',$c['missing']),'connection_tested'=>false];
  return ['status'=>'not_tested','code'=>'LIVE_CHECK_REQUIRED','message'=>match($provider){
   'google'=>'Поля заполнены. Для проверки Google необходим реальный OAuth-вход и чтение доступных GSC/GA4 properties.',
   'paypal'=>'Поля заполнены. Проверка PayPal требует отдельного безопасного запроса OAuth к выбранной среде; платежи не выполнялись.',
   default=>'Поля заполнены. Доступность API, права ключа и ответ провайдера ещё не проверялись.'
  },'connection_tested'=>false];
 }
 public static function store(\PDO $db,string $provider,int $actor,array $result):void {
  ProviderProfiles::fields($provider);
  $status=$result['status']??'';
  if($actor<1 || !in_array($status, ['error','incomplete','not_tested','connected'],true))throw new \InvalidArgumentException('INVALID_DIAGNOSTIC');
  if($status==='connected' && (($result['connection_tested']??false)!==true || ($result['authenticated']??false)!==true))throw new \InvalidArgumentException('CONNECTION_NOT_AUTHENTICATED');
  $db->beginTransaction();try{
   PlatformAuth::lockOwner($db,$actor);
   $q=$db->prepare('INSERT INTO platform_provider_diagnostics (provider,status,error_code,detail,checked_by) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),error_code=VALUES(error_code),detail=VALUES(detail),checked_by=VALUES(checked_by),checked_at=CURRENT_TIMESTAMP');
   $q->execute([$provider,$result['status'],$result['code'],substr((string)$result['message'],0,700),$actor]);
   $db->commit();
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function latest(\PDO $db):array {
  $rows=$db->query('SELECT provider,status,error_code,detail,checked_at FROM platform_provider_diagnostics')->fetchAll(\PDO::FETCH_ASSOC);
  $out=[];foreach($rows as $r)if(isset(ProviderProfiles::FIELDS[$r['provider']]))$out[$r['provider']]=$r;return $out;
 }
}
