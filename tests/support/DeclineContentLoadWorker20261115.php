<?php
declare(strict_types=1);
require_once __DIR__.'/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$s=json_decode(file_get_contents('/tmp/aivisiory-content-race-private-20261115.json'),true,32,JSON_THROW_ON_ERROR);
$origin=$argv[1]??'';if(!in_array($origin,['USER_SUPPLIED_DATA','USER_IMPORTED'],true))throw new InvalidArgumentException('ORIGIN');
$db=AIVisiory\Infrastructure\Db::connect();$n=0;$times=[];$bytes=[];$ids=[];
function declineLoadCheck(bool $ok,string $message):void{global $n;if(!$ok)throw new RuntimeException($message);$n++;}
$history=[];$date=new DateTimeImmutable('2024-01-01',new DateTimeZone('UTC'));$value=9007199254740991;
for($i=0;$i<365;$i++){$history[]=['date'=>$date->modify('+'.$i.' days')->format('Y-m-d'),'value'=>$value];$value=$value>0?floor($value/2):9007199254740991;}
$input=['history'=>$history,'content_context'=>['page_url'=>'https://example.com/'.str_repeat('a',2028),'metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED']];if($origin==='USER_IMPORTED')$input['_input_origin']=$origin;
foreach(['en','ru','uk','ua'] as $lang)for($iteration=0;$iteration<2;$iteration++){
 $key=bin2hex(random_bytes(16));$start=hrtime(true);$saved=Store::save($db,$s['tenant'],$s['user'],$s['projects'][0],'decline_detection',$input,$key,$lang);$times[]=(hrtime(true)-$start)/1e6;$ids[]=$saved['report_id'];
 $r=Store::get($db,$s['tenant'],$s['user'],$s['projects'][0],$saved['report_id']);$report=$r['result'];
 declineLoadCheck($saved['replayed']===false&&$r['source']===$origin,'new save/source');declineLoadCheck($report['metrics']['points_checked']===365&&$report['metrics']['alerts']===358&&count($report['recommendations'])===358,'all observations/advice retained');
 declineLoadCheck(array_column($report['detail']['alerts'],'date')===array_values(array_map(static fn($i)=>$history[$i]['date'],array_filter(range(1,364),static fn($i)=>$history[$i-1]['value']>0&&$history[$i]['value']<=$history[$i-1]['value']*.8))),'chronological evidence');declineLoadCheck($report['detail']['data_quality']['independently_verified']===false,'unverified origin');
 $q=$db->prepare('SELECT OCTET_LENGTH(report_json) FROM service_runs WHERE id=?');$q->execute([$saved['report_id']]);$size=(int)$q->fetchColumn();$bytes[]=$size;declineLoadCheck($size>524288&&$size<=6291456,'record byte budget');
 $replay=Store::save($db,$s['tenant'],$s['user'],$s['projects'][0],'decline_detection',$input,$key,$lang);declineLoadCheck($replay['replayed']===true&&$replay['report_id']===$saved['report_id'],'retry deduplicated');declineLoadCheck(Store::get($db,$s['tenant'],$s['user'],$s['projects'][0],$saved['report_id'])===$r,'persisted result immutable');
 $bad=$input;$bad['history'][]=['date'=>'2024-12-31','value'=>0];
 try{Store::save($db,$s['tenant'],$s['user'],$s['projects'][0],'decline_detection',$bad,bin2hex(random_bytes(16)),$lang);throw new LogicException('366 points saved');}catch(InvalidArgumentException $e){declineLoadCheck($e->getMessage()==='INVALID_HISTORY'&&!$db->inTransaction(),'over-limit request rejected/transaction closed');}
 unset($r,$report);
}
echo json_encode(['status'=>'PASS','checks'=>$n,'origin'=>$origin,'saved_ids'=>$ids,'save_ms'=>$times,'report_bytes'=>$bytes,'php_peak_bytes'=>memory_get_peak_usage(true),'php_memory_limit'=>ini_get('memory_limit')]).PHP_EOL;
