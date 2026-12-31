<?php
declare(strict_types=1);
namespace AIVisiory\AI;
/** Strict server-owned offline model catalog. Storage must be outside document root. */
final class ModelRegistry {
 public static function validate(array $document):array {
  if(array_keys($document)!==['schema_version','models'] || $document['schema_version']!==1 || !is_array($document['models']) || count($document['models'])>30)throw new \InvalidArgumentException('Invalid registry envelope');
  $result=[];
  foreach($document['models'] as $id=>$row){
   if(!is_string($id)||!preg_match('/^[a-z][a-z0-9_-]{1,39}$/D',$id)||!is_array($row))throw new \InvalidArgumentException('Invalid registry model');
   $required=['provider','model','enabled','admin_approved','privacy_approved','price_status','verified_at','quality_tier','input_per_million_micro_usd','output_per_million_micro_usd','estimated_input_tokens','max_output_tokens'];
   $keys=array_keys($row);sort($keys);$expected=$required;sort($expected);
   if($keys!==$expected)throw new \InvalidArgumentException('Invalid registry fields');
   if(!in_array($row['provider'],['groq','openai','claude','anthropic'],true)||!is_string($row['model'])||!preg_match('~^[a-zA-Z0-9][a-zA-Z0-9._/-]{0,99}$~D',$row['model']) || str_contains($row['model'],'//') || str_contains($row['model'],'..'))throw new \InvalidArgumentException('Invalid provider/model');
   foreach(['enabled','admin_approved','privacy_approved'] as $k)if(!is_bool($row[$k]))throw new \InvalidArgumentException('Invalid approval flag');
   if(!in_array($row['price_status'],['VERIFIED','STALE','DEMO','NEEDS_CONNECTION'],true)||!in_array($row['quality_tier'],['simple','complex'],true))throw new \InvalidArgumentException('Invalid status/tier');
   if($row['verified_at']!==null && (!is_string($row['verified_at'])||strlen($row['verified_at'])>35))throw new \InvalidArgumentException('Invalid timestamp');
   foreach(['input_per_million_micro_usd','output_per_million_micro_usd','estimated_input_tokens','max_output_tokens'] as $k)if(!is_int($row[$k])||$row[$k]<0||$row[$k]>1000000000)throw new \InvalidArgumentException('Invalid rate/limit');
   if($row['enabled'] && (!$row['admin_approved']||!$row['privacy_approved']||$row['price_status']!=='VERIFIED'))throw new \InvalidArgumentException('Enabled model lacks approvals or verified pricing');
   $result[$id]=$row;
  }
  return $result;
 }
 public static function load(string $path):array {
  if(!is_file($path)||is_link($path)||filesize($path)>131072)throw new \RuntimeException('Registry unavailable');
  $raw=file_get_contents($path);if($raw===false)throw new \RuntimeException('Registry read failed');
  try{$decoded=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new \RuntimeException('Registry JSON invalid',0,$e);}
  if(!is_array($decoded))throw new \RuntimeException('Registry JSON invalid');
  return self::validate($decoded);
 }
 public static function chooseFromFile(string $path,array $prepared,int $budgetMicroUsd,int $reservedMicroUsd=0,string $complexity='simple',?\DateTimeImmutable $now=null):array {
  require_once __DIR__.'/OfflineModelRouter.php';
  return OfflineModelRouter::choose($prepared,self::load($path),$budgetMicroUsd,$reservedMicroUsd,$complexity,$now);
 }
}
