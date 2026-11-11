<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/Analytics.php';require_once __DIR__.'/../AI/GroqImportReceipt.php';require_once __DIR__.'/../Services/LocalDataProcessors.php';require_once __DIR__.'/../Services/LocalAdditionalProcessors.php';
final class Analyses {
 /** Match a supplied entity as a complete Unicode phrase, not inside another word.
  * This remains a literal observation, not semantic endorsement or entity resolution. */
 private static function entityMention(string $answer,string $entity):bool {
  $escaped=preg_quote(trim($entity),'~');
  if($escaped==='')return false;
  $escaped=preg_replace('/\\\s+/u','\\s+', $escaped) ?? $escaped;
  return preg_match('~(?<![\p{L}\p{N}\p{M}_])'.$escaped.'(?![\p{L}\p{N}\p{M}_])~iu',$answer)===1;
 }
 public static function run(string $id,array $d,array $context=[]):array {
  switch($id){
   case 'gsc':case 'gsc_queries':return Analytics::gsc($d);
   case 'ga4':return Analytics::ga4($d);
   case 'cannibalization':return Analytics::cannibalization($d);
   case 'keyword_research':return Analytics::keywords($d);
   case 'keyword_recommendations':
    // Imported observations use the same validated keyword contract as research.
    // Preserve the older URL/topic workflow for callers without imported rows.
    if(array_key_exists('rows',$d)){
     $result=Analytics::keywords($d);
     $result['method'].='; recommendations describe supplied observations only, not independently measured demand or guaranteed growth';
     return $result;
    }
    if(!array_key_exists('url',$d)&&is_string($context['url']??null))$d['url']=$context['url'];
    return \AIVisiory\Services\LocalAdditionalProcessors::run($id,$d)['result'];
   case 'revenue_attribution':return Analytics::attribution($d);
   case 'rank_tracking':
    $at=Input::stamp($d['observed_at']??null);$keyword=Input::text($d['keyword']??null);$location=Input::text($d['location']??null,100);$seen=[];$out=[];
    foreach(Input::rows($d['rows']??null,1000,true) as $r){$url=Input::url($r['url']??null);$p=Input::integer($r['position']??null,1,1000);$key=$p.'|'.$url;if(isset($seen[$key]))throw new \InvalidArgumentException('DUPLICATE_RANK');$seen[$key]=true;$item=['url'=>$url,'position'=>$p];if(array_key_exists('title',$r))$item['title']=Input::text($r['title'],1000,true);if(array_key_exists('snippet',$r))$item['snippet']=Input::text($r['snippet'],3000,true);if(array_key_exists('features',$r)){if(!is_array($r['features'])||!array_is_list($r['features'])||count($r['features'])>50)throw new \InvalidArgumentException('INVALID_SERP_FEATURES');$features=[];foreach($r['features'] as $feature)$features[]=Input::text($feature,100,true);$item['features']=array_values(array_unique($features));}$out[]=$item;}usort($out,static fn($a,$b)=>$a['position']<=>$b['position']);$label=Input::text($d['source_label']??'',120,true);return ['observed_at'=>$at,'keyword'=>$keyword,'location'=>$location,'source_label'=>$label,'observations'=>$out,'metrics'=>['observations'=>count($out),'ranked_urls'=>count(array_unique(array_column($out,'url')))],'method'=>'USER_IMPORTED SERP snapshot; positions, titles, snippets and listed features are user-supplied, not fetched or independently verified; observations count supplied unique position-URL pairs; ranked_urls counts distinct normalized URLs; empty result is not evidence of universal absence'];
   case 'backlinks':
    $at=Input::stamp($d['observed_at']??null);$target=Input::url($d['target_url']??null);$out=[];$seen=[];$domains=[];$follow=0;$nofollow=0;$unknown=0;$anchorsMissing=0;$unknownAnchors=0;
    foreach(Input::rows($d['rows']??null,1000,true) as $r){
     $from=Input::url($r['source_url']??null);$to=Input::url($r['target_url']??null);
     if($to!==$target)throw new \InvalidArgumentException('BACKLINK_TARGET_MISMATCH');
     $key=$from.'|'.$to;if(isset($seen[$key]))throw new \InvalidArgumentException('DUPLICATE_BACKLINK');$seen[$key]=true;
     $relation=$r['nofollow']??null;if($relation!==null&&!is_bool($relation))throw new \InvalidArgumentException('INVALID_NOFOLLOW');
     $domains[strtolower(parse_url($from,PHP_URL_HOST))]=true;$anchor=isset($r['anchor'])?trim(preg_replace('/[\p{Z}\s]+/u',' ',Input::text($r['anchor'],500,true))??''):null;
     if($relation===true)$nofollow++;elseif($relation===false)$follow++;else $unknown++;
     if($anchor===null)$unknownAnchors++;elseif($anchor==='')$anchorsMissing++;
     $out[]=['source_url'=>$from,'target_url'=>$to,'anchor'=>$anchor,'nofollow'=>$relation,'anchor_status'=>$anchor===null?'UNKNOWN':($anchor===''?'EMPTY':'PROVIDED'),'relation_status'=>$relation===null?'UNKNOWN':($relation?'EXPLICIT_NOFOLLOW':'EXPLICIT_FOLLOW')];
    }
    return ['observed_at'=>$at,'target_url'=>$target,'links'=>$out,'metrics'=>['backlinks'=>count($out),'referring_domains'=>count($domains),'follow_links'=>$follow,'nofollow_links'=>$nofollow,'unknown_relation_links'=>$unknown,'empty_anchor_links'=>$anchorsMissing,'unknown_anchor_links'=>$unknownAnchors],'method'=>'Provided unique source-target pairs only; relation counts require explicit boolean nofollow. Missing/null relation remains unknown, never follow. Missing/null anchor remains unknown; explicit Unicode-whitespace-only anchor is empty. No live link, toxicity or authority verification'];
   case 'pagespeed':
    $at=Input::stamp($d['observed_at']??null);$kind=$d['kind']??null;if(!in_array($kind,['field_samples','lab'],true))throw new \InvalidArgumentException('PERFORMANCE_KIND_REQUIRED');$metrics=[];$assessments=[];
    if($kind==='field_samples'){foreach(['lcp_ms'=>[2500,4000],'inp_ms'=>[200,500],'cls'=>[0.1,0.25],'ttfb_ms'=>[800,1800],'fcp_ms'=>[1800,3000]] as $key=>[$good,$poor]){if(!array_key_exists($key,$d))continue;$samples=$d[$key];if(!is_array($samples)||!array_is_list($samples)||!$samples||count($samples)>1000)throw new \InvalidArgumentException('INVALID_SAMPLES');foreach($samples as $v)Input::number($v,$key==='cls'?100:3600000);sort($samples,SORT_NUMERIC);$v=$samples[(int)ceil(.75*count($samples))-1];$metrics[$key]=$v;$assessments[$key]=['p75'=>$v,'sample_count'=>count($samples),'minimum'=>$samples[0],'maximum'=>$samples[count($samples)-1],'thresholds'=>['good_max'=>$good,'poor_above'=>$poor],'band'=>$v<=$good?'good':($v>$poor?'poor':'needs_improvement')];}if(!$metrics)throw new \InvalidArgumentException('NO_PERFORMANCE_SAMPLES');}
    else{$score=Input::number($d['lighthouse_performance']??null,1);$metrics['lighthouse_performance']=$score;$assessments['lighthouse_performance']=['score'=>$score,'scale'=>'0_to_1','band'=>$score>=0.9?'good':($score>=0.5?'needs_improvement':'poor'),'thresholds'=>['good_min'=>0.9,'needs_improvement_min'=>0.5]];}
    return ['observed_at'=>$at,'kind'=>$kind,'metrics'=>$metrics,'assessments'=>$assessments,'method'=>'Nearest-rank p75 of provided samples, with sample range and published assessment thresholds; imported samples are not certified representative CrUX data; lab score is separate from field CWV'];
   case 'mobile':
    $at=Input::stamp($d['observed_at']??null);$w=Input::number($d['viewport_width']??null,10000);$body=Input::number($d['content_width']??null,100000);if($w<1)throw new \InvalidArgumentException('INVALID_VIEWPORT');return ['observed_at'=>$at,'metrics'=>['viewport_width'=>$w,'content_width'=>$body,'horizontal_overflow'=>$body>$w],'method'=>'Provided rendered width observation only; no browser executed by server'];
   case 'competitor_analysis':case 'content_gaps':
    $period=Input::period($d);$sets=Input::rows($d['pages']??null,25);$out=[];$seen=[];$own=null;$union=[];
    foreach($sets as $p){$url=Input::url($p['url']??null);if(isset($seen[$url]))throw new \InvalidArgumentException('DUPLICATE_COMPETITOR');$seen[$url]=true;$terms=$p['keywords']??null;if(!is_array($terms)||!array_is_list($terms)||count($terms)>500)throw new \InvalidArgumentException('INVALID_KEYWORDS');$map=[];foreach($terms as $q)$map[Input::key(Input::text($q))]=true;$out[$url]=array_keys($map);if($url===($context['url']??null))$own=$map;else$union+=$map;}
    if($own===null||count($sets)<2)throw new \InvalidArgumentException('OWN_AND_COMPETITOR_EVIDENCE_REQUIRED');$gaps=array_values(array_diff(array_keys($union),array_keys($own)));
    // Rank only by occurrence across independently supplied competitor pages.
    // This is evidence coverage, not keyword volume, ranking difficulty or demand.
    $evidence=[];$competitorCount=count($out)-1;
    foreach($gaps as $term){$urls=[];foreach($out as $pageUrl=>$terms){if($pageUrl===($context['url']??null))continue;if(in_array($term,$terms,true))$urls[]=$pageUrl;}
      $evidence[]=['keyword'=>$term,'competitor_pages'=>count($urls),'competitor_coverage_percent'=>$competitorCount>0?round(count($urls)*100/$competitorCount,2):0,'evidence_urls'=>$urls];
    }
    usort($evidence,static fn(array $a,array $b):int=>($b['competitor_pages']<=>$a['competitor_pages'])?:strcmp($a['keyword'],$b['keyword']));
    return ['period'=>$period,'pages'=>$out,'gaps'=>$gaps,'gap_evidence'=>$evidence,'metrics'=>['pages'=>count($out),'competitor_pages'=>$competitorCount,'missing_terms'=>count($gaps)],'method'=>'Set difference of supplied keyword evidence; gap_evidence counts distinct competitor pages only; no inferred demand, relevance or semantic completeness'];
   case 'ai_mentions':
    $entity=Input::text($d['entity']??null,200);$out=[];$mentions=0;$citations=0;$seen=[];
    foreach(Input::rows($d['responses']??null,100,true) as $r){$provider=Input::text($r['provider']??null,80);$model=Input::text($r['model']??null,100);$at=Input::stamp($r['observed_at']??null);$prompt=Input::text($r['prompt']??null,2000);$answer=Input::text($r['answer']??null,20000);$key=hash('sha256',json_encode([$provider,$model,$at,$prompt,$answer]));if(isset($seen[$key]))throw new \InvalidArgumentException('DUPLICATE_AI_OBSERVATION');$seen[$key]=true;$found=self::entityMention($answer,$entity);$urls=$r['citations']??[];if(!is_array($urls)||!array_is_list($urls)||count($urls)>50)throw new \InvalidArgumentException('INVALID_CITATIONS');$normalized=[];foreach($urls as $u)$normalized[]=Input::url($u);$normalized=array_values(array_unique($normalized));$mentions+=(int)$found;$citations+=count($normalized);$out[]=['provider'=>$provider,'model'=>$model,'observed_at'=>$at,'prompt_sha256'=>hash('sha256',$prompt),'answer_sha256'=>hash('sha256',$answer),'entity_text_match'=>$found,'citations'=>$normalized,'citation_hosts'=>array_values(array_unique(array_map(static fn(string $url):string=>strtolower((string)parse_url($url,PHP_URL_HOST)),$normalized)))];}
    return ['entity'=>$entity,'observations'=>$out,'metrics'=>['observations'=>count($out),'entity_matches'=>$mentions,'listed_citations'=>$citations,'responses_with_citations'=>count(array_filter($out,static fn(array $r):bool=>count($r['citations'])>0)),'entity_match_rate_percent'=>$out?round($mentions*100/count($out),2):null],'method'=>'Literal Unicode-boundary entity matching in supplied answers; rate describes only supplied response sample; citation list is supplied, not independently fetched or semantic endorsement'];
   case 'search_intent':case 'ai_page_analysis':
    $at=Input::stamp($d['observed_at']??null);$provider=Input::text($d['provider']??null,80);$model=Input::text($d['model']??null,100);$facts=Input::rows($d['facts']??null,100);$ids=[];foreach($facts as $f){$key=Input::text($f['id']??null,64);if(isset($ids[$key]))throw new \InvalidArgumentException('DUPLICATE_FACT');$ids[$key]=Input::text($f['observation']??null,2000);}$out=[];
    foreach(Input::rows($d['suggestions']??null,100,true) as $s){$refs=$s['fact_ids']??null;if(!is_array($refs)||!array_is_list($refs)||!$refs||count($refs)>20)throw new \InvalidArgumentException('FACT_REFERENCES_REQUIRED');foreach($refs as $ref)if(!is_string($ref)||!isset($ids[$ref]))throw new \InvalidArgumentException('UNKNOWN_FACT_REFERENCE');$draft=Input::text($s['suggested_content']??null,8000);if(preg_match('/<script\b|\s+on[a-z]+\s*=|javascript\s*:/i',$draft))throw new \InvalidArgumentException('UNSAFE_AI_DRAFT');$out[]=['problem'=>Input::text($s['problem']??null,2000),'suggested_content'=>$draft,'fact_ids'=>$refs];}
    return ['groq_import_receipt'=>\AIVisiory\AI\GroqImportReceipt::validate($d,$id),'observed_at'=>$at,'provider'=>$provider,'model'=>$model,'facts'=>$ids,'suggestions'=>$out,'metrics'=>['reviewable_suggestions'=>count($out)],'method'=>'Validated imported model output with known fact references; truth not independently verified, no model called, never applied automatically'];
   case 'monitoring':
    $at=Input::stamp($d['observed_at']??null);$readings=$d['readings']??null;if(!is_array($readings)||($readings!==[]&&array_is_list($readings)))throw new \InvalidArgumentException('INVALID_READINGS');$normalized=[];foreach($readings as $k=>$v){$metricKey=Input::text($k,64);Input::number($v);if(array_key_exists($metricKey,$normalized))throw new \InvalidArgumentException('DUPLICATE_READING');$normalized[$metricKey]=$v;}$readings=$normalized;$alerts=[];$seen=[];$evaluated=0;$unmeasured=[];
    foreach(Input::rows($d['rules']??null,100) as $r){$key=Input::text($r['id']??null,64);if(isset($seen[$key]))throw new \InvalidArgumentException('DUPLICATE_RULE');$seen[$key]=true;$metric=Input::text($r['metric']??null,64);$op=$r['operator']??null;if(!in_array($op,['lt','gt'],true))throw new \InvalidArgumentException('INVALID_OPERATOR');$threshold=Input::number($r['threshold']??null);if(!array_key_exists($metric,$readings)){$unmeasured[]=$key;continue;}$evaluated++;$actual=$readings[$metric];if($op==='lt'?$actual<$threshold:$actual>$threshold)$alerts[]=['rule_id'=>$key,'metric'=>$metric,'value'=>$actual,'threshold'=>$threshold,'operator'=>$op,'observed_at'=>$at];}
    return ['status'=>$evaluated===0?'NEEDS_DATA':'PARTIAL','observed_at'=>$at,'alerts'=>$alerts,'not_measured_rules'=>$unmeasured,'metrics'=>['rules_configured'=>count($seen),'rules_evaluated'=>$evaluated,'alerts'=>$evaluated>0?count($alerts):null],'method'=>'Actual supplied-reading rule evaluation; alerts durable, SMTP delivery and automatic remote collection not implied'];
   case 'history':return ['records'=>$context['records']??throw new \LogicException('PROJECT_HISTORY_REQUIRED'),'metrics'=>['records'=>count($context['records'])],'method'=>'Authorized server-side saved-run slice; not all-time total'];
   case 'reports':return ['report'=>$context['report']??throw new \LogicException('PROJECT_REPORT_REQUIRED'),'metrics'=>['exported_reports'=>1],'method'=>'Authorized persisted report, PDF generated by authenticated export endpoint'];
   case 'seo_copilot':
    $intent=$d['intent']??'priorities';if(!in_array($intent,['priorities','critical','summary'],true))return ['status'=>'NEEDS_CONNECTION','metrics'=>[],'reason'=>'Free-form AI assistance requires a configured model; supported local intents:priorities,critical,summary'];$report=$context['report']??throw new \LogicException('PROJECT_REPORT_REQUIRED');$recs=$report['result']['recommendations']??[];if($intent==='critical')$recs=array_values(array_filter($recs,static fn($r)=>$r['priority']==='P0'));$items=[];foreach(array_slice($recs,0,20) as $r)$items[]=['recommendation_id'=>$r['recommendation_id'],'priority'=>$r['priority'],'problem'=>$r['problem'],'recommended_fix'=>$r['recommended_fix']];return ['intent'=>$intent,'report_id'=>(int)$report['id'],'answers'=>$items,'metrics'=>['referenced_actions'=>count($items)],'method'=>'Deterministic assistant over authorized report evidence; no generative model or invented actions'];
   default:
    if(in_array($id,\AIVisiory\Services\LocalDataProcessors::SUPPORTED,true))return \AIVisiory\Services\LocalDataProcessors::run($id,$d)['result'];
    if($id==='conversion_opportunities')return \AIVisiory\Services\LocalAdditionalProcessors::run($id,$d)['result'];
  }
  throw new \InvalidArgumentException('UNSUPPORTED_SERVICE_PATH');
 }
}
