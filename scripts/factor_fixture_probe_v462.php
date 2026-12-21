<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageReportPipeline.php';
require_once __DIR__.'/../src/Seo/CrossPageFactorIntegration.php';
require_once __DIR__.'/../src/Seo/ProjectScopedDuplicateReport.php';
require_once __DIR__.'/../src/Seo/SiteInternalLinkGraph.php';
require_once __DIR__.'/../src/Seo/ProjectGraphFactorIntegration.php';

use AIVisiory\Seo\CrossPageFactorIntegration;
use AIVisiory\Seo\PageReportPipeline;
use AIVisiory\Seo\ProjectGraphFactorIntegration;
use AIVisiory\Seo\ProjectScopedDuplicateReport;
use AIVisiory\Seo\SiteInternalLinkGraph;

$root=dirname(__DIR__);
$registry=json_decode((string)file_get_contents($root.'/config/factors.json'),true,512,JSON_THROW_ON_ERROR);
if(count($registry)!==349)throw new RuntimeException('CANONICAL_FACTOR_COUNT');
$url='https://factor-fixture.example.test/article';
$richHtml='<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Comprehensive factor fixture page title</title>'
 .'<meta name="description" content="A sufficiently detailed local fixture description used only to exercise deterministic page evidence, without making search performance claims.">' 
 .'<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="author" content="Example Author">'
 .'<meta name="robots" content="index,follow"><link rel="canonical" href="'.$url.'">'
 .'<link rel="alternate" hreflang="en" href="'.$url.'"><link rel="alternate" hreflang="x-default" href="'.$url.'">'
 .'<meta property="og:title" content="Comprehensive factor fixture page title"><meta property="og:description" content="Fixture summary">'
 .'<script type="application/ld+json">{"@context":"https://schema.org","@graph":[{"@type":"Organization","name":"Example Fixture","url":"https://factor-fixture.example.test"},{"@type":"Article","headline":"Comprehensive factor fixture page title","author":{"@type":"Person","name":"Example Author"},"datePublished":"2026-10-20","dateModified":"2026-10-21","articleBody":"Fixture text"}]}</script>'
 .'</head><body><main><h1>Comprehensive factor fixture</h1><h2>What does this test?</h2><p>This local fixture provides a nearby answer to a question heading. It does not contact or describe a real website.</p>'
 .'<h2>Supporting details</h2><p>Several descriptive sentences provide visible text for deterministic local inspection. This content is synthetic and does not establish quality or ranking.</p>'
 .'<ul><li>First fixture point</li><li>Second fixture point</li></ul><blockquote>Quoted fixture statement.</blockquote>'
 .'<a href="/related">Related page</a><a href="/related">Related page</a><a href="https://outside.example.test/reference">Reference source</a>'
 .'<img src="/fixture.webp" alt="Fixture illustration" width="640" height="480" loading="lazy">'
 .'<form><label for="search">Search</label><input id="search" name="q"></form></main></body></html>';
$issueHtml='<!doctype html><html><head><meta name="robots" content="noindex,nofollow"><title></title>'
 .'<meta name="description" content=""><meta name="viewport" content="width=device-width,initial-scale=1">'
 .'<link rel="canonical" href="javascript:alert(1)"><script type="application/ld+json">{bad json}</script>'
 .'</head><body><h3></h3><img src="/missing-alt.png"><a href="/empty"></a>'
 .'<script src="http://factor-fixture.example.test/insecure.js"></script></body></html>';
$capture=['source'=>'HTTP_CAPTURE','responses'=>[['url'=>$url,'status'=>404,'headers'=>['X-Robots-Tag'=>'noindex'],'ttfb_ms'=>132.5,'duration_ms'=>210.0]]];

$reports=[];
$reports['html_rich']=PageReportPipeline::analyze($richHtml,$url,200,null,'Example Fixture');
$reports['html_issues']=PageReportPipeline::analyze($issueHtml,$url,200,null,'Example Fixture');
$reports['html_http_capture']=PageReportPipeline::analyze($issueHtml,$url,404,$capture,'Example Fixture');

$scope=['tenant_id'=>41,'project_id'=>71,'user_id'=>91];
$target=$scope+['url'=>$url,'text'=>str_repeat('shared fixture phrase about technical SEO and useful page content. ',28)];
$comparison=$scope+['url'=>'https://factor-fixture.example.test/other','text'=>str_repeat('shared fixture phrase about technical SEO and useful page content. ',24)];
$reports['project_scoped_local']=ProjectScopedDuplicateReport::attach($reports['html_rich'],$scope,$target,[$comparison]);
$keywordEvidence=['service'=>'cannibalization','source'=>'USER_SUPPLIED_KEYWORD_TARGETS','result'=>['overlap_count'=>1,'overlaps'=>[]]];
$gapEvidence=['service'=>'content_gaps','source'=>'USER_SUPPLIED_DATA','result'=>['target_url'=>$url,'gap_count'=>2,'lexical_clusters'=>[['tokens'=>['fixture','content']],['tokens'=>['local','evidence']]]]];
$reports['project_scoped_local']=CrossPageFactorIntegration::attach($reports['project_scoped_local'],$keywordEvidence,$gapEvidence);
$graph=SiteInternalLinkGraph::analyze([
 ['url'=>'https://factor-fixture.example.test/','is_root'=>true,'links'=>[$url]],
 ['url'=>$url,'links'=>['https://factor-fixture.example.test/related']],
 ['url'=>'https://factor-fixture.example.test/related','links'=>[]],
]);
$stamp='2026-03-01 12:00:00';
$graph['snapshot_provenance']=[
    'captured_at_by_url'=>array_fill_keys(array_keys($graph['result']['incoming_links']),$stamp),
    'earliest_captured_at'=>$stamp,'latest_captured_at'=>$stamp,'timestamps_are_database_capture_times'=>false,
];
$reports['project_scoped_local']=ProjectGraphFactorIntegration::attach($reports['project_scoped_local'],$graph);

