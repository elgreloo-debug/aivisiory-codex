<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\Executor as E;
$f=json_decode(file_get_contents(__DIR__.'/fixtures/service_inputs_v276.json'),true);$inputs=$f['inputs'];$context=['url'=>$f['url']];$base=E::run('page_seo',$inputs['page_seo'],1,'en',$context); // explicit URL is required below
$context['report']=['id'=>1,'created_at'=>'2026-10-26 10:00:00','result'=>$base];$context['records']=[['id'=>1,'service_id'=>'page_seo']];$rows=[];
foreach(json_decode(file_get_contents(__DIR__.'/../config/services.json'),true) as $service){$id=$service['id'];$data=$inputs[$id];$r=E::run($id,$data,1,'en',$context);$m=$r['metrics'];$d=$r['detail'];$check=true;$why='';
 if(isset($data['html'])){
  $rule=match($id){'page_seo','metadata','content'=>'MISSING_DESCRIPTION','images'=>'MISSING_ALT_ATTRIBUTE','internal_links'=>'EMPTY_ANCHORS','schema'=>'SCHEMA_SYNTAX','geo_readiness'=>'H1_COUNT','indexability','technical_seo','robots_sitemap'=>'NOINDEX_META','fix_verification'=>'MISSING_DESCRIPTION','broken_links'=>'BROKEN_LINK_TARGET',default=>throw new RuntimeException('unreviewed HTML service '.$id)};
  $found=array_values(array_filter($r['checks'],fn($c)=>$c['code']===$rule));$expected=in_array($id,['page_seo','metadata','content','images','fix_verification','broken_links'],true)?'ISSUE':($id==='schema'?'NOT_APPLICABLE':'PASS');$check=count($found)===1&&$found[0]['status']===$expected;$why=$rule.' '.$expected.' from explicit fixture markup/capture';
 }else switch($id){
  case 'gsc':case 'gsc_queries':$check=$m['clicks']===3&&$m['impressions']===150&&abs($m['position']-28/3)<1e-9;$why='2+1 clicks;100+50 impressions; weighted position 28/3';break;
  case 'ga4':$check=$m['sessions']===100&&$m['conversions']===3&&$m['conversion_rate']==.02&&$m['revenue_cents']===12000;$why='100 sessions,2 converted sessions,3 events and12000 minor units';break;
  case 'rank_tracking':$check=$m['ranked_urls']===1&&$d['observations'][0]['position']===8;$why='one supplied URL at position8';break;
  case 'competitor_analysis':case 'content_gaps':$check=$d['gaps']===['brake pads'];$why='competitor set minus own set contains brake pads only';break;
  case 'ai_page_analysis':case 'search_intent':$check=$m['reviewable_suggestions']===1&&$d['suggestions'][0]['fact_ids']===['f1'];$why='one supplied suggestion, grounded in declared fact f1';break;
  case 'ai_mentions':$check=$m['entity_matches']===1;$why='one explicit whole entity mention';break;
  case 'pagespeed':$check=$m['lcp_ms']===4500&&$m['inp_ms']===150&&$m['cls']===.03;$why='third of4 sorted samples is nearest-rank p75';break;
  case 'mobile':$check=$m['horizontal_overflow']===true;$why='700px content exceeds375px viewport';break;
  case 'backlinks':$check=$m['backlinks']===1&&$m['referring_domains']===1&&$m['follow_links']===1;$why='one unique supplied pair/domain,not marked nofollow';break;
  case 'ctr_opportunities':case 'ranking_opportunities':$check=count($d['opportunities'])===1&&$d['opportunities'][0]['ctr_percent']==.1;$why='1/1000 gives0.1% CTR;position8 matches disclosed heuristic';break;
  case 'conversion_opportunities':$check=$m['ga4_sessions']==120&&$m['ga4_conversions']==0&&$m['conversion_rate_percent']==0;$why='120 supplied sessions,zero supplied events';break;
  case 'decline_detection':$check=count($d['alerts'])===1&&$d['alerts'][0]['change_percent']==-50;$why='100 to50 is50% decline';break;
  case 'growth_opportunities':$check=$d['trend']['percent_change']==-50&&$d['keyword_count']===2;$why='declining series,2 distinct supplied keywords';break;
  case 'action_plan':$check=count($d['actions'])===1&&$d['actions'][0]['priority']==='P0';$why='critical supplied finding maps to P0';break;
  case 'post_fix_impact':$check=$m['gsc']['clicks']['absolute_change']==10&&$m['ga4']['sessions']['percent_change']==100&&$d['attribution']==='NOT_ESTABLISHED';$why='10 to20 is+10/+100%; no causal attribution';break;
  case 'history':$check=$m['records']===1;$why='one authorized saved record';break;
  case 'monitoring':$check=$m['rules_evaluated']===1&&$m['alerts']===1&&$d['alerts'][0]['value']===10;$why='reading10 is less than threshold20';break;
  case 'reports':$check=$m['exported_reports']===1&&$d['report']['id']===1;$why='references exact authorized baseline';break;
  case 'keyword_research':case 'keyword_recommendations':$check=$m['keywords']===2&&$m['clusters']===1;$why='two phrases have lexical Jaccard2/3,one connected component';break;
  case 'seo_copilot':$expected=array_slice(array_column($base['recommendations'],'recommendation_id'),0,20);$check=array_column($d['answers'],'recommendation_id')===$expected;$why='answers reference only authorized baseline recommendations';break;
  default:throw new RuntimeException('no semantic oracle '.$id);
 }
 if(!$check)throw new RuntimeException('semantic oracle failed '.$id.':'.$why);
 // Every service rejects a meaningful invalid scope before any computation or persistence.
 try{E::run($id,$data,0,'en',$context);throw new LogicException('invalid scope accepted '.$id);}catch(InvalidArgumentException $e){}
 $rows[]=['service'=>$id,'expected_reason'=>$why,'result'=>'PASS_BOUNDED_SEMANTICS','invalid_scope'=>'REJECTED','full_service_certification'=>false];
}
file_put_contents(__DIR__.'/../verification/v516/service-semantics.json',json_encode(['expected_authoring'=>'Hand-authored arithmetic/set/markup facts from fixture input; no output snapshots generated','services'=>$rows],JSON_PRETTY_PRINT));echo 'PASS '.count($rows)." bounded service semantic oracles\n";
