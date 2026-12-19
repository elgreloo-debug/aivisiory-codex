<?php
declare(strict_types=1);
require_once __DIR__.'/support/pairs/runner.php';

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
foreach(["O01.B"=>"SAMPLE_SCOPE_MISMATCH","O02.B"=>"sessions_required","O14.B"=>"SOURCE_CONTEXT_INCOMPLETE_OR_SAMPLED"] as $key=>$reason)
    requirePair($r["cases"][$key]["application"]["evidence"]===$reason,"$key rejection reason");
foreach(PAIR_COMPONENTS as $id=>$source)foreach(["A","B"] as $side){
    $a=$r["cases"]["$id.$side"]["application"];
    requirePair($a["status"]==="PASS"&&$a["source"]===$source,"$id.$side component");
}
requirePair($r["cases"]["O17.A"]["application"]["actual"]===true&&$r["cases"]["O17.B"]["application"]["evidence"]==="GOOGLE_API_UNAVAILABLE","empty report versus throttled response");
requirePair($r["cases"]["G02.B"]["application"]["evidence"]["deny_gptbot"]===0 && $r["cases"]["G02.B"]["application"]["evidence"]["deny_oaisearchbot"]===1,"training is not search");
requirePair($r["cases"]["G23.B"]["application"]["evidence"]["listed_citations"]===2 && $r["cases"]["G23.B"]["application"]["evidence"]["responses_with_citations"]===1,"two links in one response");
requirePair($r["cases"]["P08.B"]["application"]["evidence"]===["status"=>"NOT_MEASURED","urls"=>null],"partial graph cannot show isolation");
requirePair($r["cases"]["P11.B"]["application"]["evidence"]===["http"=>"PASS","robots"=>"PASS","title"=>"ISSUE"],"empty title does not prohibit indexing");
requirePair($r["cases"]["O05.B"]["application"]["evidence"]==="BACKLINK_TARGET_MISMATCH","wrong backlink target");
requirePair($r["cases"]["O15.B"]["application"]["evidence"]==="freshness","future export");
requirePair($r["cases"]["O16.B"]["application"]["evidence"]==="incomplete","row loss");
requirePair($r["cases"]["K15.B"]["application"]["evidence"]==="missing_impressions","missing impressions");
requirePair(($r['application']['BLOCKED']??0)>0,'missing adapters stay blocked');
requirePair(pairExit($r,true)===2,'strict gating');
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
