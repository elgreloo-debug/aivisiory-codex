<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Store,ReportDetailGrid,CompactServiceResponse};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/CompactServiceResponse.php';
$verify=static function(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);};
$f=new LargeDatasetFixture();
$db=$f->db;
[$project,$other]=$f->projects;
try{
    $items=[];
    for($i=0;$i<500;$i++)$items[]=['code'=>$i===499?'LAST_FINDING':($i%2?'NOINDEX_META':'MISSING_TITLE'),
        'severity'=>['medium','critical','high','low'][$i%4]];
    $key=bin2hex(random_bytes(16));
    $write=static fn($entries,$token)=>Store::save($db,$f->tenant,$f->user,$project,'action_plan',['findings'=>$entries],$token,'en');
    $id=$write($items,$key)['report_id'];
    $load=static fn()=>Store::get($db,$f->tenant,$f->user,$project,$id);
    $result=$load();
    $verify(ReportDetailGrid::eligible($result),'native saved plan');
    $verify($write($items,$key)['replayed']&&$write($items,bin2hex(random_bytes(16)))['report_id']!==$id,'retry and rerun');
    $verify(CompactServiceResponse::prepare($result,'compact')['detail_grid']['count']===500,'MySQL compact');
    $show=static fn($params,$lang='ru')=>ReportDetailGrid::render($db,$f->tenant,$f->user,$project,$id,$lang,
        ['detail_fragment'=>'1']+$params);
    $ids=static function($html){
        preg_match_all('/data-source-index="(\d+)"/',$html,$m);
        return array_map('intval',$m[1]);
    };
    $all=[];
    for($page=1;$page<=25;$page++){
        $html=$show(['detail_page'=>$page]);
        $visible=$ids($html);
        $verify(count($visible)===20,'20 actions and advice per page '.$page);
        array_push($all,...$visible);
        if($page===1)$verify(!str_contains($html,'LAST_FINDING'),'later item not sent');
    }
    $index=array_column($result['result']['detail']['actions'],'source_index');
    $verify($all===$index&&count(array_unique($all))===500,'no lost or duplicate actions');
    foreach(['finding_code','priority','severity','source_index'] as $column)foreach(['asc','desc'] as $dir){
        $order=$index;
        $value=static fn($i)=>match($column){
            'finding_code'=>match($items[$i]['code']){'MISSING_TITLE'=>'missing title','NOINDEX_META'=>'noindex',default=>'last_finding'},'source_index'=>$i,
            default=>array_search($items[$i]['severity'],['critical','high','medium','low'],true)
        };
        usort($order,static fn($a,$b)=>($dir==='asc'?1:-1)*($value($a)<=>$value($b)));
        $verify($ids($show(['detail_sort'=>$column,'detail_dir'=>$dir],'en'))===array_slice($order,0,20),$column.' '.$dir);
    }
    foreach(['ru'=>'Низкая','uk'=>'Низька','en'=>'Low'] as $lang=>$term){
        $verify($ids($show(['detail_q'=>$term],$lang))===array_slice($index,375,20),'locale '.$lang);
        $verify($ids($show(['detail_q'=>'500'],$lang))===[499]&&$ids($show(['detail_q'=>'last_finding'],$lang))===[499],'last item');
    }
    foreach([[$f->other,$project],[$f->user,$other]] as [$u,$p]){
        try{ReportDetailGrid::render($db,$f->tenant,$u,$p,$id,'ru',[]);throw new LogicException('foreign plan');}
        catch(RuntimeException $e){$verify($e->getMessage()==='LOCAL_REPORT_NOT_FOUND','isolation');}
    }
    try{$write([...$items,$items[0]],bin2hex(random_bytes(16)));throw new LogicException('501 accepted');}
    catch(InvalidArgumentException $e){$verify($e->getMessage()==='INVALID_FINDINGS','501 rejected');}
    $verify($load()===$result,'original unchanged');
    echo "PASS MySQL action plan 500 entries, 25 windows, 8 orders, 3 locales, original JSON, isolation, replay, rerun, 501 rejected\n";
}finally{
    $db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);
    $f->cleanup();
}
