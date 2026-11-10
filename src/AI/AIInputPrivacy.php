<?php
declare(strict_types=1);
namespace AIVisiory\AI;
/** Privacy boundary for data sent to future external AI providers. No network calls. */
final class AIInputPrivacy {
 public static function sanitize(string $value):array {
  if(strlen($value)>2000)throw new \InvalidArgumentException('Input too large');
  $warnings=[];
  $patterns=[
   'provider_key'=>'/\bgsk_[A-Za-z0-9_-]{20,}(?![A-Za-z0-9_-])/',
   'private_key'=>'/-----BEGIN (?:RSA |EC |OPENSSH |DSA )?PRIVATE KEY-----[\s\S]*?-----END (?:RSA |EC |OPENSSH |DSA )?PRIVATE KEY-----/i',
   'bearer_token'=>'/\bBearer\s+[A-Za-z0-9._~+\/-]{12,}=?=?/i',
   'credential'=>'/\b(?:api[_-]?key|client[_-]?secret|access[_-]?token|password)\s*[:=]\s*[\x22\x27]?[^\s\x22\x27,;]{6,}/i',
   'email'=>'/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i',
  ];
  foreach($patterns as $kind=>$pattern){$count=0;$next=preg_replace($pattern,'[REDACTED_'.strtoupper($kind).']',$value,-1,$count);if($next===null)throw new \RuntimeException('Redaction failed');$value=$next;if($count>0)$warnings[]=$kind;}
  return ['value'=>$value,'redactions'=>array_values(array_unique($warnings))];
 }
 public static function prepare(array $prepared):array {
  if(($prepared['execution_mode']??null)!=='OFFLINE_PREPARATION')throw new \InvalidArgumentException('Invalid preparation');
  $warnings=[];
  foreach(($prepared['facts']??[]) as $i=>$fact){
   if(!is_array($fact)||!array_key_exists('value',$fact))throw new \InvalidArgumentException('Invalid fact');
   if(is_string($fact['value'])){$clean=self::sanitize($fact['value']);$prepared['facts'][$i]['value']=$clean['value'];foreach($clean['redactions'] as $r)$warnings[$r]=true;}
  }
  foreach(($prepared['context']??[]) as $key=>$value){if(is_string($value)){$clean=self::sanitize($value);$prepared['context'][$key]=$clean['value'];foreach($clean['redactions'] as $r)$warnings[$r]=true;}}
  $prepared['privacy_review']='AUTOMATED_BEST_EFFORT';
  $prepared['redaction_types']=array_keys($warnings);
  $prepared['requires_human_privacy_review']=true;
  return $prepared;
 }
}
