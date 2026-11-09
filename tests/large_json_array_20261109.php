<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/LargeImportFile.php';
use AIVisiory\ServiceWorkbench\LargeImportFile as F;
$dir=sys_get_temp_dir().'/large-json-'.bin2hex(random_bytes(8));mkdir($dir,0700);$n=0;
function jsonStreamCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
function jsonStreamRead(string $path):array{
 $g=F::chunks($path,'gsc',[]);$rows=[];$sizes=[];
 foreach($g as $batch){jsonStreamCheck($batch!==[]&&count($batch)<=500,'bounded nonempty row batches');jsonStreamCheck(strlen(json_encode($batch,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))<=400000,'bounded encoded batches');$sizes[]=count($batch);array_push($rows,...$batch);}
 return [$rows,$g->getReturn(),$sizes];
}
try{
 $file=$dir.'/rows.json';$input=[];for($i=0;$i<1001;$i++)$input[]=['query'=>'запит'.$i,'text'=>'braces } ],comma,quote" andbackslash\\','nested'=>['values'=>[true,null,3]]];
 $bytes="\xEF\xBB\xBF \r\n".json_encode($input,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)."\t\n";file_put_contents($file,$bytes);[$rows,$m,$sizes]=jsonStreamRead($file);
 jsonStreamCheck($rows===$input&&$sizes===[500,500,1],'Unicode/nesting/escapes and500-row boundary');jsonStreamCheck($m===['rows'=>1001,'bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes)],'hash includes BOM andall whitespace');
 $bytes='['.str_repeat(' ',65000).json_encode(['p'=>str_repeat('a',528).'Ж'],JSON_UNESCAPED_UNICODE).']';file_put_contents($file,$bytes);[$rows,$m]=jsonStreamRead($file);jsonStreamCheck($rows[0]['p']===str_repeat('a',528).'Ж'&&$m['sha256']===hash('sha256',$bytes),'UTF8 token crossing64KiB input boundary');
 $value=str_repeat('a',F::RECORD_BYTES-8);$record=json_encode(['p'=>$value]);jsonStreamCheck(strlen($record)===F::RECORD_BYTES,'authored exact record byte boundary');file_put_contents($file,'['.$record.']');[$rows]=jsonStreamRead($file);jsonStreamCheck($rows[0]['p']===$value,'exact64KiB record accepted');
 file_put_contents($file,'['.json_encode(['p'=>$value.'x']).']');try{jsonStreamRead($file);throw new LogicException('oversized row accepted');}catch(InvalidArgumentException $e){jsonStreamCheck($e->getMessage()==='LARGE_RECORD_LIMIT','record overlimit rejected');}
 file_put_contents($file,'[{"n":123456789012345678901234567890}]');[$rows]=jsonStreamRead($file);jsonStreamCheck($rows[0]['n']==='123456789012345678901234567890','big integer never rounded');
 foreach(['{}','[{"x":1},]','[,{}]','[1]','[[]]','[{}]','[{"x":1}{"x":2}]','[{"x":1}] trailing','[{"x":1}][]','[{"x":1}','[{"x":"unterminated}]',"[{\"x\":\"\xff\"}]","[{\"x\":\"unescaped\nnewline\"}]",'[{"x":[}]}'] as $bad){file_put_contents($file,$bad);try{jsonStreamRead($file);throw new LogicException('malformed accepted');}catch(InvalidArgumentException|JsonException $e){jsonStreamCheck(true,'malformed structure/text rejected');}}
 file_put_contents($file,'[]');try{jsonStreamRead($file);throw new LogicException('empty rows accepted');}catch(InvalidArgumentException $e){jsonStreamCheck($e->getMessage()==='LARGE_ROWS_REQUIRED','empty array remains no data');}
 file_put_contents($file,'[{"x":'.str_repeat('[',20).'1'.str_repeat(']',20).'}]');try{jsonStreamRead($file);throw new LogicException('deep row accepted');}catch(InvalidArgumentException $e){jsonStreamCheck($e->getMessage()==='LARGE_JSON_DEPTH','depth cap before decoding');}
 file_put_contents($file,'[{"x":'.str_repeat('[',14).'1'.str_repeat(']',14).'}]');[$rows]=jsonStreamRead($file);jsonStreamCheck(count($rows)===1,'fifteen nested containers accepted');
 file_put_contents($file,'[{"x":'.str_repeat('[',15).'1'.str_repeat(']',15).'}]');try{jsonStreamRead($file);throw new LogicException('sixteen containers accepted');}catch(InvalidArgumentException $e){jsonStreamCheck($e->getMessage()==='LARGE_JSON_DEPTH','sixteen containers rejected asdepth,not syntax');}
 $input=array_fill(0,501,['text'=>str_repeat('x',1000)]);file_put_contents($file,json_encode($input));[$rows,$m,$sizes]=jsonStreamRead($file);jsonStreamCheck(count($rows)===501&&max($sizes)<500,'byte budget splits before row cap');
 $link=$dir.'/link.json';symlink($file,$link);try{jsonStreamRead($link);throw new LogicException('symlink accepted');}catch(InvalidArgumentException $e){jsonStreamCheck($e->getMessage()==='LARGE_FILE_FORMAT','symlink guard retained');}unlink($link);
 echo "PASS $n streaming JSON-array transport assertions\n";
}finally{foreach(glob($dir.'/*') as $path)unlink($path);rmdir($dir);}
