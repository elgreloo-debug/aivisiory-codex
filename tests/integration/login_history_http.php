<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
use AIVisiory\Security\Security;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$dir=sys_get_temp_dir().'/login-history-'.bin2hex(random_bytes(8));mkdir($dir,0700);$process=null;$n=0;
function verifyHistory(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
function readHistory(string $url,string $cookie):array{
 $raw=file_get_contents($url,false,stream_context_create(['http'=>['ignore_errors'=>true,'timeout'=>10,'header'=>'Cookie: PHPSESSID='.$cookie."\r\nConnection: close"]]));$code=0;foreach($http_response_header??[] as $line)if(preg_match('~^HTTP/\S+ (\d+)~',$line,$m))$code=(int)$m[1];return [$code,$raw?:''];
}
try{
 ini_set('session.save_path',$dir);session_id('');session_start(Security::sessionOptions(false));$_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];$cookie=session_id();session_write_close();
 $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$errstr);if(!$socket)throw new RuntimeException('HTTP_TEST_PORT');$address=stream_socket_get_name($socket,false);fclose($socket);
  $process=proc_open(['php','-d','session.save_path='.$dir,'-d','zend.exception_ignore_args=1','-S',$address,'-t','public','scripts/dev_router.php'],[0=>['file','/dev/null','r'],1=>['file',$dir.'/server.log','w'],2=>['file',$dir.'/server.log','a']],$pipes,dirname(__DIR__,2));if(!is_resource($process))throw new RuntimeException('HTTP_TEST_SERVER');
  for($i=0;$i<50;$i++){if($probe=@stream_socket_client('tcp://'.$address,$errno,$errstr,.1)){fclose($probe);break;}usleep(100000);}
 $base="http://$address/aivisiory";
 $url="$base/admin-logins?lang=";
 verifyHistory(readHistory($url.'en','')[0]===403,'guest denied');
 verifyHistory(str_contains(readHistory($url.'en',$cookie)[1],'No events found.'),'empty');
 $other=new LargeDatasetFixture();
 $insert=$f->db->prepare('INSERT INTO login_events(tenant_id,user_id,method,event_type) VALUES(?,?,?,?)');
 for($i=0;$i<101;$i++) $insert->execute([$f->tenant,$f->user,'password',$i===0?'registered':'login']);
 $insert->execute([$other->tenant,$other->user,'google','linked']);
 foreach(['en'=>['Sign-in history','Password'],'ru'=>['История входов','Пароль'],'ua'=>['Історія входів','Пароль']] as $lang=>[$title,$method]){
    $locale=$lang==='ua'?'uk':$lang;
    [$code,$html]=readHistory($url.$lang,$cookie);
    verifyHistory($code===200 && str_contains($html,'lang="'.$locale.'"') && str_contains($html,$title),'locale '.$lang);
    verifyHistory(substr_count($html,'<th scope="col">')===4 && str_contains($html,'aria-labelledby="history"'),'headers');
    verifyHistory(substr_count($html,'<td>'.$method.'</td>')===50 && !str_contains($html,'Google'),'tenant isolation');
    verifyHistory(str_contains(readHistory("$base/account/admin?lang=$lang",$cookie)[1],'/admin-logins?lang='.$locale),'account link');
 }
 foreach([50,1] as $count){
    verifyHistory(preg_match('/&amp;before=(\d+)/',$html,$matches)===1,'older link');
    [$status,$html]=readHistory($url.'en&before='.$matches[1],$cookie);
    verifyHistory($status===200 && substr_count($html,'<td>Password</td>')===$count,'page size');
 }
 verifyHistory(!str_contains($html,'&amp;before=') && str_contains($html,'Registration'),'oldest row');
 foreach(['0','-1','18446744073709551616','1.2'] as $bad) verifyHistory(readHistory($url.'en&before='.$bad,$cookie)[0]===400,'invalid cursor');
 $f->db->prepare("UPDATE tenant_memberships SET role='member' WHERE tenant_id=? AND user_id=?")->execute([$f->tenant,$f->user]);
 verifyHistory(readHistory($url.'en',$cookie)[0]===403,'revoked admin denied');
}finally{
 if(is_resource($process)){proc_terminate($process);proc_close($process);}
 foreach([$other??null,$f] as $fixture)if($fixture){
    $fixture->db->prepare('DELETE FROM login_events WHERE tenant_id=?')->execute([$fixture->tenant]);
    $fixture->cleanup();
 }
 foreach(glob($dir.'/*') as $path)unlink($path);
 rmdir($dir);
}
echo "PASS $n login history checks\n";
