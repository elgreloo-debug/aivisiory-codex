<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Operations/StreamSnapshot.php';
use AIVisiory\Operations\StreamSnapshot as S;
if(!function_exists('sodium_crypto_secretstream_xchacha20poly1305_init_push'))exit(77);
$dir=sys_get_temp_dir().'/stream-codec-'.bin2hex(random_bytes(8));mkdir($dir,0700);$key=random_bytes(32);$n=0;
function ss(bool $ok,string $label):void{global $n;$n++;if(!$ok)throw new RuntimeException($label);}
function ssArchive(array $records,string $key,array $tags=[]):string{
 [$state,$header]=sodium_crypto_secretstream_xchacha20poly1305_init_push($key);$blob="AIVSS1\0".$header;
 foreach($records as $i=>$record){$tag=$tags[$i]??($i===count($records)-1?SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL:SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);$c=sodium_crypto_secretstream_xchacha20poly1305_push($state,json_encode($record,JSON_THROW_ON_ERROR),"AIVSS1\0",$tag);$blob.=pack('N',strlen($c)).$c;}return $blob;
}
function ssReject(string $path,string $key,string $label):void{try{S::verify($path,$key);throw new LogicException('accepted '.$label);}catch(DomainException|InvalidArgumentException|JsonException $e){ss(true,$label);}}
try{
 $manifest=['kind'=>'manifest','format'=>'aivisiory-stream-v1','created_at'=>'2026-11-06T00:00:00Z','tables'=>['probe'=>['ddl'=>'CREATE TABLE `probe` (`id` int NOT NULL) ENGINE=InnoDB','columns'=>['id'],'generated'=>[]]]];
 $row=['kind'=>'row','table'=>'probe','values'=>['id'=>'MQ==']];
 // Expected multiset sum computed independently with Python int/SHA-256, not the production accumulator.
 $records=[$manifest,$row,$row,['kind'=>'table_end','table'=>'probe','rows'=>2,'digest'=>'626c4edaa8cc43960e895223206b1ff3564abcd10f7bf7e59f68fcd436e24a6c'],['kind'=>'end','tables'=>1,'rows'=>2]];
 $path=$dir.'/valid.aivs';$good=ssArchive($records,$key);file_put_contents($path,$good);$r=S::verify($path,$key);ss($r['tables']===1&&$r['rows']===2&&$r['authenticated'],'valid duplicated rows are counted');ss($r['table_digests']['probe']['digest']!==str_repeat('0',64),'duplicates do not cancel like XOR');
 ssReject($path,random_bytes(32),'wrong key');
 $bad=$good;$bad[strlen($bad)-3]=chr(ord($bad[strlen($bad)-3])^1);file_put_contents($dir.'/tampered.aivs',$bad);ssReject($dir.'/tampered.aivs',$key,'tampered ciphertext');
 foreach([0,6,30,strlen($good)-1] as $length){file_put_contents($dir.'/short.aivs',substr($good,0,$length));ssReject($dir.'/short.aivs',$key,'truncated stream');}
 file_put_contents($dir.'/tail.aivs',$good.'x');ssReject($dir.'/tail.aivs',$key,'trailing bytes');
 $frames=[];for($at=31;$at<strlen($good);){$length=unpack('N',substr($good,$at,4))[1];$frames[]=substr($good,$at,4+$length);$at+=4+$length;}foreach([[0,2,1,3,4],[0,1,3,4],[0,1,1,2,3,4]] as $order){$changed=substr($good,0,31);foreach($order as $index)$changed.=$frames[$index];file_put_contents($dir.'/reordered.aivs',$changed);ssReject($dir.'/reordered.aivs',$key,'encrypted frame reorder/drop/replay');}
 $bad=substr_replace($good,pack('N',0xffffffff),31,4);file_put_contents($dir.'/oversized.aivs',$bad);ssReject($dir.'/oversized.aivs',$key,'frame length guard before allocation');
 $cases=[];$v=$records;$v[1]['values']=['other'=>'MQ=='];$cases[]=$v;$v=$records;$v[1]['values']['id']='MQ';$cases[]=$v;$v=$records;$v[3]['rows']=1;$cases[]=$v;$v=$records;$v[3]['digest']=str_repeat('0',64);$cases[]=$v;$v=$records;$v[4]['rows']=1;$cases[]=$v;$v=$records;$v[0]['tables']['probe']['generated']=['missing'];$cases[]=$v;$v=$records;$v[0]['tables']['probe']['ddl']='CREATE TABLE `probe` (`id` int, FOREIGN KEY (`id`) REFERENCES `other`.`live` (`id`)) ENGINE=InnoDB';$cases[]=$v;$v=$records;$v[1]['table']='unknown';$cases[]=$v;
 foreach($cases as $i=>$case){file_put_contents($dir.'/invalid.aivs',ssArchive($case,$key));ssReject($dir.'/invalid.aivs',$key,'authenticated invalid schema/row/footer '.$i);}
 file_put_contents($dir.'/early.aivs',ssArchive($records,$key,[1=>SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL]));ssReject($dir.'/early.aivs',$key,'early final marker');
 file_put_contents($dir.'/missing-final.aivs',ssArchive($records,$key,[4=>SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE]));ssReject($dir.'/missing-final.aivs',$key,'missing final marker');
 symlink($path,$dir.'/link.aivs');ssReject($dir.'/link.aivs',$key,'symlink archive');unlink($dir.'/link.aivs');
 $previous=getenv('AIVISIORY_BACKUP_KEY');putenv('AIVISIORY_BACKUP_KEY='.base64_encode($key));try{$cli=proc_open(['php','-d','zend.exception_ignore_args=1','scripts/stream_backup.php','verify',$path],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__));$output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($cli);ss($exit===0&&(json_decode($output,true)['authenticated']??false)===true&&$error==='','CLI verify without DB or plaintext output');}finally{if($previous===false)putenv('AIVISIORY_BACKUP_KEY');else putenv('AIVISIORY_BACKUP_KEY='.$previous);}
 ss(file_get_contents($path)===$good,'verification never modifies archive');echo json_encode(['status'=>'PASS','assertions'=>$n])."\n";
}finally{foreach(glob($dir.'/*') as $path)unlink($path);rmdir($dir);}
