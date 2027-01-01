<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{MonitoringStore,MonitoringView,Store};
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/MonitoringStore.php';
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
function verifyMonitorList(bool $ok,string $message):void{
    if(!$ok)throw new RuntimeException($message);
}
$f=new LargeDatasetFixture();
try{
    $db=$f->db;
    [$tenant,$owner,$peer,$project]=[$f->tenant,$f->user,$f->other,$f->projects[0]];
    $page=fn(string $kind,array $opts=[],int $n=1)=>MonitoringStore::page($db,$tenant,$owner,$project,$kind,$n,$opts);
    $save=fn(array $data)=>Store::save($db,$tenant,$owner,$project,'monitoring',$data,bin2hex(random_bytes(16)));
    $add=function(int $i)use($save,$f):void{
        // Build a two-day fixture within the normal 60 runs per ten minutes.
        if($i===22)$f->db->prepare("UPDATE service_runs SET created_at=UTC_TIMESTAMP()-INTERVAL 1 DAY WHERE tenant_id=?")->execute([$f->tenant]);
        $data=['rules'=>[['metric'=>'clicks','id'=>'weekly_'.$i,'operator'=>'lt','threshold'=>$i+2]]];
        $save($data+['observed_at'=>sprintf('2026-11-03T05:09:%02dZ',$i),'readings'=>['clicks'=>$i]]);
        if($i===42)$data['rules'][]=['id'=>'more','metric'=>'impressions','operator'=>'gt','threshold'=>5000];
        $save($data+['schedule'=>['rule_key'=>'weekly_'.$i,'source_service'=>'gsc','enabled'=>$i!==21,'interval_seconds'=>60+$i]]);
    };
    for($i=0;$i<43;$i++)$add($i);
    foreach(['rules','alerts'] as $kind){
        verifyMonitorList($page($kind,['q'=>'weekly_41'])['total']===1,'missing late item');
        foreach(['%','\\','weekly%','weekly__'] as $q)
            verifyMonitorList(!$page($kind,['q'=>$q])['total'],'nonliteral filter');
        foreach(['uk'=>'Кліки','ru'=>'Клики','en'=>'Clicks'] as $lang=>$q)
            verifyMonitorList($page($kind,compact('q','lang'))['total']===43,'search language '.$lang);
        foreach(MonitoringView::sorts($kind) as $sort=>$_){
            foreach(['desc','asc'] as $dir){
                $all=[];
                for($n=1;$n<=3;$n++){
                    $data=$page($kind,compact('sort','dir'),$n);
                    verifyMonitorList(count($data['items'])===($n===3?3:20),$kind.' '.$sort.' batch');
                    array_push($all,...$data['items']);
                }
                verifyMonitorList(count(array_unique(array_column($all,'id')))===43,'duplicate '.$sort);
                $field=match($sort){
                    'threshold'=>fn($v)=>($v['rules'][0]??$v['evidence'])['threshold'],
                    'value'=>fn($v)=>$v['evidence']['value'],
                    'interval'=>fn($v)=>$v['interval_seconds'],
                    'observed'=>fn($v)=>$v['evidence']['observed_at'],
                    'id'=>fn($v)=>$v['id'],
                    default=>null,
                };
                if($field){
                    $values=array_map($field,$all);
                    $sorted=$values;
                    $dir==='asc'?sort($sorted):rsort($sorted);
                    verifyMonitorList($values===$sorted,'order '.$sort);
                }
            }
        }
        foreach([['sort'=>'invalid'],['dir'=>'sideways'],['q'=>[]],['snapshot'=>'0'],['q'=>str_repeat('ё',101)]] as $bad){
            try{$page($kind,$bad);throw new RuntimeException('invalid query accepted');}
            catch(InvalidArgumentException){}
        }
        $initial[$kind]=$page($kind);
    }
    verifyMonitorList($page('rules',['q'=>'Приостановлено','lang'=>'ru'])['total']===1,'status label');
    verifyMonitorList($page('rules',['q'=>'Покази','lang'=>'uk'])['total']===1,'second condition missed');
    verifyMonitorList(!$page('alerts',['q'=>'Покази','lang'=>'uk'])['total'],'wrong field');
    verifyMonitorList($page('alerts',['q'=>'2026-11-03 05:09:40'])['total']===1,'date format');
    $add(43);
    foreach($initial as $kind=>$first){
        $opts=['snapshot'=>$first['snapshot']];
        $ids=array_merge(...array_map(fn($r)=>array_column($r['items'],'id'),[$first,$page($kind,$opts,2),$page($kind,$opts,3)]));
        verifyMonitorList(count(array_unique($ids))===43&&count($ids)===43&&$page($kind)['total']===44,'snapshot drift');
        verifyMonitorList(!MonitoringStore::page($db,$tenant,$owner,$f->projects[1],$kind,1,$opts)['total'],'cross project');
        $shared=MonitoringStore::page($db,$tenant,$peer,$project,$kind,1,['q'=>'weekly_42']);
        verifyMonitorList($kind==='rules'?!$shared['total']:($shared['total']===1&&!$shared['items'][0]['can_open']),'owner access');
    }
    echo "PASS 2 MySQL monitoring lists, 19 sorts both directions, 43 + insert, dates, multi-condition search, shared alerts and private reports\n";
}finally{
    if($db->inTransaction())$db->rollBack();
    foreach(['service_alerts','service_monitor_rules','service_runs'] as $table)
        $db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$tenant]);
    $f->cleanup();
}
