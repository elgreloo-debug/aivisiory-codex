<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Input.php';
require_once __DIR__.'/../src/ServiceWorkbench/Analyses.php';
use AIVisiory\ServiceWorkbench\Analyses;
$data=['start'=>'2026-10-01','end'=>'2026-10-20','pages'=>[
 ['url'=>'https://example.com/','keywords'=>['oil filter']],
 ['url'=>'https://a.example.com/','keywords'=>['oil filter','brake pads','spark plugs']],
 ['url'=>'https://b.example.com/','keywords'=>['brake pads']]
]];
$result=Analyses::run('content_gaps',$data,['url'=>'https://example.com/']);
assert(count($result['gap_evidence'])===2);
assert($result['gap_evidence'][0]['keyword']==='brake pads');
assert($result['gap_evidence'][0]['competitor_pages']===2);
assert($result['gap_evidence'][0]['competitor_coverage_percent']===100.0);
assert($result['metrics']['missing_terms']===2);
echo "PASS content_gap_evidence_v292\n";

// At the 25 × 500 input limit, a phrase can appear across many pages.
// The project page need not be first. Repeated observations on one page count once.
$own='https://own.example/';
$pages=[];
for($i=0;$i<24;$i++){
    $list=['Shared','SHARED','known'];
    for($j=0;$j<497;$j++)$list[]='term '.$i.' '.$j;
    $pages[]=['url'=>'https://peer'.$i.'.example/','keywords'=>$list];
}
$targets=array_column($pages,'url');
array_splice($pages,11,0,[['url'=>$own,'keywords'=>array_fill(0,500,'known')]]);
$input=['start'=>'2026-10-01','end'=>'2026-10-20','pages'=>$pages];
foreach(['content_gaps','competitor_analysis'] as $service){
    $result=Analyses::run($service,$input,['url'=>$own]);
    $top=$result['gap_evidence'][0];
    if($result['metrics']['missing_terms']!==1+24*497||$top['keyword']!=='shared'
        ||$top['competitor_pages']!==24||$top['evidence_urls']!==$targets
        ||$top['competitor_coverage_percent']!==100.0||in_array('known',$result['gaps'],true))
        throw new RuntimeException('Gap index lost order, counts or selected page');
    foreach(array_slice($result['gap_evidence'],1) as $item){
        $index=explode(' ',$item['keyword'])[1];
        if($item['competitor_pages']!==1||$item['competitor_coverage_percent']!==4.17
            ||$item['evidence_urls']!==[$targets[$index]])throw new RuntimeException('Incorrect source');
    }
}
echo "PASS 25 pages, 12500 inputs, one distinct rival per source, selected URL in middle\n";
