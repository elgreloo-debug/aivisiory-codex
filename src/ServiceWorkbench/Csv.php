<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
/** Bounded, formula-safe CSV of an authorized stored service report. */
final class Csv {
 public const MAX_FIELD_BYTES=2048;
 public const MAX_OUTPUT_BYTES=4194304;
 public static function render(array $record):string {
  $json=json_encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
  if(strlen($json)>1048576)throw new \InvalidArgumentException('REPORT_TOO_LARGE');
  // 100 accepted AI observations may contain 5000 citations and 5000 host labels.
  $maxScalars=($record['result']['service']??$record['service']??null)==='ai_mentions'?12000:10000;
  $stream=fopen('php://temp/maxmemory:1048576','w+');
  if($stream===false)throw new \RuntimeException('CSV_STREAM_UNAVAILABLE');
  try {
   $bytes=fputcsv($stream,['field','value'],',','"','');
   if($bytes===false)throw new \RuntimeException('CSV_WRITE_FAILED');
   $count=0;
   $walk=static function(mixed $value,string $path,int $depth)use(&$walk,&$count,&$bytes,$stream,$maxScalars):void {
    if($depth>12)throw new \InvalidArgumentException('REPORT_TOO_COMPLEX');
    if(is_array($value)){
     foreach($value as $key=>$child){
      $segment=(string)$key;
      if(strlen($segment)>self::MAX_FIELD_BYTES)throw new \InvalidArgumentException('INVALID_REPORT_FIELD');
      $simple=preg_match('/^[a-zA-Z0-9_-]+$/D',$segment)===1;
      $next=$simple?($path===''?$segment:$path.'.'.$segment):$path.'['.json_encode($segment,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).']';
      $walk($child,$next,$depth+1);
     }
     return;
    }
    if($count>=$maxScalars)throw new \InvalidArgumentException('REPORT_TOO_COMPLEX');
    if(!is_scalar($value)&&$value!==null)throw new \InvalidArgumentException('INVALID_REPORT_VALUE');
    $cell=$value===null?'':(is_bool($value)?($value?'true':'false'):(is_float($value)?json_encode($value,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION):(string)$value));
    $safe=static function(string $value):string {
     return preg_match('/^[\s\x00-\x1F]*[=+@\-]/u',$value)===1?"'".$value:$value;
    };
    $path=$safe($path);$cell=$safe($cell);
    $written=fputcsv($stream,[$path,$cell],',','"','');
    if($written===false)throw new \RuntimeException('CSV_WRITE_FAILED');
    $bytes+=$written;if($bytes>self::MAX_OUTPUT_BYTES)throw new \InvalidArgumentException('REPORT_TOO_LARGE');
    $count++;
   };
   $walk($record,'',0);
   rewind($stream);
   $out=stream_get_contents($stream);
   if(!is_string($out))throw new \RuntimeException('CSV_READ_FAILED');
   return $out;
  } finally {fclose($stream);}
 }
}
