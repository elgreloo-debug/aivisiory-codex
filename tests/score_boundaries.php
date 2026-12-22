<?php
declare(strict_types=1);
use AIVisiory\Seo\PageScore;
use AIVisiory\ServiceWorkbench\Executor;
require_once __DIR__.'/../src/Seo/PageScore.php';
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
$weights=['http_status'=>20,'title'=>15,'meta_description'=>10,'h1'=>15,'canonical'=>10,'image_alt'=>10,'html_lang'=>10,'viewport'=>10];
for($mask=0;$mask<256;$mask++){
    $report=['source'=>'LIVE_HTML','checks'=>[]];
    $expected=0;
    foreach(array_keys($weights) as $i=>$id){
        $pass=$mask&(1<<$i);
        if($pass)$expected+=$weights[$id];
        $report['checks'][]=['id'=>$id,'status'=>$pass?'PASS':'ISSUE'];
    }
    if(PageScore::calculate($report)['score']!==$expected)throw new RuntimeException('Weighted score');
    array_pop($report['checks']);
    if(PageScore::calculate($report)['score']!==null)throw new RuntimeException('Missing criterion');
}
$fixture=json_decode(file_get_contents(__DIR__.'/fixtures/service_inputs_v276.json'),true,32,JSON_THROW_ON_ERROR);
$data=$fixture['inputs']['ai_mentions'];
$first=$data['responses'][0];
$data['responses'][]=['answer'=>'No recommendation','prompt'=>'Second question','citations'=>[]]+$first;
$run=static fn($id,$input)=>Executor::run($id,$input,7,'ru',['url'=>$fixture['url']]);
$metrics=$run('ai_mentions',$data)['metrics'];
if($metrics['observations']!==2||$metrics['entity_matches']!==1||$metrics['entity_match_rate_percent']!=50
    ||$metrics['responses_with_citations']!==1)throw new RuntimeException('Mention denominator');
$geo=$run('geo_readiness',['html'=>'<html><head><meta name="robots" content="noindex"></head><body>No heading</body></html>']);
$issues=array_column(array_filter($geo['checks'],fn($c)=>$c['status']==='ISSUE'),'code');
if(array_diff(['NOINDEX_META','H1_COUNT'],$issues)||isset($geo['metrics']['entity_match_rate_percent']))throw new RuntimeException('GEO signals');
echo "PASS 256 SEO combinations, 256 incomplete reports, 1/2 mentions and HTML readiness boundaries\n";
