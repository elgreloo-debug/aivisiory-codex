<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\Catalog;
function cases32():array{
    $read=static fn(string $p)=>json_decode(file_get_contents(__DIR__.'/../fixtures/'.$p.'.json'),true,64,JSON_THROW_ON_ERROR);
    $inputs=$read('service_inputs_v276')['inputs'];
    $cases=[];
    foreach(Catalog::all() as $id=>$definition)$cases[$id.'/base']=$inputs[$id];
    foreach(['mobile','search_intent'] as $id)$cases[$id.'/html']=$inputs['page_seo'];
    $cases["search_intent/html"]["query"]="Page title";
    $cases['technical_seo/site_graph']=['site_graph'=>$read('site_graph_20261105/graph')['input']];
    $cases['technical_seo/url_inventory']=['url_inventory'=>$read('url_inventory_20261106/case')['input']];
    $cases['pagespeed/lab']=['observed_at'=>'2026-10-26T10:00:00Z','kind'=>'lab','lighthouse_performance'=>0.8];
    $cases['keyword_recommendations/topic']=['topic'=>'brake parts'];
    $cases['monitoring/schedule']=['schedule'=>['rule_key'=>'check32','source_service'=>'gsc','interval_seconds'=>60],'rules'=>$inputs['monitoring']['rules']];
    foreach($read('p1_input_modes_20261106/extra')['cases'] as $name=>$value)$cases[$name]=$value['input'];
    foreach($read('decline_registered_modes_20261117')['cases'] as $name=>$value)$cases['decline_detection/'.$name]=$value['input'];
    foreach(['competitor_analysis','content_gaps'] as $id){
        $numeric=$inputs[$id];
        $numeric['pages'][1]['keywords']=['123','0','07','7','123'];
        $cases[$id.'/numeric']=$numeric;
    }
    return $cases;
}
