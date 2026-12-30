<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||
 !preg_match('/^mysql:host=(?:mysql|127\.0\.0\.1);port=\d+;dbname=aivisiory_integration_test;charset=utf8mb4$/D',(string)getenv('AIVISIORY_DSN')))exit(77);

$url='https://large.example/resources';
if(($argv[1]??'')==='writer'){
 [$tenant,$user,$project,$uid,$key]=json_decode(fgets(STDIN),true,16,JSON_THROW_ON_ERROR);
 $db=new PDO(getenv('AIVISIORY_DSN'),getenv('AIVISIORY_DB_USER')?:'',getenv('AIVISIORY_DB_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
 $block='<article><h2>Section</h2><p>Text <strong>important</strong></p></article>';
 $input=['url'=>$url,'html'=>'<html><head><title>Resources</title></head><body><h1>Title</h1></body></html>'];
 $remaining=1048576-strlen(json_encode($input,JSON_THROW_ON_ERROR));
 $bytes=strlen(json_encode($block,JSON_THROW_ON_ERROR))-2;
 $profile=$argv[2]??'';
 $n=match($profile){'dense'=>intdiv($remaining,$bytes),'over'=>2000,default=>1999};
 $input['html']=str_replace('</body>',str_repeat($block,$n).str_repeat(' ',$remaining-$n*$bytes).'</body>',$input['html']);
 if(strlen(json_encode($input,JSON_THROW_ON_ERROR))!==1048576)throw new LogicException('SIZE');
 if($profile==='oom'){
  // A fixed 8 MiB process limit can kill fixture construction or let the entire
  // write complete, depending on OPcache. Constrain only the actual save.
  $cap=memory_get_usage(true)+2*1024*1024;
  if(ini_set('memory_limit',(string)$cap)===false)throw new LogicException('LIMIT');
  $pressure=[];
  while(memory_get_usage(false)<$cap-512*1024)$pressure[]=str_repeat('x',16384);
 }
 echo "READY\n";fflush(STDOUT);
 $start=hrtime(true);
 try{
  $r=Store::save($db,$tenant,$user,$project,'page_seo',$input,$key,'en',$uid);
 }catch(InvalidArgumentException $e){
  $expected=match($profile){'dense'=>'HTML_COMPLEXITY_LIMIT','over'=>'CONTENT_LIMIT_EXCEEDED',default=>null};
  if($e->getMessage()!==$expected||$db->inTransaction())throw $e;
  echo "COMPLEXITY_REJECTED\n";exit;
 }
 echo json_encode(['articles'=>$n,'ms'=>round((hrtime(true)-$start)/1e6,2),
  'php_peak'=>memory_get_peak_usage(true),'rss_kib'=>getrusage()['ru_maxrss'],
  'id'=>$r['report_id'],'replayed'=>$r['replayed']],JSON_THROW_ON_ERROR)."\n";
 exit;
}
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];
try{
 $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$f->tenant,$p,$url,hash('sha256',$url,true)]);
 $payload=json_encode([$f->tenant,$f->user,$p,(int)$db->lastInsertId(),bin2hex(random_bytes(16))],JSON_THROW_ON_ERROR);
 $count=static fn()=>(int)$db->query('SELECT COUNT(*) FROM service_runs WHERE project_id='.$p)->fetchColumn();
 $results=[];
 foreach([-2=>'64M',-1=>'64M',0=>'64M',1=>'64M',2=>'64M'] as $i=>$limit){
  $err=tmpfile();
  $proc=proc_open(['timeout','18',getenv('PHP_BIN')?:PHP_BINARY,'-d','display_errors=stderr','-d','memory_limit='.$limit,__FILE__,'writer',match($i){-2=>'dense',-1=>'over',0=>'oom',default=>'normal'}],[['pipe','r'],['pipe','w'],$err],$pipes);
  if(!is_resource($proc))throw new RuntimeException('START');
  fwrite($pipes[0],$payload."\n");fclose($pipes[0]);
  $ready=fgets($pipes[1]);$out=stream_get_contents($pipes[1]);fclose($pipes[1]);
  $exit=proc_close($proc);rewind($err);$log=stream_get_contents($err);fclose($err);
  if($ready!=="READY\n")throw new LogicException('PREPARATION '.$log);
  if($i<0){
   if($exit!==0||$out!=="COMPLEXITY_REJECTED\n"||$log!==''||$count()!==0)throw new LogicException("DENSE $exit $out $log");
   continue;
  }
  if($i===0){
   if($exit!==255||!str_contains($log,'Allowed memory size')||str_contains($log,__FILE__.' on line')||$count()!==0)throw new LogicException("LOSS $exit $out $log");
   continue;
  }
  if($exit!==0||$log!==''||$count()!==1)throw new LogicException("RETRY $exit $log");
  $r=json_decode($out,true,16,JSON_THROW_ON_ERROR);
  if($r['replayed']!==($i===2)||($i===2&&$r['id']!==$results[0]['id']))throw new LogicException('REPLAY');
  Store::get($db,$f->tenant,$f->user,$p,$r['id']);
  $results[]=$r;
 }
 echo json_encode(['status'=>'PASS','reports_after_complexity_limit'=>0,'reports_after_2001_headings'=>0,'reports_after_oom'=>0,'reports_after_retry'=>1,'runs'=>$results],JSON_THROW_ON_ERROR)."\n";
}finally{
 foreach(['service_runs','project_urls'] as $table)$db->prepare("DELETE FROM $table WHERE project_id=?")->execute([$p]);
 $f->cleanup();
}
