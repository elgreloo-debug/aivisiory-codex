<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\Executor as E;
$f=json_decode(file_get_contents(__DIR__.'/fixtures/service_inputs_v276.json'),true);$context=['url'=>$f['url']];$rows=[];
function reject517(callable $call,string $label):string{try{$call();}catch(InvalidArgumentException|LogicException $e){return $e->getMessage();}throw new RuntimeException('Accepted invalid case '.$label);}
foreach(json_decode(file_get_contents(__DIR__.'/../config/services.json'),true) as $def){
 $id=$def['id'];$d=$f['inputs'][$id];$c=$context;$expect=null;
 if(isset($d['html'])){$d['html']=42;$expect='INVALID_HTML';}
 else switch($id){
 case 'gsc':case 'gsc_queries':case 'cannibalization':$d['rows'][0]['clicks']=101;$expect=null;break;
 case 'ga4':$d['rows'][0]['sessions']=-1;break;
 case 'keyword_research':case 'keyword_recommendations':$d['rows'][0]['volume']=-1;break;
 case 'rank_tracking':$d['rows'][0]['position']=0;break;
 case 'competitor_analysis':case 'content_gaps':$d['pages'][1]['url']=$d['pages'][0]['url'];$expect='DUPLICATE_COMPETITOR';break;
 case 'ai_page_analysis':case 'search_intent':$d['suggestions'][0]['fact_ids']=['unknown'];$expect='UNKNOWN_FACT_REFERENCE';break;
 case 'ai_mentions':$d['responses'][]=$d['responses'][0];$expect='DUPLICATE_AI_OBSERVATION';break;
 case 'pagespeed':$d['lcp_ms']=[-1];break;
 case 'mobile':$d['viewport_width']=0;break;
 case 'backlinks':$d['rows'][0]['source_url']='javascript:alert(1)';break;
 case 'ctr_opportunities':case 'ranking_opportunities':$d['gsc_metrics'][0]['clicks']=-1;break;
 case 'conversion_opportunities':$d['ga4']['sessions']=-1;break;
 case 'decline_detection':case 'growth_opportunities':$d['history'][0]['date']='2026-02-30';break;
 case 'action_plan':$d['findings'][0]['severity']='invented';break;
 case 'post_fix_impact':$d['ga4']['sessions']=-1;break;
 case 'monitoring':$d['rules'][0]['operator']='execute';$expect='INVALID_OPERATOR';break;
 case 'history':$expect='PROJECT_HISTORY_REQUIRED';break;
 case 'reports':$expect='PROJECT_REPORT_REQUIRED';break;
 case 'seo_copilot':$d['intent']='summary';$expect='PROJECT_REPORT_REQUIRED';break;
 default:throw new RuntimeException('No adverse oracle '.$id);
 }
 $error=reject517(fn()=>E::run($id,$d,1,'en',$c),$id);if($expect!==null&&$error!==$expect)throw new RuntimeException($id.' unexpected rejection '.$error);
 $limit=reject517(fn()=>E::run($id,['oversized'=>str_repeat('x',1048577)],1,'en',$context),$id.' size');
 $rows[]=['service'=>$id,'malformed_or_missing_authorized_source'=>$error,'oversized_input'=>$limit,'scope'=>'Bounded negative branch; not exhaustive provider acceptance'];
}
file_put_contents(__DIR__.'/../verification/v517/service-adverse.json',json_encode(['services'=>$rows],JSON_PRETTY_PRINT));echo 'PASS '.count($rows)." service-specific adverse branches and35 oversized inputs\n";
