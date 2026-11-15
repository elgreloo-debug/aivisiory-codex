<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Operations/DiskHealth.php';require_once __DIR__.'/../src/Operations/AlertSpool.php';
use AIVisiory\Operations\{DiskHealth as D,AlertSpool as A};
$n=0;function dh(bool $v):void{global $n;if(!$v)throw new RuntimeException('DISK_CONTRACT_FAILED');$n++;}
foreach([[1073741824,10737418240,'OK'],[1073741823,10737418240,'LOW'],[2*1073741824,30*1073741824,'LOW'],[false,10,'UNKNOWN'],[10,false,'UNKNOWN'],[-1,10,'UNKNOWN'],[11,10,'UNKNOWN'],[0,0,'UNKNOWN'],[INF,INF,'UNKNOWN']] as [$f,$t,$state])dh(D::assess($f,$t)['state']===$state);
$dir=sys_get_temp_dir().'/disk-alert-'.bin2hex(random_bytes(6));mkdir($dir,0700);
try{
 $low=['disk'=>['filesystems'=>['application'=>D::assess(1,100)]]];dh(A::record($dir,$low)['requires_attention']);dh(!A::record($dir,$low)['emitted']);
 $ok=['disk'=>['filesystems'=>['application'=>D::assess(2*1073741824,10*1073741824)]]];$r=A::record($dir,$ok);dh($r['emitted']&&!$r['requires_attention']);
 $events=array_map(fn($l)=>json_decode($l,true),file($dir.'/alerts.jsonl',FILE_IGNORE_NEW_LINES));dh(count($events)===2&&$events[0]['type']==='QUEUE_ATTENTION'&&$events[1]['type']==='QUEUE_RECOVERED');
 dh(!str_contains(file_get_contents($dir.'/alerts.jsonl'),$dir));dh(isset(D::inspect(['application'=>__DIR__])['filesystems']['application']));
 echo "PASS $n disk/alert checks\n";
}finally{foreach(glob($dir.'/*')?:[] as $f)unlink($f);rmdir($dir);}
