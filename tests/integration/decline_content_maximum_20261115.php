<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Store,Executor};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$db=$f->db;$n=0;$sizes=[];
function dmCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
try{
 $history=[];$date=new DateTimeImmutable('2024-01-01',new DateTimeZone('UTC'));$v=9007199254740991;
 for($i=0;$i<365;$i++){$history[]=['date'=>$date->modify('+'.$i.' days')->format('Y-m-d'),'value'=>$v];$v=$v>0?floor($v/2):9007199254740991;}
 $data=['history'=>$history,'content_context'=>['page_url'=>'https://example.com/'.str_repeat('a',2028),'metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED']];$q=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=?');
 foreach(['en','ru','uk','ua'] as $lang){
  $key=bin2hex(random_bytes(16));$saved=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$data,$key,$lang);$id=$saved['report_id'];$r=Store::get($db,$f->tenant,$f->user,$f->projects[0],$id);$report=$r['result'];
  dmCheck(($report['metrics']['points_checked']??null)===365&&($report['metrics']['alerts']??null)===358&&count($report['metrics'])===2,'all 364 half-value transitions retained '.$lang);
  dmCheck(count($report['recommendations'])===358&&count($report['checks'])===358,'all recommendations and checks retained '.$lang);
  dmCheck($report['detail']['alerts'][0]['date']==='2024-01-02'&&$report['detail']['alerts'][357]['date']==='2024-12-30','first and last alert retained '.$lang);
  $query=$db->prepare('SELECT OCTET_LENGTH(report_json) FROM service_runs WHERE id=?');$query->execute([$id]);$bytes=(int)$query->fetchColumn();$sizes[$lang]=$bytes;dmCheck($bytes>524288&&$bytes<=6291456,'bounded full report persisted '.$lang);
  dmCheck(Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$data,$key,$lang)['replayed']===true,'maximum report replay '.$lang);dmCheck(Store::get($db,$f->tenant,$f->user,$f->projects[0],$id)===$r,'maximum report immutable '.$lang);
  $pdf=\AIVisiory\ServiceWorkbench\Pdf::render($r,$lang);dmCheck(str_starts_with($pdf,'%PDF-'),'maximum PDF '.$lang);
  foreach([[$f->other,$f->projects[0]],[$f->user,$f->projects[1]]] as [$user,$project])try{Store::get($db,$f->tenant,$user,$project,$id);throw new LogicException('foreign report accepted');}catch(RuntimeException $e){dmCheck($e->getMessage()==='LOCAL_REPORT_NOT_FOUND','large report isolation '.$lang);}
  $q->execute([$f->tenant]);$count=(int)$q->fetchColumn();$bad=$data;$bad['history'][]=['date'=>'2024-12-31','value'=>0.0];
  try{Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$bad,bin2hex(random_bytes(16)),$lang);throw new LogicException('366 rows accepted');}catch(InvalidArgumentException $e){dmCheck($e->getMessage()==='INVALID_HISTORY','366 rejected '.$lang);}$q->execute([$f->tenant]);dmCheck((int)$q->fetchColumn()===$count&&!$db->inTransaction(),'invalid maximum save atomic '.$lang);
 }
 // Use a service with the default storage limit as the oversized control.
 $rows=[];for($i=0;$i<300;$i++)$rows[]=['date'=>'2026-01-01','url'=>'https://example.org/'.str_repeat('a',300).$i,'query'=>'sample '.$i,'device'=>'mobile','country'=>'ua','clicks'=>1,'impressions'=>40,'position'=>2];$input=['start'=>'2026-01-01','end'=>'2026-01-01','rows'=>$rows];
 $r=Executor::run('gsc_queries',$input,$f->projects[0]);dmCheck(strlen(json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))>524288,'independent other-service oversized control');$q->execute([$f->tenant]);$count=(int)$q->fetchColumn();
 try{Store::save($db,$f->tenant,$f->user,$f->projects[0],'gsc_queries',$input,bin2hex(random_bytes(16)));throw new LogicException('other service limit raised');}catch(InvalidArgumentException $e){dmCheck($e->getMessage()==='REPORT_TOO_LARGE','other service budget unchanged');}$q->execute([$f->tenant]);dmCheck((int)$q->fetchColumn()===$count&&!$db->inTransaction(),'oversized other-service save atomic');
 echo json_encode(['status'=>'PASS','checks'=>$n,'report_bytes'=>$sizes,'peak_bytes'=>memory_get_peak_usage(true),'scope'=>'Actual disposable MySQL:365 integer points/358 alerts with2047byteURL fully saved andPDF EN/RU/UA,replay,ACL,366 rejected; other service512KiB unchanged']).PHP_EOL;
}finally{$db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);$f->cleanup();}
