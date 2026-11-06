<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/LargeDataset.php';

/** Bounded CSV/NDJSON reader; hashes exactly the consumed bytes, including line endings. */
final class LargeImportFile {
 public const RECORD_BYTES=65536;
 public static function chunks(string $path,string $service,array $metadata):\Generator{
  $type=strtolower(pathinfo($path,PATHINFO_EXTENSION));
  if(!in_array($type,['csv','ndjson'],true)||is_link($path)||!is_file($path))throw new \InvalidArgumentException('LARGE_FILE_FORMAT');
  $size=filesize($path);if($size===false||$size<1||$size>LargeDataset::MAX_BYTES)throw new \InvalidArgumentException('LARGE_FILE_SIZE');
  $stream=fopen($path,'rb');if(!$stream)throw new \RuntimeException('LARGE_FILE_UNREADABLE');$hash=hash_init('sha256');$bytes=0;$rows=0;$batch=[];$budget=2;$record='';$quoted=false;$header=null;$first=true;
  try{
   $process=static function(string $text)use($type,$service,$metadata,&$header,&$first):?array{
    if($first){$first=false;$text=preg_replace('/^\xEF\xBB\xBF/','',$text)??$text;}
    if($type==='csv'){
     if($header===null){$header=$text;return null;}
     $parsed=CsvDataset::parse($service,$header."\n".$text."\n",['period'=>$metadata]);
     if($service==='ga4'&&$parsed['currency']!==($metadata['currency']??null))throw new \InvalidArgumentException('MIXED_CSV_CURRENCIES');
     if(count($parsed['rows'])!==1)throw new \InvalidArgumentException('LARGE_CSV_RECORD');return $parsed['rows'][0];
    }
    $row=json_decode($text,true,16,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);if(!is_array($row)||array_is_list($row))throw new \InvalidArgumentException('LARGE_JSON_ROW');return $row;
   };
   while(!feof($stream)){
    $raw=fread($stream,65536);if($raw===false)throw new \RuntimeException('LARGE_FILE_READ_FAILED');if($raw===''&&!feof($stream))throw new \RuntimeException('LARGE_FILE_READ_STALLED');$bytes+=strlen($raw);if($bytes>LargeDataset::MAX_BYTES)throw new \InvalidArgumentException('LARGE_FILE_SIZE');hash_update($hash,$raw);
    for($i=0,$length=strlen($raw);$i<$length;$i++){
     $ch=$raw[$i];if($type==='csv'&&$ch==='"')$quoted=!$quoted;
     if($ch==="\n"&&!$quoted){
      $row=$process(rtrim($record,"\r"));$record='';if($row===null)continue;
      if(++$rows>LargeDataset::MAX_ROWS)throw new \InvalidArgumentException('LARGE_TOTAL_LIMIT');$n=strlen(json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))+1;
      if(count($batch)>=LargeDataset::CHUNK_ROWS||$budget+$n>400000){yield $batch;$batch=[];$budget=2;}$batch[]=$row;$budget+=$n;
     }else{$record.=$ch;if(strlen($record)>self::RECORD_BYTES)throw new \InvalidArgumentException('LARGE_RECORD_LIMIT');}
    }
   }
   if($quoted)throw new \InvalidArgumentException('LARGE_CSV_QUOTE');
   if($record!==''){
    $row=$process(rtrim($record,"\r"));if($row!==null){if(++$rows>LargeDataset::MAX_ROWS)throw new \InvalidArgumentException('LARGE_TOTAL_LIMIT');$n=strlen(json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))+1;if(count($batch)>=LargeDataset::CHUNK_ROWS||$budget+$n>400000){yield $batch;$batch=[];}$batch[]=$row;}
   }
   if($rows===0)throw new \InvalidArgumentException('LARGE_ROWS_REQUIRED');if($batch)yield $batch;
   return ['rows'=>$rows,'bytes'=>$bytes,'sha256'=>hash_final($hash)];
  }finally{fclose($stream);}
 }
}
