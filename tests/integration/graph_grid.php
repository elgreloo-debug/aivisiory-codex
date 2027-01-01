<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Store,ReportDetailGrid,CompactServiceResponse,View};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/CompactServiceResponse.php';
require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../../src/ServiceWorkbench/ServiceJourney.php';
$f=new LargeDatasetFixture();
$db=$f->db;
[$project,$other]=$f->projects;
$verify=static function(bool $pass,string $name):void{if(!$pass)throw new RuntimeException($name);};
$save=static fn($graph,$token)=>Store::save($db,$f->tenant,$f->user,$project,'technical_seo',
    ['site_graph'=>$graph],$token,'ru');
$show=static fn($id,$query,$lang='ru')=>ReportDetailGrid::render($db,$f->tenant,$f->user,$project,$id,$lang,$query);
$load=static fn($id)=>Store::get($db,$f->tenant,$f->user,$project,$id);
$ids=static function($html){
    preg_match_all('/data-row-id="(\d+)"/',$html,$m);
    return array_map('intval',$m[1]);
};

$root='https://large.example/';
$graph=['root'=>$root,'observed_at'=>'2026-12-01T10:00:00Z','inventory_complete'=>true,'pages'=>[],'edges'=>[]];
$expected=[];
$fragment=['detail_fragment'=>'1'];
try{
    for($i=0;$i<43;$i++){
        $url=$root.($i?sprintf('path-%02d',$i):'');
        $hash=$i<3?str_repeat('0',64):($i>=41?str_repeat('f',64):hash('sha256',$url));
        $graph['pages'][]=['url'=>$url,'content_sha256'=>$hash];
        if($i&&$i<41)$graph['edges'][]=['from'=>$root,'to'=>$url];
        $expected[]=['url'=>$i+1,'incoming'=>(int)($i&&$i<41),'outgoing'=>$i?0:40,
            'depth'=>$i>=41?PHP_INT_MAX:(int)($i>0),'matches'=>$i<3?2:(int)($i>=41),'group_id'=>$i<3?1:($i>=41?2:null)];
    }
    $graph['pages']=array_reverse($graph['pages']);
    $key=bin2hex(random_bytes(16));
    $id=$save($graph,$key)['report_id'];
    $verify($save($graph,$key)['replayed']&&$save($graph,bin2hex(random_bytes(16)))['report_id']!==$id,'retry vs rerun');
    $saved=$load($id);
    $verify(ReportDetailGrid::eligible($saved),'eligible');
    $compact=CompactServiceResponse::prepare($saved,'compact');
    $verify($compact['detail_grid']['count']===count($expected)&&!str_contains(json_encode($compact),'path-'),'compact');
    $fragment=['detail_fragment'=>'1'];

    foreach(array_keys($expected[0]) as $column)foreach(['asc','desc'] as $dir){
        $sorted=$expected;
        usort($sorted,static function($a,$b)use($dir,$column){
            if($column==='group_id'&&(($a[$column]===null)!==($b[$column]===null)))return $a[$column]===null?1:-1;
            return ($dir==='asc'?1:-1)*($a[$column]<=>$b[$column])?:($a['url']<=>$b['url']);
        });
        $all=[];
        for($page=1;$page<=3;$page++){
            $chunk=$ids($show($id,$fragment+['detail_page'=>$page,'detail_sort'=>$column,'detail_dir'=>$dir]));
            $verify(count($chunk)<=20,'bounded page');
            array_push($all,...$chunk);
        }
        $verify($all===array_column($sorted,'url'),'sort '.$column.' '.$dir);
    }
    foreach(['ru'=>'Нет пути','en'=>'No path','uk'=>'Немає шляху'] as $lang=>$noPath){
        $verify($ids($show($id,$fragment+['detail_q'=>$noPath],$lang))===[42,43],'translated depth');
        $verify($ids($show($id,$fragment+['detail_q'=>'#1'],$lang))===[2,3,1],'hash group');
        $html=$show($id,[],$lang);
        $view=View::render($saved,$lang,$html);
        $verify(!str_contains($view,'path-39')&&str_contains($view,'data-full-report'),'no hidden list');
    }
    foreach([[$f->other,$project],[$f->user,$other]] as [$u,$p]){
        try{ReportDetailGrid::render($db,$f->tenant,$u,$p,$id,'ru',[]);throw new LogicException('foreign graph');}
        catch(RuntimeException $e){$verify($e->getMessage()==='LOCAL_REPORT_NOT_FOUND','isolation');}
    }
    $verify($load($id)===$saved,'immutable');

    $graph['pages']=$graph['edges']=[];
    $graph['inventory_complete']=false;
    for($i=0;$i<5000;$i++){
        $url=$root.($i?'catalog/item'.$i:'');
        $graph['pages'][]=['url'=>$url];
        if($i&&$i%3)$graph['edges'][]=['from'=>$root,'to'=>$url];
    }
    $bulk=$save($graph,bin2hex(random_bytes(16)))['report_id'];
    $big=$load($bulk);
    $ui=CompactServiceResponse::prepare($big,'compact');
    $verify($ui['detail_grid']['count']===5000&&!str_contains(json_encode($ui),'catalog/item'),'5000 rows');
    $verify($big['result']['metrics']['zero_inlink_pages']===null,'incomplete inventory');
    $verify(!str_contains($show($bulk,[]),'data-grid-sort="matches"'),'no hash projection');
    $verify(count($ids($show($bulk,$fragment+['detail_q'=>'catalog/item4999'])))===1,'last page');
    $verify($ids($show($bulk,$fragment+['detail_sort'=>'url','detail_page'=>250]))===range(4981,5000),'page 250');
    $verify(strlen(json_encode($ui))<50000&&strlen(json_encode($big))>2500000,'small projection');
    echo 'PASS graph MySQL 12 orders, 3 locales, owner, project, retry, rerun, 5000 pages, full ',
        strlen(json_encode($big)),' compact ',strlen(json_encode($ui)),PHP_EOL;
}finally{
    $db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);
    $f->cleanup();
}
