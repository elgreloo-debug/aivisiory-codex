<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/../Json.php';
require_once __DIR__.'/NativeImport.php';
require_once __DIR__.'/NativeResponseGuard.php';
require_once __DIR__.'/PilotLimits.php';
/** Supplied Google envelopes only. Global pagination claims are evaluated against the full file, never one chunk. */
final class NativeBatchImport {
 public const VERSION='native-batch-v520';
 private static function canonical(array $v):array {foreach($v as &$item)if(is_array($item))$item=self::canonical($item);unset($item);if(!array_is_list($v))ksort($v,SORT_STRING);return $v;}
 private static function same(mixed $a,mixed $b):bool {return is_array($a)&&is_array($b)?self::canonical($a)===self::canonical($b):$a===$b;}
 private static function hash(array $header):string{return hash('sha256',\AIVisiory\Serialization\Json::encode(self::canonical($header),JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION|JSON_UNESCAPED_UNICODE));}
 private static function prepare(string $service,array $header,int $fileRows):array {
  Input::integer($fileRows,1,50000);PilotLimits::rows($fileRows);Input::clean($header);if(!in_array($service,['gsc','ga4'],true)||array_diff(array_keys($header),['provider','period','request_context','response'])||strlen(\AIVisiory\Serialization\Json::encode($header,JSON_THROW_ON_ERROR))>65536)throw new \InvalidArgumentException('INVALID_NATIVE_MANIFEST');
  if(($header['provider']??null)!==($service==='gsc'?'google_gsc':'google_ga4')||!is_array($header['response']??null)||!is_array($header['request_context']??null)||!is_array($header['period']??null)||($header['response']['rows']??[])!==[])throw new \InvalidArgumentException('INVALID_NATIVE_MANIFEST');
  NativeResponseGuard::check($header['response']);
  $safe=$header;$safe['response']['rows']=[];
  if(isset($safe['response']['metadata'])){if(!is_array($safe['response']['metadata']))throw new \InvalidArgumentException('INVALID_NATIVE_METADATA');foreach(['subjectToThresholding','dataLossFromOtherRow'] as $flag)if(array_key_exists($flag,$safe['response']['metadata'])&&!is_bool($safe['response']['metadata'][$flag]))throw new \InvalidArgumentException('INVALID_NATIVE_METADATA');if(array_key_exists('samplingMetadatas',$safe['response']['metadata'])&&(!is_array($safe['response']['metadata']['samplingMetadatas'])||!array_is_list($safe['response']['metadata']['samplingMetadatas'])))throw new \InvalidArgumentException('INVALID_NATIVE_METADATA');}
  $declaredTotal=null;if(array_key_exists('rowCount',$safe['response'])){$count=$safe['response']['rowCount'];if(is_string($count)&&preg_match('/^(0|[1-9][0-9]{0,11})$/D',$count))$count=(int)$count;$count=Input::integer($count);$declaredTotal=$count;if($count<$fileRows)throw new \InvalidArgumentException('NATIVE_ROW_COUNT_MISMATCH');if($count>$fileRows)$safe['request_context']['complete']=false;unset($safe['response']['rowCount']);}
  if(NativeImport::paginationIncomplete($header['provider'],$safe['request_context'],$fileRows,$declaredTotal))$safe['request_context']['complete']=false;
  // Evaluate the global scope once, rather than reclassifying each individual chunk.
  unset($safe['request_context']['startRow'],$safe['request_context']['rowLimit'],$safe['request_context']['offset'],$safe['request_context']['limit']);
  $zone=$safe['response']['metadata']['timeZone']??null;if($zone!==null){if(!is_string($zone))throw new \InvalidArgumentException('INVALID_SOURCE_TIMEZONE');$requested=$safe['request_context']['timezone']??null;if($requested!==null&&$requested!==$zone)throw new \InvalidArgumentException('NATIVE_TIMEZONE_MISMATCH');$safe['request_context']['timezone']=$zone;}
  return $safe;
 }
 public static function describe(string $service,array $header,int $fileRows):array {
  $safe=self::prepare($service,$header,$fileRows);$normalized=NativeImport::normalize($service,$safe);$metadata=['start'=>$normalized['start'],'end'=>$normalized['end'],'_source_context'=>$normalized['_source_context']];if($service==='ga4')$metadata['currency']=$normalized['currency'];$metadata['_native']=['provider'=>$header['provider'],'expected_rows'=>$fileRows,'header_sha256'=>self::hash($header),'adapter_version'=>self::VERSION];return $metadata;
 }
 public static function normalize(string $service,array $manifest,array $payload):array {
  if(array_diff(array_keys($payload),['header','rows','file_rows'])||!is_array($payload['header']??null)||!is_int($payload['file_rows']??null))throw new \InvalidArgumentException('INVALID_NATIVE_MANIFEST');$rows=Input::rows($payload['rows']??null,500);$described=self::describe($service,$payload['header'],$payload['file_rows']);if(!self::same($manifest['_native']??null,$described['_native']))throw new \DomainException('NATIVE_MANIFEST_MISMATCH');
  foreach(['start','end','currency','_source_context'] as $key)if(!self::same($manifest[$key]??null,$described[$key]??null))throw new \DomainException('NATIVE_MANIFEST_MISMATCH');$safe=self::prepare($service,$payload['header'],$payload['file_rows']);$safe['response']['rows']=$rows;return NativeImport::normalize($service,$safe);
 }
}
