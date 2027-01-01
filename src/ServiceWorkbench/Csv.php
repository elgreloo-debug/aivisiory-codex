<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/../Json.php';
require_once __DIR__.'/ReportBudget.php';
/** Bounded, formula-safe CSV of an authorized stored service report. */
final class Csv {
 public static function render(array $record):string {
  $json=\AIVisiory\Serialization\Json::encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
  $report=$record['result']??[];
  $search=is_array($report)&&ReportBudget::isLocalSearch((string)($report['service']??''),$report);
  $maxFields=$search?120000:10000;
  if(strlen($json)>($search?ReportBudget::SEARCH_BYTES+65536:1048576))throw new \InvalidArgumentException('REPORT_TOO_LARGE');
  $stream=fopen('php://temp/maxmemory:1048576','w+');
  if($stream===false)throw new \RuntimeException('CSV_STREAM_UNAVAILABLE');
  try {
   fputcsv($stream,['field','value'],',','"','');
   $count=0;
   $walk=static function(mixed $value,string $path,int $depth)use(&$walk,&$count,$stream,$maxFields):void {
    if($depth>12||$count>$maxFields)throw new \InvalidArgumentException('REPORT_TOO_COMPLEX');
    if(is_array($value)){
     foreach($value as $key=>$child){
      $segment=(string)$key;
      if(strlen($segment)>256)throw new \InvalidArgumentException('INVALID_REPORT_FIELD');
      $walk($child,$path===''?$segment:$path.'.'.$segment,$depth+1);
     }
     return;
    }
    if(!is_scalar($value)&&$value!==null)throw new \InvalidArgumentException('INVALID_REPORT_VALUE');
    $cell=$value===null?'':(is_bool($value)?($value?'true':'false'):(is_float($value)?\AIVisiory\Serialization\Json::encode($value):(string)$value));
    $safe=static function(string $value):string {
     return preg_match('/^[\s\x00-\x1F]*[=+@\-]/u',$value)===1?"'".$value:$value;
    };
    $path=$safe($path);$cell=$safe($cell);
    if(fputcsv($stream,[$path,$cell],',','"','')===false)throw new \RuntimeException('CSV_WRITE_FAILED');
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
