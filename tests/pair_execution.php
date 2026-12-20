<?php
declare(strict_types=1);
require_once __DIR__.'/support/pairs/runner.php';
require_once __DIR__.'/../src/Seo/ObservationReview.php';

function requirePair(bool $ok,string $name):void {
    if(!$ok)throw new RuntimeException("Pair regression: $name");
}

function runPairProcess(array $options,int $expected):array {
    $p=proc_open([PHP_BINARY,__DIR__.'/../scripts/run_factor_pairs.php',...$options],
        [['file','/dev/null','r'],['pipe','w'],STDERR],$pipes);
    if(!is_resource($p))throw new RuntimeException('Pair command unavailable');
    $raw=stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    requirePair(proc_close($p)===$expected,'exit code');
    $report=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    requirePair($report['exit']===$expected&&!$report['accepted']&&!$report['ci_verified'],'scope');
    requirePair($report['checks']===['PASS'=>324]&&$report['catalog']===['PASS'=>324],'raw and catalog');
    requirePair(count($report['cases'])===324&&array_sum($report['application'])===324,'complete run');
    foreach(PAIR_EXPORTS as $id)foreach(['A','B'] as $side)
        requirePair($report['cases']["$id.$side"]['application']['status']==='PASS',"$id.$side");
    return $report;
}

$r=runPairProcess([],0);
requirePair($r['required_failures']===[],'all main components required');
$mock=$r;
foreach(PAIR_SERVICES as $id)foreach(['A','B'] as $side)$mock['cases']["$id.$side"]['application']['status']='PASS';
$mock['cases']['G19.A']['application']['status']='BLOCKED';
requirePair(pairRequiredFailures($mock,false)===['G19.A'],'missing main adapter fails');
requirePair(pairRequiredFailures($mock,true)===[],'new adapter outside immutable snapshot');
$mock['cases']['B27.B']['application']['status']='BLOCKED';
$mock['cases']['P03.A']['application']['status']='BLOCKED';
requirePair(pairRequiredFailures($mock,true)===['P03.A','B27.B'],'old component and service stay required');
unset($mock);
foreach(["O01.B"=>"SAMPLE_SCOPE_MISMATCH","O02.B"=>"sessions_required","O14.B"=>"SOURCE_CONTEXT_INCOMPLETE_OR_SAMPLED"] as $key=>$reason)
    requirePair($r["cases"][$key]["application"]["evidence"]===$reason,"$key rejection reason");
