<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,View};
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/support/ServiceCases32.php';
function signalCheck(bool $ok,string $name):void{
    if(!$ok)throw new RuntimeException($name);
}
$cases=cases32();
foreach(['en','ru','ua'] as $lang){
    $run=fn($id,$data)=>Executor::run($id,$data,7,$lang,['url'=>'https://example.org/page']);
    $d=$cases['search_intent/html'];
    foreach(['Page title'=>1,'Page'=>0] as $query=>$expected){
        $d['query']=$query;
        $r=$run('search_intent',$d);
        signalCheck(count($r['recommendations'])===$expected&&$r['metrics']['issues']===$expected
            &&$r['metrics']['checks']===count($r['checks']),"intent totals $query");
    }
    foreach(['ctr_opportunities'=>'P01','ranking_opportunities'=>'P02','conversion_opportunities'=>'P03'] as $id=>$factor){
        $data=$cases["$id/base"];
        if($factor!=='P03'){
            $base=$data['gsc_metrics'][0];
            $data['gsc_metrics']=[];
            foreach(['mobile','desktop'] as $device)
                $data['gsc_metrics'][]=$base+['device'=>$device,'country'=>'UKR','date'=>'2026-10-20','url'=>'https://example.org/'.$device];
        }
        $r=$run($id,$data);
        signalCheck(count($r['recommendations'])===($factor==='P03'?1:2),$id);
        $html=html_entity_decode(strip_tags(View::render(['id'=>1,'created_at'=>'2026-10-26 00:00:00','result'=>$r],$lang)));
        $presented=AIVisiory\ServiceWorkbench\GrowthPresentation::localize($r,$lang);
        foreach($presented["recommendations"] as $rec){
            $o=$rec['evidence']['observations'];
            signalCheck($rec['factor']===[$factor]&&!str_contains($rec['expected_outcome']['text'],'HTML')
                &&$rec['expected_outcome']['measured_uplift']===null&&str_contains($html,$rec['recommended_fix']),"advice $lang $id");
            if($factor!=='P03'){
                $row=$data['gsc_metrics'][$o['source_index']];
                foreach(['device','country','date','url'] as $key)signalCheck($o[$key]===$row[$key],"segment $key");
            }
        }
        foreach([['sampled'=>true],['complete'=>false]] as $quality){
            $limited=$run($id,$data+['_source_context'=>$quality]);
            signalCheck(!$limited['recommendations']&&$limited['detail']['suppressed_candidates'],"suppression $id");
        }
    }
}
echo "PASS intent totals, query segments and advice suppression EN/RU/UA\n";
