<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,GraphPages,ReportDetailGrid,CompactServiceResponse,ReportBudget};
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/ReportBudget.php';
require_once __DIR__.'/../src/ServiceWorkbench/CompactServiceResponse.php';

$verify=static function(bool $v,string $name):void{if(!$v)throw new RuntimeException($name);};
$root='https://example.org/';
$graph=['root'=>$root,'observed_at'=>'2026-12-01T10:00:00Z','inventory_complete'=>false,'pages'=>[],'edges'=>[]];
$run=static fn($g)=>['id'=>19,'service_id'=>'technical_seo','result'=>Executor::run('technical_seo',['site_graph'=>$g],1)];
$compact=static fn($s)=>CompactServiceResponse::prepare($s,'compact');
$empty=$run($graph);
$verify(!ReportDetailGrid::eligible($empty)&&$compact($empty)===$empty,'empty');
$graph['pages'][]=['url'=>$root,'content_sha256'=>str_repeat('a',64)];
$one=$run($graph);
$verify($compact($one)['detail_grid']['count']===1,'one');
$graph['pages'][]=['url'=>$root.'a'];
$graph['edges'][]=['from'=>$root.'a','to'=>$root.'a'];
$two=$run($graph);
$verify(ReportDetailGrid::eligible($two)&&$two['result']['detail']['graph_pages'][1]===[$root.'a',0,1,null,null,null],'no inferred hashes or depth');
$graph['pages'][1]['content_sha256']=str_repeat('a',64);
$graph['pages'][]=['url'=>$root.'b','content_sha256'=>str_repeat('b',64)];
$graph['inventory_complete']=true;
$graph['edges'][]=['from'=>$root,'to'=>$root.'a'];
$graph['edges'][]=['from'=>$root.'a','to'=>$root.'b'];
$graph['edges'][]=['from'=>$root.'b','to'=>$root.'a'];
$graph['edges'][]=['from'=>$root.'b','to'=>$root.'a'];
$saved=$run($graph);
$r=$saved['result'];
$verify($r['detail']['graph_pages']===[[$root,0,1,0,1,1],[$root.'a',2,2,1,1,1],[$root.'b',1,1,2,0,null]],'cycle and duplicate edge');
$verify(ReportDetailGrid::eligible($saved)&&$compact($saved)['detail_grid']===['key'=>'graph_pages','count'=>3],'grid');
$verify(CompactServiceResponse::prepare($saved,null)===$saved&&ReportBudget::limit('technical_seo',$r,true)===524288,'no change to API or provider');
$verify(ReportBudget::limit('technical_seo',$r)>524288&&GraphPages::storageLimit($r)<530000,'bounded');
foreach(range(0,12) as $case){
    $bad=$saved;
    $v=&$bad['result'];
    switch($case){
        case 0:$v['version']='technical-seo-20261106-p0';break;
        case 1:$v['detail']['provider_execution']=[];break;
        case 2:$v['checks'][0]['evidence']['unreachable_urls'][]=$root;break;
        case 3:$v['detail']['graph_pages'][1][0]=$root;break;
        case 4:$v['detail']['graph_pages'][2][3]=0;break;
        case 5:$v['detail']['graph_pages'][1][4]=3;break;
        case 6:$v['detail']['graph_pages']=array_reverse($v['detail']['graph_pages']);break;
        case 7:$v['detail']['inventory']['root']='https://other.example/';break;
        case 8:$v['metrics']['reachable_pages']=1;break;
        case 9:$v['input_provenance']['fixture_is_demo']=true;break;
        case 10:$v['detail']['site_graph_factor_observations']['E10']['evidence']['link_distribution']=[];break;
        case 11:unset($v['detail']['metrics']['equal_hash_groups']);break;
        case 12:$v['detail']['groq_import_receipt']=[];break;
    }
    unset($v);
    $verify(!ReportDetailGrid::eligible($bad)&&$compact($bad)===$bad
        &&ReportBudget::limit('technical_seo',$bad['result'])===524288,'isolation '.$case);
}
echo "PASS graph projection, sizes 0 to 3, partial hashes, cycle, repeated edge, 13 invalid or unrelated cases\n";
