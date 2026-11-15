<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$seconds=$argv[1]??'';$index=$argv[2]??'';
if(!ctype_digit($seconds)||!ctype_digit($index)||(int)$seconds<2||(int)$seconds>300||(int)$index>3)throw new InvalidArgumentException('INVALID_SOAK_OPTIONS');
$s=json_decode(file_get_contents('/tmp/aivisiory-content-race-private-20261115.json'),true,32,JSON_THROW_ON_ERROR);$db=AIVisiory\Infrastructure\Db::connect();$project=$s['projects'][0];$start=hrtime(true);$cycles=0;$checks=0;$times=[];$samples=[];$warmRss=null;$maxRss=0;$bytes=0;
function soakCheck(bool $ok,string $reason):void{global $checks;if(!$ok)throw new RuntimeException($reason);$checks++;}
function rssBytes():int{$text=file_get_contents('/proc/self/status');if(!preg_match('/^VmRSS:\s+(\d+) kB$/m',$text,$m))throw new RuntimeException('RSS_UNAVAILABLE');return (int)$m[1]*1024;}
$input=['history'=>[['date'=>'2026-03-27','value'=>100],['date'=>'2026-03-28','value'=>100],['date'=>'2026-03-29','value'=>50],['date'=>'2026-03-30','value'=>50]],'content_context'=>['page_url'=>'https://example.com/soak','metric'=>'clicks','unit'=>'count','timezone'=>'Europe/Kyiv','period'=>'day','complete'=>true,'source'=>'USER_DECLARED']];
try{
 while((hrtime(true)-$start)/1e9<(int)$seconds){
  $tick=hrtime(true);$data=$input;$origin=$cycles%2?'USER_IMPORTED':'USER_SUPPLIED_DATA';if($origin==='USER_IMPORTED')$data['_input_origin']=$origin;$lang=['en','ru','uk','ua'][($cycles+(int)$index)%4];$key=bin2hex(random_bytes(16));
  $saved=Store::save($db,$s['tenant'],$s['user'],$project,'decline_detection',$data,$key,$lang);$r=Store::get($db,$s['tenant'],$s['user'],$project,$saved['report_id']);
  soakCheck(!$saved['replayed']&&$r['source']===$origin,'NEW_SAVE_ORIGIN');soakCheck($r['result']['metrics']['points_checked']===4&&$r['result']['metrics']['alerts']===1&&count($r['result']['recommendations'])===1,'INDEPENDENT_RESULT');
  soakCheck($r['result']['detail']['alerts'][0]['date']==='2026-03-29'&&$r['result']['detail']['alerts'][0]['change_percent']==-50,'DST_EVIDENCE');
  $again=Store::save($db,$s['tenant'],$s['user'],$project,'decline_detection',$data,$key,$lang);soakCheck($again['replayed']&&$again['report_id']===$saved['report_id'],'REPLAY');soakCheck(Store::get($db,$s['tenant'],$s['user'],$project,$saved['report_id'])===$r,'IMMUTABLE');
  $bad=$data;$bad['history'][1]['value']=-1;
  try{Store::save($db,$s['tenant'],$s['user'],$project,'decline_detection',$bad,bin2hex(random_bytes(16)),$lang);throw new LogicException('INVALID_SAVED');}catch(InvalidArgumentException $e){soakCheck($e->getMessage()==='INVALID_NUMERIC_METRIC'&&!$db->inTransaction(),'ROLLBACK');}
  $bytes+=strlen(json_encode($r['result'],JSON_THROW_ON_ERROR));$q=$db->prepare('DELETE FROM service_runs WHERE id=? AND tenant_id=? AND project_id=?');$q->execute([$saved['report_id'],$s['tenant'],$project]);soakCheck($q->rowCount()===1,'OWN_ROW_CLEANED');
  $times[]=(hrtime(true)-$tick)/1e6;unset($r,$again,$saved);$rss=rssBytes();$maxRss=max($maxRss,$rss);$cycles++;
  if($cycles===10)$warmRss=$rss;if($cycles===1||$cycles%30===0)$samples[]=['cycle'=>$cycles,'rss_bytes'=>$rss,'php_bytes'=>memory_get_usage(true)];
  usleep(max(0,1000000-(int)((hrtime(true)-$tick)/1000)));
 }
 $rss=rssBytes();soakCheck($warmRss===null||$rss<=$warmRss+16777216,'RSS_GROWTH');soakCheck(memory_get_peak_usage(true)<=134217728,'PHP_MEMORY_BOUND');sort($times);
 echo json_encode(['status'=>'PASS','worker'=>(int)$index,'seconds'=>(hrtime(true)-$start)/1e9,'cycles'=>$cycles,'checks'=>$checks,'report_bytes_written'=>$bytes,'cycle_ms'=>['p95'=>$times[(int)floor(.95*(count($times)-1))],'max'=>max($times)],'warm_rss_bytes'=>$warmRss,'final_rss_bytes'=>$rss,'max_sampled_rss_bytes'=>$maxRss,'php_peak_bytes'=>memory_get_peak_usage(true),'samples'=>$samples]).PHP_EOL;
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();fwrite(STDERR,'SOAK_WORKER_FAILED: '.get_class($e).PHP_EOL);exit(1);}
