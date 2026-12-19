<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/../Json.php';
require_once __DIR__.'/LargeDataset.php';

/** Bounded CSV/NDJSON/canonical JSON-array reader; hashes exactly the consumed bytes. */
final class LargeImportFile {
 public const RECORD_BYTES=65536;
 private const JSON_ROW_DEPTH=15; // json_decode(depth16) accepts at most15 nested containers.
 /** Structural validation before dataset creation; server append still validates row semantics. */
 public static function inspect(string $path,string $service,array $metadata):array {
  $reader=self::chunks($path,$service,$metadata);$parts=0;
  foreach($reader as $batch)if(++$parts>LargeDataset::MAX_CHUNKS)throw new \InvalidArgumentException('LARGE_CHUNK_LIMIT');
  return $reader->getReturn()+['chunks'=>$parts];
 }
 public static function chunks(string $path,string $service,array $metadata):\Generator{
  $type=strtolower(pathinfo($path,PATHINFO_EXTENSION));
  if(!in_array($type,['csv','ndjson','jsonl','json'],true)||is_link($path)||!is_file($path))throw new \InvalidArgumentException('LARGE_FILE_FORMAT');
  clearstatcache(true,$path);$size=filesize($path);if($size===false||$size<1||$size>LargeDataset::MAX_BYTES)throw new \InvalidArgumentException('LARGE_FILE_SIZE');PilotLimits::sourceBytes($size);
  if($type==='json'){$reader=self::jsonChunks($path);yield from $reader;return $reader->getReturn();}
  $stream=fopen($path,'rb');if(!$stream)throw new \RuntimeException('LARGE_FILE_UNREADABLE');$hash=hash_init('sha256');$bytes=0;$rows=0;$batch=[];$budget=2;$record='';$quoted=false;$header=null;$first=true;
  try{
   $process=static function(string $text)use($type,$service,$metadata,&$header,&$first):?array{
    if($first){$first=false;$text=preg_replace('/^\xEF\xBB\xBF/','',$text)??$text;}
    if(trim($text)==='')return null;
    if($type==='csv'){
     if($header===null){$header=$text;return null;}
     $parsed=CsvDataset::parse($service,$header."\n".$text."\n",['period'=>$metadata]);
     if($service==='ga4'&&$parsed['currency']!==($metadata['currency']??null))throw new \InvalidArgumentException('MIXED_CSV_CURRENCIES');
     if(count($parsed['rows'])!==1)throw new \InvalidArgumentException('LARGE_CSV_RECORD');return $parsed['rows'][0];
    }
    try{$row=json_decode($text,true,16,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);}catch(\JsonException $e){throw new \InvalidArgumentException('LARGE_JSON_SYNTAX',0,$e);}if(!is_array($row)||array_is_list($row))throw new \InvalidArgumentException('LARGE_JSON_ROW');return $row;
   };
   while(!feof($stream)){
    $raw=fread($stream,65536);if($raw===false)throw new \RuntimeException('LARGE_FILE_READ_FAILED');if($raw===''&&!feof($stream))throw new \RuntimeException('LARGE_FILE_READ_STALLED');$bytes+=strlen($raw);if($bytes>LargeDataset::MAX_BYTES)throw new \InvalidArgumentException('LARGE_FILE_SIZE');PilotLimits::sourceBytes($bytes);hash_update($hash,$raw);
    for($i=0,$length=strlen($raw);$i<$length;$i++){
     // Skip ordinary byte runs in C. Quote state still spans reads and embedded newlines.
     $span=strcspn($raw,$type==='csv'?"\n\"":"\n",$i);
     if($span){
      if(strlen($record)+$span>self::RECORD_BYTES)throw new \InvalidArgumentException('LARGE_RECORD_LIMIT');
      $record.=substr($raw,$i,$span);
      $i+=$span;
      if($i===$length)break;
     }
     $ch=$raw[$i];if($type==='csv'&&$ch==='"')$quoted=!$quoted;
     if($ch==="\n"&&!$quoted){
      $row=$process(rtrim($record,"\r"));$record='';if($row===null)continue;
      if(++$rows>LargeDataset::MAX_ROWS)throw new \InvalidArgumentException('LARGE_TOTAL_LIMIT');PilotLimits::rows($rows);$n=strlen(\AIVisiory\Serialization\Json::encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))+1;
      if(count($batch)>=LargeDataset::CHUNK_ROWS||$budget+$n>400000){yield $batch;$batch=[];$budget=2;}$batch[]=$row;$budget+=$n;
     }else{$record.=$ch;if(strlen($record)>self::RECORD_BYTES)throw new \InvalidArgumentException('LARGE_RECORD_LIMIT');}
    }
   }
   if($quoted)throw new \InvalidArgumentException('LARGE_CSV_QUOTE');
   if($record!==''){
    $row=$process(rtrim($record,"\r"));if($row!==null){if(++$rows>LargeDataset::MAX_ROWS)throw new \InvalidArgumentException('LARGE_TOTAL_LIMIT');PilotLimits::rows($rows);$n=strlen(\AIVisiory\Serialization\Json::encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))+1;if(count($batch)>=LargeDataset::CHUNK_ROWS||$budget+$n>400000){yield $batch;$batch=[];}$batch[]=$row;}
   }
   if($rows===0)throw new \InvalidArgumentException('LARGE_ROWS_REQUIRED');if($batch)yield $batch;
   return ['rows'=>$rows,'bytes'=>$bytes,'sha256'=>hash_final($hash)];
  }finally{fclose($stream);}
 }
 /** Stream only a top-level array of row objects; native envelopes use the separate native importer. */
 private static function jsonChunks(string $path):\Generator {
  $stream=fopen($path,'rb');if(!$stream)throw new \RuntimeException('LARGE_FILE_UNREADABLE');
  $hash=hash_init('sha256');$bytes=0;$rows=0;$batch=[];$budget=2;$state='START';$record='';$depth=0;$string=false;$escape=false;$first=true;
  try{
   while(!feof($stream)){
    $raw=fread($stream,65536);if($raw===false)throw new \RuntimeException('LARGE_FILE_READ_FAILED');if($raw===''&&!feof($stream))throw new \RuntimeException('LARGE_FILE_READ_STALLED');
    $bytes+=strlen($raw);if($bytes>LargeDataset::MAX_BYTES)throw new \InvalidArgumentException('LARGE_FILE_SIZE');PilotLimits::sourceBytes($bytes);hash_update($hash,$raw);
    if($first){$first=false;if(str_starts_with($raw,"\xEF\xBB\xBF"))$raw=substr($raw,3);}
    for($i=0,$length=strlen($raw);$i<$length;$i++){
     $ch=$raw[$i];
     if($state==='ROW'){
      $record.=$ch;if(strlen($record)>self::RECORD_BYTES)throw new \InvalidArgumentException('LARGE_RECORD_LIMIT');
      if($string){if($escape)$escape=false;elseif($ch==='\\')$escape=true;elseif($ch==='"')$string=false;continue;}
      if($ch==='"'){$string=true;continue;}
      if($ch==='{'||$ch==='['){if(++$depth>self::JSON_ROW_DEPTH)throw new \InvalidArgumentException('LARGE_JSON_DEPTH');}
      elseif($ch==='}'||$ch===']')$depth--;
      if($depth===0){
       try{$row=json_decode($record,true,16,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);}catch(\JsonException $e){throw new \InvalidArgumentException('LARGE_JSON_SYNTAX',0,$e);}
       if(!is_array($row)||array_is_list($row))throw new \InvalidArgumentException('LARGE_JSON_ROW');
       if(++$rows>LargeDataset::MAX_ROWS)throw new \InvalidArgumentException('LARGE_TOTAL_LIMIT');PilotLimits::rows($rows);$n=strlen(\AIVisiory\Serialization\Json::encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))+1;
       if(count($batch)>=LargeDataset::CHUNK_ROWS||$budget+$n>400000){yield $batch;$batch=[];$budget=2;}
       $batch[]=$row;$budget+=$n;$record='';$state='AFTER_ROW';
      }
      continue;
     }
     if(str_contains(" \t\r\n",$ch))continue;
     if($state==='START'&&$ch==='['){$state='FIRST_ROW';continue;}
     if(($state==='FIRST_ROW'||$state==='NEXT_ROW')&&$ch==='{'){$state='ROW';$record='{';$depth=1;$string=false;$escape=false;continue;}
     if(($state==='FIRST_ROW'||$state==='AFTER_ROW')&&$ch===']'){$state='END';continue;}
     if($state==='AFTER_ROW'&&$ch===','){$state='NEXT_ROW';continue;}
     throw new \InvalidArgumentException('LARGE_JSON_SYNTAX');
    }
   }
   if($state!=='END')throw new \InvalidArgumentException('LARGE_JSON_SYNTAX');
   if($rows===0)throw new \InvalidArgumentException('LARGE_ROWS_REQUIRED');if($batch)yield $batch;
   return ['rows'=>$rows,'bytes'=>$bytes,'sha256'=>hash_final($hash)];
  }finally{fclose($stream);}
 }

}
