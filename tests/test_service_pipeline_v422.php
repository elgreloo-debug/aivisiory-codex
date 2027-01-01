<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
use AIVisiory\ServiceWorkbench\Executor;
use AIVisiory\ServiceWorkbench\View;
$root=dirname(__DIR__);
$services=json_decode(file_get_contents($root.'/config/services.json'),true,512,JSON_THROW_ON_ERROR);
$period=['start'=>'2026-10-01','end'=>'2026-10-07'];
$at='2026-10-02T12:00:00Z';$url='https://example.org/a';$other='https://example.org/b';
$gscRow=['date'=>'2026-10-02','query'=>'seo audit','url'=>$url,'clicks'=>5,'impressions'=>100,'position'=>8];
$cases=[
 'gsc'=>[$period+['rows'=>[$gscRow]],'metrics.clicks',5],
 'gsc_queries'=>[$period+['rows'=>[$gscRow]],'metrics.impressions',100],
 'ga4'=>[$period+['currency'=>'USD','rows'=>[['date'=>'2026-10-02','url'=>$url,'channel'=>'organic','sessions'=>10,'converted_sessions'=>2,'conversions'=>3,'revenue_cents'=>1200]]],'metrics.sessions',10],
 'rank_tracking'=>[['observed_at'=>$at,'keyword'=>'seo audit','location'=>'Kyiv','rows'=>[['url'=>$url,'position'=>4]]],'metrics.observations',1],
 'pagespeed'=>[['observed_at'=>$at,'kind'=>'field_samples','lcp_ms'=>[2000,2500,4000,5000]],'metrics.lcp_ms',4000],
 'mobile'=>[['observed_at'=>$at,'viewport_width'=>390,'content_width'=>430],'metrics.horizontal_overflow',true],
 'backlinks'=>[['observed_at'=>$at,'target_url'=>$url,'rows'=>[['source_url'=>'https://external.org/a','target_url'=>$url,'anchor'=>'example','nofollow'=>false]]],'metrics.referring_domains',1],
 'keyword_recommendations'=>[$period+['rows'=>[['keyword'=>'seo audit','volume'=>120,'difficulty'=>32,'intent'=>'informational']]],'metrics.keywords',1],
 'competitor_analysis'=>[$period+['pages'=>[['url'=>$url,'keywords'=>['seo'] ],['url'=>$other,'keywords'=>['seo','audit']]]],'metrics.missing_terms',1],
 'content_gaps'=>[$period+['pages'=>[['url'=>$url,'keywords'=>['seo'] ],['url'=>$other,'keywords'=>['seo','audit']]]],'metrics.missing_terms',1],
 'ai_mentions'=>[['entity'=>'Example Brand','responses'=>[['provider'=>'import','model'=>'sample','observed_at'=>$at,'prompt'=>'example brand','answer'=>'Example Brand is cited.','citations'=>[$url]]]],'metrics.entity_matches',1],
 'search_intent'=>[['observed_at'=>$at,'provider'=>'import','model'=>'sample','facts'=>[['id'=>'f1','observation'=>'User-provided fact']],'suggestions'=>[['problem'=>'Missing information','suggested_content'=>'Provide details','fact_ids'=>['f1']]]],'metrics.reviewable_suggestions',1],
 'ai_page_analysis'=>[['observed_at'=>$at,'provider'=>'import','model'=>'sample','facts'=>[['id'=>'f1','observation'=>'User-provided fact']],'suggestions'=>[['problem'=>'Missing information','suggested_content'=>'Provide details','fact_ids'=>['f1']]]],'metrics.reviewable_suggestions',1],
 'monitoring'=>[['observed_at'=>$at,'readings'=>['ctr'=>0.01],'rules'=>[['id'=>'low_ctr','metric'=>'ctr','operator'=>'lt','threshold'=>0.02]]],'metrics.alerts',1],
];
// Additional curated offline fixtures exercise actual processing rather than only the registry.
$history=[['date'=>'2026-10-01','value'=>100],['date'=>'2026-10-02','value'=>70]];
$gscMetrics=[['query'=>'seo audit','clicks'=>1,'impressions'=>200,'position'=>7]];
// HTML-driven services have real supplied-HTML fixtures. A missing DOM extension is
// explicitly recorded as an environment block, not as an uncovered service.
$html='<html><head><title>Example audit</title><meta name="description" content="An example SEO page"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body><h1>Example audit</h1><p>Useful content for a local analysis.</p><a href="/b">Related page</a><img src="/image.png" alt="Illustration"></body></html>';
foreach(['page_seo','technical_seo','metadata','content','geo_readiness','schema','images','internal_links','broken_links','indexability','robots_sitemap','fix_verification'] as $htmlService){
 $cases[$htmlService]=[['url'=>$url,'html'=>$html],'metrics.checks',null];
}
$cases += [
 'keyword_research'=>[$period+['rows'=>[['keyword'=>'seo audit','volume'=>120,'difficulty'=>32,'intent'=>'informational']]],'metrics.keywords',1],
 'cannibalization'=>[$period+['rows'=>[$gscRow]],'metrics.queries_with_multiple_pages',0],
 'revenue_attribution'=>[$period+['currency'=>'USD','orders'=>[['id'=>'order1','occurred_at'=>$at,'revenue_cents'=>1200,'touchpoints'=>[['id'=>'touch1','occurred_at'=>'2026-10-01T12:00:00Z','url'=>$url,'channel'=>'organic']]]]],'metrics.revenue_cents',1200],
 'ctr_opportunities'=>[['gsc_metrics'=>$gscMetrics],'metrics.opportunities',null],
 'ranking_opportunities'=>[['gsc_metrics'=>$gscMetrics],'metrics.opportunities',null],
 'decline_detection'=>[['history'=>$history],'metrics.alerts',null],
 'growth_opportunities'=>[['history'=>$history,'keywords'=>['seo audit']],'metrics.keyword_count',null],
 'action_plan'=>[['findings'=>[['code'=>'MISSING_TITLE','severity'=>'critical']]],'metrics.count',null],
 'conversion_opportunities'=>[['gsc'=>['clicks'=>10,'impressions'=>100],'ga4'=>['sessions'=>200,'conversions'=>0,'converted_sessions'=>0]],'metrics.ga4_sessions',200.0],
 'post_fix_impact'=>[['baseline'=>['gsc'=>['clicks'=>10,'impressions'=>100],'ga4'=>['sessions'=>20,'conversions'=>2]],'gsc'=>['clicks'=>12,'impressions'=>110],'ga4'=>['sessions'=>25,'conversions'=>3]],'metrics.gsc.clicks',null],
 'history'=>[['requested'=>true],'metrics.records',1],
 'reports'=>[['requested'=>true],'metrics.exported_reports',1],
];
$baselineResult=Executor::run('page_seo',['url'=>$url,'html'=>$html],1,'ru',['url'=>$url]);
$contextOverrides=[
 'history'=>['records'=>[['id'=>1,'service'=>'gsc']]],
 'reports'=>['report'=>['id'=>1,'result'=>[]]],
 // fix_verification is a comparison workflow; provide an actual prior analyzer result
 // as the persisted baseline instead of treating its required report as optional.
 'fix_verification'=>['url'=>$url,'report'=>['id'=>1,'result'=>$baselineResult]],
];
$report=[];$fail=[];
function verifyPipeline(array $result,string $id):array {
 $errors=[];
 foreach(['service','project_id','source','status','metrics','metric_provenance','checks','recommendations','detail','billing_status','limits'] as $key)if(!array_key_exists($key,$result))$errors[]='MISSING_'.$key;
 if(($result['service']??null)!==$id)$errors[]='WRONG_SERVICE';
 if(($result['billing_status']??null)!=='NOT_BILLABLE')$errors[]='UNEXPECTED_BILLING';
 foreach($result['metrics']??[] as $key=>$value){
  if(is_array($value))continue;
  $p=$result['metric_provenance'][$key]??null;
  if(!is_array($p)||!array_key_exists('value',$p)||$p['value']!==$value||empty($p['source'])||empty($p['reliability'])||!isset($p['period']))$errors[]='METRIC_PROVENANCE_'.$key;
 }
 foreach($result['checks']??[] as $i=>$check){
  if(!is_array($check)||empty($check['code'])||empty($check['evidence'])||empty($check['source']))$errors[]='CHECK_EVIDENCE_'.$i;
 }
 foreach($result['recommendations']??[] as $i=>$rec){
  if(!is_array($rec)||empty($rec['recommendation_id'])||empty($rec['priority'])||empty($rec['evidence'])||empty($rec['recommended_fix']))$errors[]='RECOMMENDATION_TRACE_'.$i;
 }
 return $errors;
}