foreach(PAIR_COMPONENTS as $id=>$source)foreach(["A","B"] as $side){
    $a=$r["cases"]["$id.$side"]["application"];
    requirePair($a["status"]==="PASS"&&$a["source"]===$source,"$id.$side component");
}
$proof=static fn(string $key)=>$r['cases'][$key]['application']['evidence'];
requirePair($proof('P14.B')==='SAMPLE_SCOPE_MISMATCH'&&$proof('P14.A')['unit']==='percentage_points','campaign boundaries');
requirePair($proof('K09.B')==='POSITION_CHANGED'&&!$proof('K09.A')['causality_verified'],'no title causality');
requirePair($proof('O10.B')['channels']['unknown']===1&&$proof('G19.B')['channels']['direct']===1,'no inferred paid or AI traffic');
requirePair($proof('B08.B')['missing_terms']===['capacity'],'hidden keyword must not fill a gap');
foreach(['D01','D04','D10','D16','D17','B24','G11','N08'] as $id){
    foreach(['A','B'] as $side)
        requirePair($proof("$id.$side")['scope']==='VISIBLE_TOKEN_OVERLAP_ONLY',"$id limited to terms");
    requirePair($proof("$id.A")['missing_terms']===[]&&$proof("$id.B")['missing_terms']!==[],"$id hidden terms excluded");
}
requirePair($proof('B21.B')['missing_terms']===['x2']&&$proof('B32.B')['matched_terms']===[],'footer and navigation isolation');
requirePair($proof('K10.B')['description_match']===null&&$proof('K11.B')['product_result_reported']===false,'missing snippet and markup');
requirePair($proof('H30.B')['pending']===10&&$proof('H30.B')['reviewed']===30,'pending leads');
requirePair($proof('H32.B')['net_less_costs_cents']===null&&$proof('H07.B')['price_incomplete']===1,'unknown fees and expenses');
requirePair($proof('I16.B')['form_without_horizontal_scroll']===null&&$proof('P18.B')['narrow_button_overflow']===null,'missing mobile evidence');
requirePair($proof('P06.B')['support']===[1,1],'distinct language terms');
requirePair($proof('G05.B')['cited']===null&&$proof('G06.B')['cited']===false,'unobserved versus wrong domain');
requirePair($proof('G28.B')['percent']===null,'timeout has no answer denominator');
requirePair($proof('O03.B')['available']===false&&$proof('O03.B')['http_status']===429,'quota is unavailable');
requirePair($proof('O04.B')[1]===20100,'accepted task is not completed');
requirePair($proof('C18.B')['desktop_lab_ms']===2100&&$proof('C18.B')['desktop_field_p75_ms']===null,'no field data from lab');
requirePair($r["cases"]["O17.A"]["application"]["actual"]===true&&$r["cases"]["O17.B"]["application"]["evidence"]==="GOOGLE_API_UNAVAILABLE","empty report versus throttled response");
requirePair($r["cases"]["G02.B"]["application"]["evidence"]["deny_gptbot"]===0 && $r["cases"]["G02.B"]["application"]["evidence"]["deny_oaisearchbot"]===1,"training is not search");
requirePair($r["cases"]["G23.B"]["application"]["evidence"]["listed_citations"]===2 && $r["cases"]["G23.B"]["application"]["evidence"]["responses_with_citations"]===1,"two links in one response");
requirePair($r["cases"]["P08.B"]["application"]["evidence"]===["status"=>"NOT_MEASURED","urls"=>null],"partial graph cannot show isolation");
requirePair($r["cases"]["P11.B"]["application"]["evidence"]===["http"=>"PASS","robots"=>"PASS","title"=>"ISSUE"],"empty title does not prohibit indexing");
requirePair($r["cases"]["O05.B"]["application"]["evidence"]==="BACKLINK_TARGET_MISMATCH","wrong backlink target");
requirePair($r["cases"]["O15.B"]["application"]["evidence"]==="freshness","future export");
requirePair($r["cases"]["O16.B"]["application"]["evidence"]==="incomplete","row loss");
requirePair($r["cases"]["K15.B"]["application"]["evidence"]==="missing_impressions","missing impressions");
requirePair($r['application']===['PASS'=>324]&&pairExit($r,true)===0,'all main components required');
$blocked=$r;
$blocked['application']=['PASS'=>323,'BLOCKED'=>1];
$blocked['cases']['N03.B']['application']=['status'=>'BLOCKED'];
requirePair(pairExit($blocked,true)===2&&pairRequiredFailures($blocked,false)===['N03.B'],'strict gating');
requirePair($r['cases']['N03.B']['application']['evidence']==='NOT_MEASURED','branch mismatch');
requirePair($r['cases']['A33.B']['application']['actual']===null,'sitemap is not inspection');
requirePair($r['cases']['O18.A']['actual']===0&&$r['cases']['O18.B']['actual']===null,'null vs zero');
requirePair($r['cases']['M22.B']['actual']==='duplicate_event','specific rejection');
requirePair($r['cases']['J08.A']['actual']===2,'distinct numeric strings');
echo 'PASS 324 controls and catalog round trips, application '.json_encode($r['application'])."\n";

// Mutate only the in-memory test copy. One mismatch and one exception must
// be isolated, visible in the exit status and never skip the last case.
require_once __DIR__.'/../src/ServiceWorkbench/Input.php';
require_once __DIR__.'/../src/Seo/StoreExportPreflight.php';
[$labels,$cases,$rules]=pairCatalog();
$cases['P03'][0][1]=1000;
$rules['P04']=static function($text,$terms){
    if($text==='a b')throw new RuntimeException('deliberate');
    return 10.0;
};
$bad=runPairChecks($labels,$cases,$rules,false);
requirePair($bad['cases']['P03.A']['status']==='FAIL'&&$bad['cases']['P04.A']['status']==='ERROR','negative controls');
requirePair($bad['cases']['P04.B']['status']==='PASS'&&$bad['cases']['M22.B']['status']==='PASS','continuation');
requirePair(pairExit($bad,false)===1&&pairExit($bad,true)===1&&count($bad['cases'])===324,'failure priority');
echo "PASS mismatch, exception, continuation, blocked strict status and no automatic acceptance\n";
