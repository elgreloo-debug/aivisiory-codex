<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Research/ServiceDigest.php';
require_once __DIR__.'/../src/Research/Study.php';
require_once __DIR__.'/../src/Finance/PartialQuote.php';
use AIVisiory\Research\{ServiceDigest,Study};
use AIVisiory\Finance\{PartialQuote,DemoQuote};

function verifyInternal(bool $ok):void {
    if(!$ok)throw new RuntimeException('Internal regression at '.debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['line']);
}
$c=DemoQuote::catalogue(__DIR__.'/../config/demo_prices_v61.json');
$ids=array_keys($c['services']);
verifyInternal(count($ids)===35);
foreach([1,17,10000] as $size){
    $quote=DemoQuote::calculate($size,$ids,$c);
    $failed=array_column($quote['items'],'units','service_id');
    $full=PartialQuote::preview($size,$ids,$c,[],$failed);
    verifyInternal(!$full['can_refund']&&!$full['can_charge']&&$full['price_reduction_cents']===$quote['estimated_price_cents']
        &&$full['worst_case_loss_microusd']===$quote['estimated_cost_microusd']&&$full['worst_case_margin_bps']===null);
    foreach($ids as $id){
        $n=$failed[$id];
        $p=PartialQuote::preview($size,$ids,$c,[],[$id=>$n]);
        verifyInternal($p['delivered_units'][$id]===0 && $p['delivered_price_cents']+$p['price_reduction_cents']===$quote['estimated_price_cents']);
        verifyInternal($p['delivered_price_cents']===DemoQuote::calculate($size,array_values(array_diff($ids,[$id])),$c)['estimated_price_cents']);
        try{PartialQuote::preview($size,$ids,$c,[],[$id=>$n+1]);throw new RuntimeException('over-refund');}catch(InvalidArgumentException){}
    }
}
$study=new Study('shop.example');
$profit=$study->examples(16)[0];
$run=fn(array $r)=>$study->run(16,[$r+$profit])['result'][0];
verifyInternal($run([])['breakEvenVisits']===183&&$run(['visits'=>100])['extraVisits']===83);
verifyInternal($run(['conversion'=>0.0])['breakEvenVisits']===null&&$run(['cost'=>0.0])['breakEvenVisits']===0);
$ranks=$study->run(14,$study->examples(14))['result'];
verifyInternal($ranks[0]['rankDeficit']===1&&$ranks[1]['ownMovement']===3&&$ranks[1]['rankDeficit']===0);
$rows=[];
foreach($ids as $index=>$tool){
    $rows[$tool]=['id'=>$index+1,'created_at'=>'2026-03-01 13:00:00','state'=>'PARTIAL','suppressed'=>'false','url'=>'https://shop.example/<script>',
        'source'=>'USER_IMPORTED','fix'=>json_encode(['problem'=>'<svg>','priority'=>'P2','recommended_fix'=>'Fix '.$tool])];
}
foreach(['ru','uk','en'] as $lang){
    $empty=ServiceDigest::render([],7,$lang);
    verifyInternal(substr_count($empty,'focus_service=')===35&&str_contains($empty,'0 / 35'));
    foreach($ids as $tool){
        $sample=$rows;
        $sample[$tool]['fix']=json_encode(['priority'=>'P0','recommended_fix'=>'Test <em>']);
        $view=ServiceDigest::render($sample,7,$lang);
        verifyInternal(str_contains($view,'Test &lt;em&gt;')&&!str_contains($view,'<script>')&&str_contains($view,'35 / 35'));
        foreach([['suppressed','true'],['state','NEEDS_DATA'],['state','NEEDS_CONNECTION'],['source','DEMO']] as [$k,$v]){
            $blocked=$sample;$blocked[$tool][$k]=$v;
            verifyInternal(!str_contains(ServiceDigest::render($blocked,7,$lang),'Test &lt;'));
        }
    }
}
echo "PASS 35 tools x 3 locales, 420 unsupported fixes withheld, 105 mixed batch adjustments, forecast and competitor boundaries\n";
$catalog=AIVisiory\ServiceWorkbench\Catalog::all();
$modes=0;
foreach($catalog as $mode=>$definition){
    if(!isset($definition['parent_id']))continue;
    ++$modes;
    $parent=$definition['parent_id'];
    $latest=array_replace($rows[$parent],['id'=>501,'fix'=>json_encode(['priority'=>'P1','recommended_fix'=>'New mode'])]);
    $older=array_replace($rows[$parent],['id'=>405,'fix'=>json_encode(['priority'=>'P0','recommended_fix'=>'Old mode'])]);
    foreach(['en','ru','ua'] as $lang){
        foreach([[$mode=>$latest],[$parent=>$older,$mode=>$latest],[$mode=>$older,$parent=>$latest]] as $sample){
            $view=ServiceDigest::render($sample,7,$lang);
            verifyInternal(str_contains($view,'1 / 35')&&substr_count($view,'focus_service=')===34);
            verifyInternal(str_contains($view,'service_report_id=501#service-content')&&!str_contains($view,'service_report_id=405'));
            verifyInternal(str_contains($view,'New mode')&&!str_contains($view,'Old mode'));
        }
    }
}
verifyInternal($modes===4);
echo "PASS 4 child modes, 3 locales, 36 latest-report and count scenarios\n";
