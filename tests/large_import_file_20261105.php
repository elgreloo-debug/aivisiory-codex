<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/LargeImportFile.php';
use AIVisiory\ServiceWorkbench\LargeImportFile as F;
$dir=sys_get_temp_dir().'/large-file-'.bin2hex(random_bytes(8));mkdir($dir,0700);$n=0;$m=['start'=>'2026-10-01','end'=>'2026-10-31'];
function lf(bool $ok,string $label):void{global $n;$n++;if(!$ok)throw new RuntimeException($label);}
function lfRead(string $file,array $m):array{$g=F::chunks($file,'gsc',$m);$rows=[];$sizes=[];foreach($g as $batch){$sizes[]=count($batch);array_push($rows,...$batch);}return [$rows,$g->getReturn(),$sizes];}
try{
 $file=$dir.'/test.ndjson';$bytes='';for($i=0;$i<1001;$i++)$bytes.=json_encode(['date'=>'2026-10-20','query'=>'запит'.$i,'url'=>'https://example.org/'.$i,'clicks'=>1,'impressions'=>2,'position'=>3],JSON_UNESCAPED_UNICODE)."\n";file_put_contents($file,$bytes);[$rows,$meta,$sizes]=lfRead($file,$m);lf($sizes===[500,500,1],'bounded chunk sizes');lf(count($rows)===1001&&$rows[1000]['query']==='запит1000','exact Unicode rows');lf($meta['sha256']===hash('sha256',$bytes)&&$meta['bytes']===strlen($bytes),'hash consumed raw bytes');
 file_put_contents($file,rtrim($bytes,"\n"));[$rows,$meta]=lfRead($file,$m);lf(count($rows)===1001&&$meta['sha256']===hash_file('sha256',$file),'EOF without LF');
 $csv=$dir.'/test.csv';$text="\xEF\xBB\xBFDate,Query,Page,Clicks,Impressions,Position\r\n2026-10-20,\"first\nwith \"\"quotes\"\"\",https://example.org/a,1,2,3\r\n2026-10-20,last,https://example.org/b,2,4,5";file_put_contents($csv,$text);[$rows,$meta]=lfRead($csv,$m);lf(count($rows)===2&&$rows[0]['query']==="first\nwith \"quotes\"",'multiline quoted CSV');lf($meta['sha256']===hash('sha256',$text),'CSV raw hash includes BOM CRLF');
 // The first record crosses the reader64KiB boundary while remaining below its record cap.
 $text="Date,Query,Page,Clicks,Impressions,Position\n2026-10-20,\"".str_repeat('a',65470)."\",https://example.org/a,1,2,3\n";file_put_contents($csv,$text);[$rows,$meta]=lfRead($csv,$m);lf(strlen($rows[0]['query'])===65470&&$meta['sha256']===hash('sha256',$text),'record crossing64KiB read boundary preserved; semantic validation belongs to append');
 foreach(["\n",'[]',"{\"query\":\"\xff\"}",'{}' . "\n" . str_repeat('x',65537)] as $bad){file_put_contents($file,$bad);try{lfRead($file,$m);throw new LogicException('malformed accepted');}catch(InvalidArgumentException|JsonException $e){lf(true,'malformed input rejected');}}
 file_put_contents($csv,"Date,Query\n\"unterminated");try{lfRead($csv,$m);throw new LogicException('quote accepted');}catch(InvalidArgumentException $e){lf($e->getMessage()==='LARGE_CSV_QUOTE','unclosed CSV quote');}
 file_put_contents($file,'');try{lfRead($file,$m);throw new LogicException('empty accepted');}catch(InvalidArgumentException $e){lf($e->getMessage()==='LARGE_FILE_SIZE','empty rejected');}
 $link=$dir.'/link.ndjson';symlink($file,$link);try{lfRead($link,$m);throw new LogicException('symlink accepted');}catch(InvalidArgumentException $e){lf($e->getMessage()==='LARGE_FILE_FORMAT','symlink rejected');}unlink($link);
 echo json_encode(['status'=>'PASS','assertions'=>$n])."\n";
}finally{foreach(glob($dir.'/*') as $p)unlink($p);rmdir($dir);}
