<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/LargeImportFile.php';
require_once __DIR__.'/../src/ServiceWorkbench/CsvDataset.php';
require_once __DIR__.'/../src/ServiceWorkbench/PilotLimits.php';
use AIVisiory\ServiceWorkbench\LargeImportFile as Reader;
function readFixture(string $format,string $data,?string $failure=null):array{
 $file=sys_get_temp_dir().'/stream-'.bin2hex(random_bytes(16)).'.'.$format;
 try{
  file_put_contents($file,$data);
  $reader=Reader::chunks($file,'gsc',['start'=>'2026-10-01','end'=>'2026-10-31']);
  $rows=iterator_to_array($reader);
  if($failure!==null||$reader->getReturn()['sha256']!==hash('sha256',$data))throw new RuntimeException('Unexpected stream result '.$failure);
  return $rows[0][0];
 }catch(InvalidArgumentException $e){
  if($e->getMessage()!==$failure)throw $e;
  return [];
 }finally{unlink($file);}
}
$header="date,query,url,clicks,impressions,position\r\n";
$tail=',https://large.example/a,1,2,3';
foreach([65534,65535,65536,65537] as $offset){
 $start=$header.'2026-10-20,"';
 $prefix=$header.str_repeat("\n",$offset-strlen($start)).'2026-10-20,"';
 $row=readFixture('csv',$prefix.'""test"'.$tail."\r\n");
 if($row['query']!=='"test')throw new RuntimeException('Split double quote');
 readFixture('csv',$prefix."unfinished\n",'LARGE_CSV_QUOTE');
}
readFixture('csv',$header.'2026-10-20,mis"quoted"'.$tail,'INVALID_CSV_QUOTE');
$full='{"a":"'.str_repeat('x',Reader::RECORD_BYTES-8).'"}';
foreach(['',"\n"] as $end){
 if(strlen(readFixture('ndjson',$full.$end)['a'])!==Reader::RECORD_BYTES-8)throw new RuntimeException('Short record');
 readFixture('ndjson',$full.' '.$end,'LARGE_RECORD_LIMIT');
}
echo "PASS stream boundaries\n";