$items=[];$scenarioCounts=[];$scenarioChanges=[];
foreach($reports as $scenario=>$report){
 $factorReport=$report['canonical_factor_report']??null;
 if(!is_array($factorReport)||($factorReport['canonical_total']??null)!==349||count($factorReport['factors']??[])!==349||($factorReport['certified']??null)!==0)throw new RuntimeException('INVALID_FACTOR_REPORT_'.$scenario);
 $scenarioCounts[$scenario]=$factorReport['counts'];
 foreach($factorReport['factors'] as $id=>$factor){
  if(($factor['factor_id']??null)!==$id||($factor['certified']??true)!==false||!is_array($factor['recommendation']??null))throw new RuntimeException('FACTOR_CONTRACT_'.$scenario.'_'.$id);
  $items[$id]['factor_id']=$id;
  $items[$id]['category']=$factor['category'];
  $items[$id]['factor']=$factor['name'];
  $items[$id]['fixture_statuses'][$scenario]=$factor['status'];
  if($factor['source']!==null){$items[$id]['fixture_sources'][$scenario]=$factor['source'];$items[$id]['evidence_fields'][$scenario]=array_keys($factor['evidence']);}
  $items[$id]['recommendation_types'][$scenario]=$factor['recommendation']['type']??null;
  $items[$id]['limitation_present'][$scenario]=is_string($factor['limitation']??null)&&$factor['limitation']!=='';
 }
}
foreach($items as $id=>&$item){
 $measured=[];$sources=[];$hasEvidence=false;
 foreach($item['fixture_statuses'] as $scenario=>$status){
  if($status!=='NOT_MEASURED')$measured[]=$scenario;
  if(isset($item['fixture_sources'][$scenario])){$sources[$scenario]=$item['fixture_sources'][$scenario];if(($item['evidence_fields'][$scenario]??[])!==[])$hasEvidence=true;}
 }
 $item['fixture_observation_status']=$measured?'PARTIAL_FIXTURE_OBSERVATION':'NOT_MEASURED_IN_FIXTURES';
 $item['algorithm_evidence_present']=$hasEvidence;
 $item['full_e2e_certified']=false;
 $item['blocked_gates']=['independent_or_authorized_source_validation','mysql_persist_and_read','tenant_acl_http','billing_and_cost','customer_rendered_view','persisted_recheck'];
}
unset($item);
$summary=['version'=>'v462','canonical_factor_count'=>count($items),'scenarios'=>array_keys($reports),'scenario_counts'=>$scenarioCounts,
 'factors_with_fixture_observations'=>count(array_filter($items,static fn(array $x):bool=>$x['fixture_observation_status']==='PARTIAL_FIXTURE_OBSERVATION')),
 'factors_not_measured_in_any_fixture'=>count(array_filter($items,static fn(array $x):bool=>$x['fixture_observation_status']==='NOT_MEASURED_IN_FIXTURES')),
 'full_e2e_certified'=>0,'all_349_reports_contract_valid'=>true,
 'scope'=>'Local synthetic HTML, a synthetic HTTP_CAPTURE, supplied keyword/text snapshots and in-memory project scope; no external traffic or MySQL writes.',
 'important'=>'Fixture OBSERVED/NEEDS_REVIEW is not factor certification. Every factor remains blocked on persistence, authenticated tenant ACL, billing/cost, client render and persisted recheck; provider-dependent sources are not connected.',
 'factors'=>$items];
$out=sys_get_temp_dir().'/factor-probe-'.bin2hex(random_bytes(8));if(!is_dir($out)&&!mkdir($out,0770,true)&&!is_dir($out))throw new RuntimeException('OUTPUT_DIR');
file_put_contents($out.'/factor_fixture_probe_summary.json',json_encode($summary,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
fwrite(STDERR,"Synthetic results: ".$out.PHP_EOL);
$fp=fopen($out.'/FACTOR_349_FIXTURE_PROBE_MATRIX.csv','wb');if(!$fp)throw new RuntimeException('CSV_OPEN');
fputcsv($fp,['factor_id','category','factor','fixture_observation_status','fixture_statuses_json','fixture_sources_json','evidence_fields_json','recommendation_types_json','limitation_present_json','algorithm_evidence_present','full_e2e_certified','blocked_gates_json'],',','"','');
foreach($items as $item)fputcsv($fp,[$item['factor_id'],$item['category'],$item['factor'],$item['fixture_observation_status'],json_encode($item['fixture_statuses'],JSON_UNESCAPED_UNICODE),json_encode($item['fixture_sources']??[],JSON_UNESCAPED_UNICODE),json_encode($item['evidence_fields']??[],JSON_UNESCAPED_UNICODE),json_encode($item['recommendation_types'],JSON_UNESCAPED_UNICODE),json_encode($item['limitation_present'],JSON_UNESCAPED_UNICODE),$item['algorithm_evidence_present']?'YES':'NO','NO',json_encode($item['blocked_gates'])],',','"','');
fclose($fp);
echo json_encode(array_diff_key($summary,['factors'=>true]),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
