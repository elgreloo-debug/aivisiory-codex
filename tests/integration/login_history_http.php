<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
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
    verifyHistory(substr_count($html,'<th scope="col"')===4 && substr_count($html,'data-grid-sort=')===4 &&
        str_contains($html,'<caption>'.$title.'</caption>')&&str_contains($html,'aria-sort="descending"'),'headers');
    verifyHistory(substr_count($html,'<td>'.$method.'</td>')===50 && !str_contains($html,'Google'),'tenant isolation');
    verifyHistory(str_contains(readHistory("$base/account/admin?lang=$lang",$cookie)[1],'/admin-logins?lang='.$locale),'account link');
 }
 foreach([2=>50,3=>1] as $number=>$count){
    verifyHistory(str_contains($html,'data-grid-more')&&str_contains($html,'login_page='.$number),'next page');
    [$status,$html]=readHistory($url.'en&login_page='.$number,$cookie);
    verifyHistory($status===200&&substr_count($html,'<td>Password</td>')===$count,'page size');
 }
 verifyHistory(!str_contains($html,'data-grid-more')&&str_contains($html,'Registration'),'oldest row');
 $cursor=$f->db->prepare('SELECT id FROM login_events WHERE tenant_id=? ORDER BY id LIMIT 1 OFFSET 50');
 $cursor->execute([$f->tenant]);
 $before=$cursor->fetchColumn();
 foreach(['asc','desc'] as $direction){
    [$status,$html]=readHistory($url.'en&order='.$direction.'&before='.$before,$cookie);
    verifyHistory($status===200&&substr_count($html,'<td>Password</td>')===50&&
        str_contains($html,'Registration')===($direction==='desc'),'old ID cursor '.$direction);
 }
 foreach(['email','method','event','date'] as $column){
    foreach(['asc','desc'] as $direction){
        [$code,$body]=readHistory($url.'en&login_fragment=1&login_sort='.$column.'&login_dir='.$direction.'&login_page=2',$cookie);
        verifyHistory($code===200&&str_starts_with($body,'<div data-grid-result="login_" data-offset="50" data-total="101"')&&
            substr_count($body,'data-row-id=')===50&&str_contains($body,'data-sort="'.$column.'" data-dir="'.$direction.'"')&&
            !str_contains($body,'<script')&&!str_contains($body,'Google'),'isolated sorted fragment '.$column.' '.$direction);
    }
 }
 foreach(['login_q[]=x','login_sort=unknown','login_dir=bad','login_fragment=1&login_blocks=2','login_page=0'] as $bad){
    verifyHistory(readHistory($url.'en&'.$bad,$cookie)[0]===400,'invalid live request');
 }
 foreach(['ru'=>'Регистрация','ua'=>'Реєстрація','en'=>'Registration'] as $locale=>$label){
    $html=readHistory($url.$locale.'&login_fragment=1&login_q='.rawurlencode($label),$cookie)[1];
    verifyHistory(substr_count($html,'data-row-id=')===1&&str_contains($html,'<td>'.$label.'</td>'),'localized event '.$locale);
 }
 verifyHistory(!str_contains(readHistory($url.'en&login_q='.rawurlencode('%_'),$cookie)[1],'data-row-id='),'literal wildcards');
 verifyHistory(readHistory($url.'en&q='.str_repeat('a',200),$cookie)[0]===200,'long legacy search');
 verifyHistory(readHistory($url.'en&login_fragment=1','')[0]===403,'guest fragment denied');
 foreach(['0','-1','18446744073709551616','1.2'] as $bad) verifyHistory(readHistory($url.'en&before='.$bad,$cookie)[0]===400,'invalid cursor');
 verifyHistory(str_contains(readHistory($url.'en&order=asc',$cookie)[1],'Registration'),'oldest first');
 verifyHistory(substr_count(readHistory($url.'en&q=registered',$cookie)[1],'<td>Password</td>')===1,'event search');
 verifyHistory(str_contains(readHistory($url.'en&q=google',$cookie)[1],'No matches. Try another search.'),'tenant scoped search');
 verifyHistory(readHistory($url.'en&q[]=x',$cookie)[0]===400,'invalid search');
 verifyHistory(readHistory($url.'en&order=bad',$cookie)[0]===400,'invalid order');
 if(($argv[1]??'')==='--100k'){
  $f->db->beginTransaction();
  try{
   $prefix="INSERT INTO login_events(tenant_id,user_id,method,event_type) VALUES ";
   $value="($f->tenant,$f->user,'password','login')";
   for($left=100000-101;$left>0;$left-=1000)$f->db->exec($prefix.implode(',',array_fill(0,min(1000,$left),$value)));
   $f->db->commit();
  }catch(Throwable $e){$f->db->rollBack();throw $e;}
  $stmt=$f->db->prepare('SELECT id FROM login_events WHERE tenant_id=? ORDER BY id LIMIT 1 OFFSET 50');
  $stmt->execute([$f->tenant]);
  $end=$stmt->fetchColumn();
  $html=readHistory($url.'en&before='.$end,$cookie)[1];
  verifyHistory(substr_count($html,'<td>Password</td>')===50 && str_contains($html,'Registration')&&!str_contains($html,'data-grid-more'),'100k last page');
  verifyHistory(substr_count(readHistory($url.'en&q=registered',$cookie)[1],'<td>Password</td>')===1,'100k oldest by search');
  verifyHistory(str_contains(readHistory($url.'en&order=asc',$cookie)[1],'Registration'),'100k reverse');
 }
 $f->db->prepare("UPDATE tenant_memberships SET role='member' WHERE tenant_id=? AND user_id=?")->execute([$f->tenant,$f->user]);
 verifyHistory(readHistory($url.'en',$cookie)[0]===403,'revoked admin denied');
 verifyHistory(readHistory($url.'en&login_fragment=1',$cookie)[0]===403,'revoked admin fragment denied');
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