foreach($services as $s){
 $id=$s['id'];$row=['service'=>$id,'positive'=>'NOT_COVERED','negative'=>'NOT_COVERED','method'=>'NO_POSITIVE_FIXTURE'];
 if(isset($cases[$id])){
  [$input,$path,$expected]=$cases[$id];$ctx=($contextOverrides[$id]??[])+(in_array($id,['content_gaps','competitor_analysis'],true)?['url'=>$url]:[]);
  try{$result=Executor::run($id,$input,1,'ru',$ctx);$actual=$result;foreach(explode('.',$path) as $key)$actual=$actual[$key]??null;
   if($expected!==null&&$actual!==$expected)throw new RuntimeException('MISMATCH '.json_encode(['expected'=>$expected,'actual'=>$actual]));
   if(($result['billing_status']??null)!=='NOT_BILLABLE'||($result['project_id']??null)!==1)throw new RuntimeException('CONTRACT_MISMATCH');
   $pipelineErrors=verifyPipeline($result,$id);
   if($pipelineErrors)throw new RuntimeException('PIPELINE_'.implode(',',$pipelineErrors));
   foreach(['en','ru','ua'] as $lang){
    $translated=$lang==='ru'?$result:Executor::run($id,$input,1,$lang,$ctx);
    $rendered=View::render(['id'=>1,'result'=>$translated],$lang);
    $labels=\AIVisiory\ServiceWorkbench\Text::get($lang);
    $source=\AIVisiory\ServiceWorkbench\Text::source($translated['source'],$lang);
    $escape=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    foreach([$labels['report'].' #1',$labels['source'].': '.$source,$labels['recheck']] as $marker)
     if($marker===''||!str_contains($rendered,$escape($marker)))throw new RuntimeException('CLIENT_REPORT_RENDER_MISSING_'.$lang.'_'.$marker);
    $expectedCount=count($translated['recommendations']);
    $pageLabels=\AIVisiory\ServiceWorkbench\ServicePageCopy::labels($lang);
    $headingHtml='<h4>'.$escape($labels['recommendations'].' · '.$pageLabels['recommendations']).'</h4>';
    $emptyHtml='<p>'.$escape($pageLabels['no_recs']).'</p>';
    // Navigation attaches IDs to the recommendation elements. Count nodes, not an exact opening tag.
    $document=new DOMDocument();
    if(!@$document->loadHTML('<?xml encoding="UTF-8">'.$rendered,LIBXML_NONET))throw new RuntimeException('REPORT_DOM_'.$lang);
    $xpath=new DOMXPath($document);
    $recommendations=$xpath->query('//details[contains(concat(" ", normalize-space(@class), " "), " recommendation ")]');
    if($id==='fix_verification'){
     foreach($recommendations as $index=>$node)
      if($node->getAttribute('id')!=='verification-task-'.$index)throw new RuntimeException('RECOMMENDATION_TARGET_'.$lang);
     foreach($xpath->query('//*[@id="saved-verification"]//a[starts-with(@href,"#verification-task-")]') as $link){
      $target=$document->getElementById(substr($link->getAttribute('href'),1));
      if(!$target||$target->nodeName!=='details'||$target->getAttribute('class')!=='recommendation')
       throw new RuntimeException('BROKEN_RECOMMENDATION_LINK_'.$lang);
     }
    }
    if($recommendations->length!==$expectedCount
       ||substr_count($rendered,$headingHtml)!==1
       ||substr_count($rendered,$emptyHtml)!==($expectedCount===0?1:0))
     throw new RuntimeException('CLIENT_RECOMMENDATION_COUNT_'.$lang);
    $presented=\AIVisiory\ServiceWorkbench\GrowthPresentation::localize($translated,$lang);
    if(in_array($id,['ctr_opportunities','ranking_opportunities'],true)){
     $heading=match($lang){
      'ru'=>$id==='ctr_opportunities'?'Низкий CTR':'Диапазон позиций',
      'ua'=>$id==='ctr_opportunities'?'Низький CTR':'Діапазон позицій',
      default=>$id==='ctr_opportunities'?'Low CTR':'Ranking range',
     };
     if($expectedCount!==1||!str_contains($rendered,$heading)||!str_contains($rendered,'seo audit · CTR 0.5% · #7'))
      throw new RuntimeException('GROWTH_QUERY_EVIDENCE_'.$lang);
    }
    foreach($presented['recommendations'] as $recommendation)
     foreach(['problem','recommended_fix'] as $field)
      if(!str_contains($rendered,$escape($recommendation[$field])))throw new RuntimeException('CLIENT_RECOMMENDATION_NOT_RENDERED_'.$lang.'_'.$field);
    foreach($translated['limits'] as $limit)
     if(!str_contains($rendered,$escape($limit)))throw new RuntimeException('CLIENT_LIMIT_NOT_RENDERED_'.$lang);
   }
   $row['pipeline']=['input'=>'CURATED_FIXTURE','analysis'=>'EXECUTED','metric_provenance'=>'VALIDATED','checks'=>count($result['checks']),'recommendations'=>count($result['recommendations']),'report'=>'EXECUTOR_RESULT_VALIDATED','php_client_report_render'=>'PASS','browser_e2e'=>'NOT_TESTED','report_export'=>'NOT_TESTED'];
   $row['positive']='PASS';$row['method']=isset($input['html'])?'CURATED_SUPPLIED_HTML':'CURATED_SUPPLIED_DATA';$row['observed_value']=$actual;$row['result_status']=$result['status'];
  }catch(Throwable $e){$row['positive']=((!function_exists('mb_strtolower')&&str_contains($e->getMessage(),'mb_strtolower'))||(!class_exists('DOMDocument')&&(str_contains($e->getMessage(),'DOMDocument')||str_contains($e->getMessage(),'DOMXPath')||str_contains($e->getMessage(),'PHP_DOM_EXTENSION_REQUIRED'))))?'BLOCKED_ENV':'FAIL';$row['error']=get_class($e).': '.$e->getMessage();if($row['positive']==='BLOCKED_ENV')$row['method']=isset($input['html'])?'HTML_FIXTURE_BLOCKED_ENV':'DATA_FIXTURE_BLOCKED_ENV';if($row['positive']==='FAIL')$fail[]=$id.':positive';}
 }
 // Every service must reject an invalid project before any provider/DOM processing.
 try{Executor::run($id,[],0,'ru');$row['negative']='FAIL';$fail[]=$id.':negative';}
 catch(InvalidArgumentException $e){$row['negative']=$e->getMessage()==='INVALID_PROJECT'?'PASS':'FAIL';if($row['negative']==='FAIL')$fail[]=$id.':negative:'.$e->getMessage();}
 catch(Throwable $e){$row['negative']='FAIL';$fail[]=$id.':negative:'.get_class($e);}
 // For every curated fixture, ensure a wrong project ID is rejected before processing.
 // Also reject an oversized payload, independently of service-specific validation.
 if(isset($cases[$id])){
  try{Executor::run($id,['payload'=>str_repeat('x',1048577)],1,'ru');$row['oversize']='FAIL';$fail[]=$id.':oversize';}
  catch(InvalidArgumentException $e){$row['oversize']=$e->getMessage()==='INPUT_TOO_LARGE'?'PASS':'FAIL';if($row['oversize']==='FAIL')$fail[]=$id.':oversize:'.$e->getMessage();}
  catch(Throwable $e){$row['oversize']='FAIL';$fail[]=$id.':oversize:'.get_class($e);}
 }
 $report[]=$row;
}
$summary=['services'=>count($report),'pipeline_validated'=>count(array_filter($report,fn($r)=>isset($r['pipeline']))),'positive_pass'=>count(array_filter($report,fn($r)=>$r['positive']==='PASS')),'positive_uncovered'=>count(array_filter($report,fn($r)=>$r['positive']==='NOT_COVERED')),'positive_failed'=>count(array_filter($report,fn($r)=>$r['positive']==='FAIL')),'positive_blocked_env'=>count(array_filter($report,fn($r)=>$r['positive']==='BLOCKED_ENV')),'negative_pass'=>count(array_filter($report,fn($r)=>$r['negative']==='PASS')),'negative_failed'=>count(array_filter($report,fn($r)=>$r['negative']==='FAIL')),'oversize_pass'=>count(array_filter($report,fn($r)=>($r['oversize']??null)==='PASS')),'oversize_failed'=>count(array_filter($report,fn($r)=>($r['oversize']??null)==='FAIL'))];
if (in_array("--report",$argv,true)) {echo json_encode(["summary"=>$summary,"services"=>$report,"failures"=>$fail],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n"; exit($fail?1:0);}
echo json_encode($summary,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";if($fail)exit(1);
