<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Operations/WebTemporaryStorageHealth.php';
use AIVisiory\Operations\WebTemporaryStorageHealth as H;
$n=0;function wsh(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('WEB_STORAGE_CONTRACT_FAILED_'.$n);$n++;}
// Independent boundary expectations: byte minimum8MiB/10%, inode minimum64/5%.
foreach([[8388608,83886080,64,1280,'OK'],[8388607,83886080,64,1280,'LOW'],[8388608,83886081,64,1280,'LOW'],[10000000,20000000,63,100,'LOW'],[10000000,20000000,64,1281,'LOW'],[10000000,20000000,64,1280,'OK'],[0,134217728,16384,16384,'LOW'],[134217728,134217728,0,16384,'LOW'],[-1,10,1,1,'UNKNOWN'],[11,10,1,1,'UNKNOWN'],[0,0,1,1,'UNKNOWN'],[1,10,-1,1,'UNKNOWN'],[1,10,2,1,'UNKNOWN'],[1,10,0,0,'UNKNOWN']] as [$f,$t,$i,$it,$expected]){
 $a=H::assess($f,$t,$i,$it);wsh($a['state']===$expected);wsh($a['requires_attention']===($expected!=='OK'));
}
wsh(H::parse("4096:32760:32768:16384:16000\n")===H::assess(134184960,134217728,16000,16384));
foreach(['','garbage','4096:1:1:1:2','0:1:1:1:1','-1:1:1:1:1','1:2:1:1:1',"1:1:1:1:1\nsecret",'9999999999:999999999999999:999999999999999:1:1'] as $bad)wsh(H::parse($bad)['state']==='UNKNOWN');
wsh(!H::parse("4096:32760:32768:16384:16000\n")['bytes_low']);
wsh(H::assess(134000000,134217728,1,16384)['inodes_low']);
echo json_encode(['status'=>'PASS','checks'=>$n]).PHP_EOL;
