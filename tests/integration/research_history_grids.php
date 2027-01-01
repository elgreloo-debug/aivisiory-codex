<?php
declare(strict_types=1);
use AIVisiory\Research\History;
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Research/History.php';

function historyGridCheck(bool $ok):void {
    if(!$ok)throw new RuntimeException('line '.debug_backtrace()[0]['line']);
}
function historyGridRefuse(callable $fn):void {
    try{$fn();}catch(InvalidArgumentException){return;}catch(RuntimeException $e){if($e->getMessage()==='FORBIDDEN')return;throw $e;}
    throw new RuntimeException('should reject');
}
$f=new LargeDatasetFixture();
try{
    $store=new History($f->db,$f->tenant,$f->user,$f->projects[0],'large.example');
    $url='https://large.example/a';
    $rows=[];
    for($i=1;$i<=51;$i++)$rows[]=['keyword'=>'word '.$i,'target'=>$url,'volume'=>$i];
    $rows[]=['keyword'=>'s%_<needle>','target'=>$url,'clicks'=>0];
    $version=$store->save(1,'<first>',json_encode($rows),bin2hex(random_bytes(16)));
    $first=$store->livePage(1,$version,0,[],'ru');
    historyGridCheck(str_contains($first['selected']['table'],'data-grid-more')
        && !str_contains($first['selected']['table'],'word 26') && str_contains($first['versions'],'&lt;first&gt;'));
    $saved=fn($args)=>$store->livePage(1,$version,0,['saved_fragment'=>'1']+$args,'uk')['fragment'];
    $more=$saved(['saved_page'=>'2']);
    historyGridCheck(str_starts_with($more,'<div data-grid-result="saved_"')&&str_contains($more,'word 26')
        && str_contains($more,'word 50')&&!str_contains($more,'word 51')&&!str_contains($more,'<form'));
    $needle=$saved(['saved_q'=>'S%_']);
    historyGridCheck(str_contains($needle,'data-total="1"')&&str_contains($needle,'s%_&lt;needle&gt;')
        && str_contains($needle,'<td>—</td><td>0</td>'));
    $sorted=$saved(['saved_sort'=>'volume','saved_dir'=>'desc']);
    historyGridCheck(str_contains($sorted,'<tbody><tr><td>51</td>'));
    historyGridRefuse(fn()=>$saved(['saved_sort'=>'bogus']));
    historyGridRefuse(fn()=>$saved(['versions_fragment'=>'1']));
    $other=new History($f->db,$f->tenant,$f->user,$f->projects[1],'second.example');
    historyGridRefuse(fn()=>$other->livePage(1,$version,0,['saved_fragment'=>'1'],'en'));
    historyGridRefuse(fn()=>$store->livePage(2,$version,0,['saved_fragment'=>'1'],'en'));
    historyGridRefuse(fn()=>$other->livePage(1,$version,0,['versions_fragment'=>'1'],'en'));
    for($i=0;$i<21;$i++)$last=$store->save(1,'Tag '.$i,json_encode([$rows[$i]]),bin2hex(random_bytes(16)));
    $list=fn($args)=>$store->livePage(1,0,0,['versions_fragment'=>'1']+$args,'en')['fragment'];
    $store->save(1,'later',json_encode([$rows[1]]),bin2hex(random_bytes(16)));
    $older=$list(['versions_page'=>'2','versions_max'=>(string)$last]);
    historyGridCheck(str_contains($older,'data-total="22"')&&str_contains($older,'&lt;first&gt;')
        &&str_contains($older,'version='.$version.'#private-history')&&!str_contains($older,'later'));
    foreach(['id','label','size','created_at'] as $key){
        $filtered=$list(['versions_q'=>'<First>','versions_sort'=>$key]);
        historyGridCheck(str_contains($filtered,'data-total="1"')&&str_contains($filtered,'&lt;first&gt;'));
    }
    $answer=['system'=>'manual','model'=>'test','date'=>'2025-01-01','market'=>'US','language'=>'en','mode'=>'search',
        'prompt'=>'Bike?','text'=>str_repeat('x',5000).'tail','version'=>1,'entities'=>['large.example'],
        'commercial'=>true,'recommended'=>true,'links'=>[$url]];
    $geo=$store->save(2,'response',json_encode([$answer]),bin2hex(random_bytes(16)));
    foreach(['seq','prompt','system','model','date','text','links'] as $key){
        $out=$store->livePage(2,$geo,0,['saved_fragment'=>'1','saved_q'=>$key==='links'?$url:'tail','saved_sort'=>$key],'en')['fragment'];
        historyGridCheck(str_contains($out,'data-total="1"')&&str_contains($out,'tail')&&str_contains($out,$url));
    }
    echo "PASS scoped research versions, partial rows, long GEO text and links, stable pagination\n";
}finally{$f->cleanup();}
