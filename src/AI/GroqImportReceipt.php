<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/GroqModelPolicy.php';
require_once __DIR__.'/OfflineAIService.php';
/** Imported metadata integrity only; never proof of a network call or a bill. */
final class GroqImportReceipt {
 public const VERSION='groq-import-receipt-20261111';
 public static function payloadDigest(array $data):string {
  $payload=[];foreach(['observed_at','provider','model','facts','suggestions'] as $key)$payload[$key]=$data[$key]??null;
  return hash('sha256',json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
 }
 public static function validate(array $data,string $service):?array {
  if(!array_key_exists('_groq_import',$data))return null;
  if(!in_array($service,OfflineAIService::SUPPORTED,true)||array_diff(array_keys($data),['observed_at','provider','model','facts','suggestions','_input_origin','_groq_import']))throw new \InvalidArgumentException('INVALID_GROQ_IMPORT_BRANCH');
  $r=$data['_groq_import'];
  $keys=['version','service_id','model','language','input_sha256','response_sha256','payload_sha256','reported_usage','independently_verified'];
  if(is_array($r)&&array_key_exists('provider_request_id_sha256',$r)){if(!is_string($r['provider_request_id_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$r['provider_request_id_sha256']))throw new \InvalidArgumentException('INVALID_GROQ_IMPORT_RECEIPT');$keys[]='provider_request_id_sha256';}
  if(!is_array($r)||count($r)!==count($keys)||array_diff(array_keys($r),$keys)||($r['version']??null)!==self::VERSION||($r['service_id']??null)!==$service||($data['provider']??null)!=='groq'||!GroqModelPolicy::allowed($service,$data['model']??null)||($r['model']??null)!==($data['model']??null)||($r['independently_verified']??null)!==false||!in_array($r['language']??null,['en','ru','uk'],true))throw new \InvalidArgumentException('INVALID_GROQ_IMPORT_RECEIPT');
  foreach(['input_sha256','response_sha256','payload_sha256'] as $key)if(!is_string($r[$key]??null)||!preg_match('/^[a-f0-9]{64}$/D',$r[$key]))throw new \InvalidArgumentException('INVALID_GROQ_IMPORT_RECEIPT');
  if(!hash_equals($r['payload_sha256'],self::payloadDigest($data)))throw new \InvalidArgumentException('GROQ_IMPORT_PAYLOAD_MISMATCH');
  $u=$r['reported_usage'];if(!is_array($u)||count($u)!==3||array_diff(array_keys($u),['prompt_tokens','completion_tokens','total_tokens']))throw new \InvalidArgumentException('INVALID_GROQ_IMPORT_USAGE');foreach(['prompt_tokens','completion_tokens','total_tokens'] as $key)if(!is_int($u[$key]??null)||$u[$key]<0||$u[$key]>1000000)throw new \InvalidArgumentException('INVALID_GROQ_IMPORT_USAGE');if($u['total_tokens']!==$u['prompt_tokens']+$u['completion_tokens'])throw new \InvalidArgumentException('INVALID_GROQ_IMPORT_USAGE');
  return $r;
 }
}
