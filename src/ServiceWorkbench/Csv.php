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
  $overlap=$search&&$report['service']==='cannibalization';
  if($overlap&&(($record['service_id']??$report['service'])!==$report['service']||
      ($record['source']??$report['source'])!==$report['source']||($record['state']??$report['status'])!==$report['status']))
   $overlap=$search=false;
  $mentions=is_array($report)&&($record['source']??'USER_IMPORTED_AI_OBSERVATIONS')==='USER_IMPORTED_AI_OBSERVATIONS'
   ?ReportBudget::mentionBytes((string)($record['service_id']??$report['service']??''),$report):0;
  // Up to 100 × (50 citation URLs + 50 distinct hosts + 6 scalar fields), plus metadata.
  // Up to 500 dated URL pairs, replicated in three factors, findings and tasks.
  $maxFields=$overlap?180000:($search?120000:($mentions?max(10000,2000+2*$report['metrics']['listed_citations']):10000));
  if(strlen($json)>($search?ReportBudget::SEARCH_BYTES+65536:max(1048576,$mentions+65536)))throw new \InvalidArgumentException('REPORT_TOO_LARGE');
  $stream=fopen('php://temp/maxmemory:1048576','w+');
  if($stream===false)throw new \RuntimeException('CSV_STREAM_UNAVAILABLE');
  try {
   fputcsv($stream,['field','value'],',','"','');
   $count=0;
   $walk=static function(mixed $value,string $path,int $depth)use(&$walk,&$count,$stream,$maxFields,$overlap):void {
    if($depth>12||$count>$maxFields)throw new \InvalidArgumentException('REPORT_TOO_COMPLEX');
    if(is_array($value)){
     foreach($value as $key=>$child){
      $segment=(string)$key;
      // K05 and K06 use the imported query or URL as a group key.
      if(strlen($segment)>256&&(!$overlap||strlen($segment)>2049||
          !preg_match('~^result\.(?:checks\.\d+|detail\.dataset_factor_observations\.K0[56])\.evidence\.groups$~D',$path)))
       throw new \InvalidArgumentException('INVALID_REPORT_FIELD');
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
