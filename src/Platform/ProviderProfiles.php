<?php
declare(strict_types=1);
namespace AIVisiory\Platform;
require_once __DIR__.'/PlatformAuth.php';
/** Owner-managed provider configuration. All fields encrypted at rest, including non-secret identifiers. */
final class ProviderProfiles {
 public const FIELDS=[
  'groq'=>['api_key'=>'secret','model'=>'text','base_url'=>'url'],
  'anthropic'=>['api_key'=>'secret','model'=>'text','base_url'=>'url'],
  'dataforseo'=>['login'=>'text','password'=>'secret','base_url'=>'url'],
  'google'=>['client_id'=>'text','client_secret'=>'secret','redirect_uri'=>'url'],
  'paypal'=>['client_id'=>'text','client_secret'=>'secret','environment'=>'environment'],
 ];
 public static function fields(string $provider):array {return self::FIELDS[$provider]??throw new \InvalidArgumentException('UNKNOWN_PROVIDER');}
 public static function validate(string $provider,array $input,array $previous=[]):array {
  $fields=self::fields($provider);$result=[];
  foreach(array_keys($input) as $key){if(!is_string($key)||!array_key_exists($key,$fields))throw new \InvalidArgumentException('UNKNOWN_PROFILE_FIELD');}
  foreach($fields as $field=>$type){
   $raw=$input[$field]??'';
   if(!is_string($raw))throw new \InvalidArgumentException('INVALID_FIELD_TYPE');
   $value=trim($raw);
   if($value==='' && $type==='secret')$value=(string)($previous[$field]??'');
   if($value==='' && $type!=='secret')$value=(string)($previous[$field]??'');
   if(strlen($value)>4096 || str_contains($value,"\0") || preg_match('/[\r\n]/',$value))throw new \InvalidArgumentException('INVALID_FIELD_VALUE');
   if($type==='secret' && $value!=='' && strlen($value)<8)throw new \InvalidArgumentException('SECRET_TOO_SHORT');
   if($type==='environment' && $value!=='' && !in_array($value,['sandbox','live'],true))throw new \InvalidArgumentException('INVALID_ENVIRONMENT');
   if($type==='url' && $value!==''){
    $url=parse_url($value);
    if($url===false || strtolower((string)($url['scheme']??''))!=='https' || empty($url['host']) || isset($url['user']) || isset($url['pass']) || isset($url['fragment']) || isset($url['port']))throw new \InvalidArgumentException('HTTPS_URL_REQUIRED');
    $host=strtolower(rtrim((string)$url['host'],'.'));
    if(filter_var($host,FILTER_VALIDATE_IP) || $host==='localhost' || !str_contains($host,'.') || preg_match('/(^|\.)(local|localhost|internal|test|invalid|example)$/i',$host))throw new \InvalidArgumentException('UNSAFE_URL_HOST');
    if($field==='base_url'){
     $allowed=['groq'=>['api.groq.com'],'anthropic'=>['api.anthropic.com'],'dataforseo'=>['api.dataforseo.com']][$provider]??[];
     if(!in_array($host,$allowed,true))throw new \InvalidArgumentException('PROVIDER_ENDPOINT_NOT_ALLOWED');
    }
   }
   if($value!=='')$result[$field]=$value;
  }
  if($provider==='paypal' && !isset($result['environment']))$result['environment']='sandbox';
  return $result;
 }
 /** Metadata only: never disclose secrets or infer a successful API connection. */
 public static function completeness(string $provider,array $profile):array {
  $required=match($provider){
   'groq','anthropic'=>['api_key'],
   'dataforseo'=>['login','password'],
   'google'=>['client_id','client_secret','redirect_uri'],
   'paypal'=>['client_id','client_secret','environment'],
   default=>throw new \InvalidArgumentException('UNKNOWN_PROVIDER')
  };
  $missing=array_values(array_filter($required,static fn(string $key):bool=>!isset($profile[$key])||$profile[$key]===''));
  return ['configured'=>$missing===[],'missing'=>$missing,'connection_tested'=>false];
 }
 public static function seal(string $provider,array $fields):string {
  self::fields($provider);
  return ProviderVault::encrypt($provider,json_encode($fields,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
 }
 public static function unseal(string $provider,string $payload):array {
  $value=json_decode(ProviderVault::decrypt($provider,$payload),true,32,JSON_THROW_ON_ERROR);
  if(!is_array($value))throw new \RuntimeException('INVALID_PROFILE');
  return self::validate($provider,$value);
 }
 public static function load(\PDO $db,string $provider):array {
  self::fields($provider);$q=$db->prepare('SELECT config_ciphertext FROM platform_provider_profiles WHERE provider=?');$q->execute([$provider]);$cipher=$q->fetchColumn();return is_string($cipher)?self::unseal($provider,$cipher):[];
 }
 public static function statuses(\PDO $db):array {
  $rows=$db->query('SELECT provider,updated_at,updated_by FROM platform_provider_profiles')->fetchAll(\PDO::FETCH_ASSOC);
  $result=[];foreach($rows as $r){if(isset(self::FIELDS[$r['provider']]))$result[$r['provider']]=['updated_at'=>$r['updated_at'],'updated_by'=>$r['updated_by']];}return $result;
 }
 public static function save(\PDO $db,string $provider,array $input,int $actor):void {
  if($actor<1)throw new \InvalidArgumentException('INVALID_ACTOR');
  $db->beginTransaction();try{
   PlatformAuth::lockOwner($db,$actor);
   // Lock the current profile to prevent concurrent key rotations from overwriting one another.
   $q=$db->prepare('SELECT config_ciphertext FROM platform_provider_profiles WHERE provider=? FOR UPDATE');$q->execute([$provider]);$old=$q->fetchColumn();
   $previous=is_string($old)?self::unseal($provider,$old):[];
   $config=self::validate($provider,$input,$previous);
   if(!$config)throw new \InvalidArgumentException('EMPTY_PROFILE');
   $cipher=self::seal($provider,$config);
   $q=$db->prepare('INSERT INTO platform_provider_profiles(provider,config_ciphertext,updated_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE config_ciphertext=VALUES(config_ciphertext),updated_by=VALUES(updated_by)');$q->execute([$provider,$cipher,$actor]);
   $q=$db->prepare('INSERT INTO platform_provider_profile_audit(provider,admin_id,action) VALUES(?,?,?)');$q->execute([$provider,$actor,'SET']);
   // Diagnostics describe a specific credential revision; never retain stale results after rotation.
   $q=$db->prepare('DELETE FROM platform_provider_diagnostics WHERE provider=?');$q->execute([$provider]);$db->commit();
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function remove(\PDO $db,string $provider,int $actor):void {
  self::fields($provider);if($actor<1)throw new \InvalidArgumentException('INVALID_ACTOR');
  $db->beginTransaction();try{
   PlatformAuth::lockOwner($db,$actor);
   $q=$db->prepare('DELETE FROM platform_provider_profiles WHERE provider=?');$q->execute([$provider]);
   $q=$db->prepare('INSERT INTO platform_provider_profile_audit(provider,admin_id,action) VALUES(?,?,?)');$q->execute([$provider,$actor,'REMOVE']);
   $q=$db->prepare('DELETE FROM platform_provider_diagnostics WHERE provider=?');$q->execute([$provider]);$db->commit();
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
