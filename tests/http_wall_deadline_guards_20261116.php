<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Http/HttpWallDeadline.php';
use AIVisiory\Http\HttpWallDeadline as D;
$n=0;$files=[];
function dg(bool $value):void{global $n;if(!$value)throw new RuntimeException('HTTP_DEADLINE_GUARD_TEST_'.$n);$n++;}
function guardResult(array $args):int{
 $p=proc_open([PHP_BINARY,__DIR__.'/../src/Http/http_deadline_watchdog.php',...$args],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($p);dg($out===''&&$err==='');return $code;
}
try{
 dg(D::beginForRequest()===null);dg(guardResult([])===2);dg(guardResult(['/tmp/not-a-request'])===2);
 $base=['pid'=>getmypid(),'start_ticks'=>D::ticks(getmypid()),'expires_ns'=>hrtime(true)+1000000000,'state'=>'ACTIVE','connections'=>[]];
 foreach([['pid'=>1],['start_ticks'=>'0'],['expires_ns'=>0],['state'=>'DONE']] as $change){
  $file=D::DIRECTORY.'/request-'.bin2hex(random_bytes(12)).'.json';$files[]=$file;$json=json_encode(array_replace($base,$change));file_put_contents($file,$json);chmod($file,0600);dg(guardResult([$file])===2);dg(file_get_contents($file)===$json);
 }
 $file=D::DIRECTORY.'/request-'.bin2hex(random_bytes(12)).'.json';$files[]=$file;file_put_contents($file,json_encode($base));chmod($file,0644);dg(guardResult([$file])===2);dg(is_file($file));
 $foreign=D::DIRECTORY.'/own-foreign-test';$files[]=$foreign;file_put_contents($foreign,'OWN_SENTINEL');chmod($foreign,0600);$link=D::DIRECTORY.'/request-'.bin2hex(random_bytes(12)).'.json';$files[]=$link;symlink($foreign,$link);dg(guardResult([$link])===2);dg(is_link($link)&&file_get_contents($foreign)==='OWN_SENTINEL');
 echo json_encode(['status'=>'PASS','checks'=>$n]).PHP_EOL;
}finally{foreach($files as $file)if(is_file($file)||is_link($file))unlink($file);}
