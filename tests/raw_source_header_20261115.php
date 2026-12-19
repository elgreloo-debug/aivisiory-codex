<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/RawSourceImport.php';
use AIVisiory\ServiceWorkbench\RawSourceImport as R;
$n=0;function hh(bool $v):void{global $n;if(!$v)throw new RuntimeException('HEADER_CHECK_FAILED');$n++;}
$h=['csrf'=>str_repeat('c',64),'project_id'=>1,'service'=>'gsc','metadata'=>['start'=>'2026-10-01','end'=>'2026-10-31'],'request_key'=>str_repeat('a',32),'format'=>'csv','lang'=>'en','sha256'=>str_repeat('b',64)];
function parseHeader(string $text):array{$s=fopen('php://temp','w+b');fwrite($s,$text);rewind($s);try{$h=R::header($s);return [$h,stream_get_contents($s)];}finally{fclose($s);}}
$line=json_encode($h);$body="\xEF\xBB\xBFraw\x00\r\n";[$actual,$rest]=parseHeader($line."\n".$body);hh($actual===$h&&$rest===$body);
[$actual,$rest]=parseHeader($line.str_repeat(' ',R::HEADER_BYTES-strlen($line)-1)."\n".$body);hh($actual===$h&&$rest===$body);
foreach([$line.str_repeat(' ',R::HEADER_BYTES-strlen($line))."\n",$line,'false' . "\n",'[]' . "\n",'{bad' . "\n",json_encode($h+['source_bytes'=>1])."\n",json_encode(array_replace($h,['project_id'=>'1']))."\n",json_encode(array_replace($h,['sha256'=>'bad']))."\n",json_encode(array_replace($h,['format'=>'php']))."\n"] as $bad){try{parseHeader($bad);throw new LogicException('HEADER_ACCEPTED');}catch(InvalidArgumentException $e){hh($e->getMessage()==='INVALID_SOURCE_HEADER');}}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Actual bounded framing,32KiB exact/+1,opaque body bytes,malformed/truncated/unknown fields and strict types']).PHP_EOL;
