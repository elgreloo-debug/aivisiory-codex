<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

require_once __DIR__.'/../ServiceWorkbench/Analytics.php';
require_once __DIR__.'/../ServiceWorkbench/Analyses.php';
use AIVisiory\ServiceWorkbench\{Analytics,Analyses,Input,AttributedCount};

/** Bounded measurements, never proof of provider authenticity, site-wide absence or causality. */
final class ImportedFactorMeasurements {
 public const SERVICES=['ga4','backlinks','keyword_research','keyword_recommendations','ai_mentions','cannibalization','ctr_opportunities','ranking_opportunities','mobile'];
 public const VERSION='imported-factor-measurements-20261104';
 public static function build(string $service,array $data):array {
  $items=[];
  $add=static function(string $id,array $evidence,bool $present,string $limitation,bool $review=false)use(&$items):void {
   $items[$id]=['factor_id'=>$id,'status'=>!$present?'NOT_MEASURED':($review?'NEEDS_REVIEW':'OBSERVED'),'source'=>'USER_IMPORTED_DATA','evidence'=>$evidence,'limitation'=>$limitation];
  };
  if($service==='ga4'){
   $g=Analytics::ga4($data);$m=$g['metrics'];$present=count($g['rows'])>0;
   $urlDimension=$data['url_dimension']??null;
   if($urlDimension!==null&&!in_array($urlDimension,['landingPage','landingPagePlusQueryString','pagePath','pagePathPlusQueryString'],true))throw new \InvalidArgumentException('INVALID_URL_DIMENSION');
   $landingScope=in_array($urlDimension,['landingPage','landingPagePlusQueryString'],true);
   $scope=['period'=>$g['period'],'currency'=>$g['currency']];
   $limit='Supplied GA4 rows, single currency and supplied date range only; property, timezone, completeness, revenue definition and attribution are unverified. No causal claim.';
   $add('H25',$scope+['sessions'=>$m['sessions'],'converted_sessions'=>$m['converted_sessions'],'session_conversion_rate'=>$m['conversion_rate']],$present&&$m['conversion_rate']!==null,$limit.' Converted sessions must be explicitly supplied on every row; event counts are not converted sessions.');
   $add('H27',$scope+['sessions'=>$m['sessions'],'revenue_cents'=>$m['revenue_cents'],'revenue_minor_units_per_session'=>$m['sessions']?$m['revenue_cents']/$m['sessions']:null],$present&&$m['sessions']>0,$limit.' Signed minor units divided by sessions; no currency conversion or order-value inference.');
   foreach(['H31','O13'] as $id)$add($id,$scope+['revenue_cents'=>$present?$m['revenue_cents']:null],$present,$limit.' Signed supplied net revenue; no profit, tax or accounting reconciliation inferred.');
   $pages=[];
   foreach($g['rows'] as $row){
    $page=&$pages[$row['url']];
    $page??=['sessions'=>0,'converted_sessions'=>0,'conversions'=>0,'revenue_cents'=>0];
    $page['sessions']+=$row['sessions'];$page['revenue_cents']+=$row['revenue_cents'];
    $page['conversions']=AttributedCount::add($page['conversions'],$row['conversions']);
    if($row['converted_sessions']===null)$page['converted_sessions']=null;
    elseif($page['converted_sessions']!==null)$page['converted_sessions']+=$row['converted_sessions'];
    unset($page);
   }
   ksort($pages,SORT_STRING);
   foreach($pages as &$page)$page['session_conversion_rate']=$page['sessions']&&$page['converted_sessions']!==null?$page['converted_sessions']/$page['sessions']:null;
   unset($page);
   $add('O11',$scope+['url_dimension'=>$urlDimension,'pages'=>$pages],$present&&$landingScope,$limit.' A declared landingPage or landingPagePlusQueryString dimension is required; an unlabelled URL or pagePath does not establish landing-page scope.');
  }elseif($service==='backlinks'){
   $g=Analyses::run($service,$data);$present=count($g['links'])>0;$hosts=[];$anchors=[];
   foreach($g['links'] as $link){$host=strtolower((string)parse_url($link['source_url'],PHP_URL_HOST));$hosts[$host]=($hosts[$host]??0)+1;if($link['anchor']!==null){$anchor=Input::key($link['anchor']);$anchors[$anchor]=($anchors[$anchor]??0)+1;}}
   ksort($hosts,SORT_STRING);ksort($anchors,SORT_STRING);
   $scope=['observed_at'=>$g['observed_at'],'target_url'=>$g['target_url']];
   $limit='Supplied unique source-target pairs only; links are not fetched. Hostnames, including subdomains, are counted separately; no registrable-domain, authority, toxicity or quality inference.';
   $add('F01',$scope+['backlinks'=>$g['metrics']['backlinks'],'follow_links'=>$g['metrics']['follow_links'],'nofollow_links'=>$g['metrics']['nofollow_links'],'unknown_relation_links'=>$g['metrics']['unknown_relation_links']],$present,$limit.' Missing/null nofollow remains explicitly unknown and is not counted as follow.');
   $add('F02',$scope+['referring_hosts'=>$hosts,'distinct_referring_hosts'=>count($hosts)],$present,$limit);
   // Compare user-declared labels in one vocabulary only. Never infer a topic from a URL or anchor.
   $same=0;$different=0;$missing=0;$declared=false;$targetTopic=null;
   foreach($data['rows'] as $row){
    $topics=[];
    foreach(['source_topic','target_topic'] as $field){
     if(array_key_exists($field,$row))$declared=true;
     $label=$row[$field]??null;
     $key=$label===null?'':Input::key(Input::text($label,120,true));
     if($key!==''&&(!preg_match('/[\p{L}\p{N}]/u',$key)||preg_match('/[\p{Cc}\p{Cf}]/u',$key)))throw new \InvalidArgumentException('INVALID_TEXT');
     $topics[]=$key;
    }
    [$from,$to]=$topics;
    if($to!==''){
     if($targetTopic!==null&&$targetTopic!==$to)throw new \InvalidArgumentException('INVALID_REQUEST');
     $targetTopic=$to;
    }
    if($from===''||$to==='')$missing++;
    elseif($from===$to)$same++;
    else $different++;
   }
   if($declared)$add('F03',$scope+['topic_matches'=>$same,'topic_differences'=>$different,'topic_unknown'=>$missing],
    $same+$different>0,'Exact declared topic labels only. Page content, relevance and ranking impact are unverified.',
    $different>0||$missing>0);
   // Independent review reasons may overlap. Neither follow nor nofollow implies quality.
   $reasons=['same_host_links'=>0,'blank_anchor'=>0,'missing_anchor'=>0,'missing_relation'=>0];
   $reviewed=0;
   $host=strtolower(parse_url($g['target_url'],PHP_URL_HOST));
   foreach($g['links'] as $link){
    $flags=['same_host_links'=>strtolower(parse_url($link['source_url'],PHP_URL_HOST))===$host,
     'blank_anchor'=>$link['anchor_status']==='EMPTY','missing_anchor'=>$link['anchor_status']==='UNKNOWN',
     'missing_relation'=>$link['relation_status']==='UNKNOWN'];
    if(in_array(true,$flags,true))$reviewed++;
    foreach($flags as $flag=>$on)if($on)$reasons[$flag]++;
   }
   $add('F04',$scope+['review_pairs'=>$reviewed]+$reasons,$present,
    'Review indicators may overlap. No quality score, toxicity, authority or live link verification.',$reviewed>0);
   $add('F05',$scope+['anchor_counts'=>$anchors,'distinct_anchor_labels'=>count($anchors),'unknown_anchor_links'=>$g['metrics']['unknown_anchor_links']],$present&&count($anchors)>0,$limit.' Case/whitespace-normalized known anchors only; explicit empty labels differ from missing/null anchors; no naturalness or relevance score.');
   // The same pair may contribute to both signals, never twice to one signal.
   $byAnchor=[];$byHost=[];$eligible=0;
   foreach($g['links'] as $link){
    $source=strtolower(parse_url($link['source_url'],PHP_URL_HOST));
    if($source===$host||$link['anchor_status']!=='PROVIDED')continue;
    $key=Input::key($link['anchor']);
    $byAnchor[$key][$source]=($byAnchor[$key][$source]??0)+1;
    $byHost[$source]=($byHost[$source]??0)+1;
    $eligible++;
   }
   $within=0;$across=0;
   foreach($byAnchor as $counts){
    foreach($counts as $count)if($count>=2)$within+=$count;
    if(count($counts)>=2)$across+=array_sum($counts);
   }
   $sample=$scope+['eligible_pairs'=>$eligible,'eligible_hosts'=>count($byHost)];
   $comparable=$eligible>count($byHost);
   $add('F09',$sample+['within_host_pairs'=>$comparable?$within:null],$comparable,
    $limit.' Nonempty normalized anchors repeated on the same external hostname only.',$within>0);
   $comparable=count($byHost)>=2;
   $add('F15',$sample+['cross_host_pairs'=>$comparable?$across:null],$comparable,
    $limit.' Nonempty normalized anchors shared across external hostnames only.',$across>0);
   if(array_key_exists('publications',$data)){require_once __DIR__.'/PublicationEvidence.php';PublicationEvidence::measure($data['publications'],$g,$add);}
   if(array_key_exists('link_history',$data)){require_once __DIR__.'/BacklinkHistory.php';BacklinkHistory::measure($data,$g,$add);}
  }elseif(in_array($service,['keyword_research','keyword_recommendations'],true)){
   if(!array_key_exists('rows',$data))return [];
   $g=Analytics::keywords($data);$volume=[];$difficulty=[];
   foreach($g['keywords'] as $keyword){$volume[$keyword['keyword']]=$keyword['volume'];$difficulty[$keyword['keyword']]=$keyword['difficulty'];}
   ksort($volume,SORT_STRING);ksort($difficulty,SORT_STRING);
   $scope=['period'=>$g['period']];$limit='Imported keyword observations only; provider, locale, device, volume window and difficulty methodology are unverified. Missing values remain null; no invented demand or cross-provider score.';
   $add('J15',$scope+['keyword_volumes'=>$volume],count(array_filter($volume,static fn($v)=>$v!==null))>0,$limit);
   $add('J18',$scope+['keyword_difficulties'=>$difficulty],count(array_filter($difficulty,static fn($v)=>$v!==null))>0,$limit);
  }elseif($service==='ai_mentions'){
   $g=Analyses::run($service,$data);$present=count($g['observations'])>0;
   $limit='Only the supplied answer sample; literal Unicode-boundary entity matches and supplied citation lists are not fetched, representative visibility, endorsement or source attribution.';
   $add('G20',['observations'=>$g['metrics']['observations'],'entity_matches'=>$g['metrics']['entity_matches'],'entity_match_rate_percent'=>$g['metrics']['entity_match_rate_percent']],$present,$limit);
   $add('G21',['observations'=>$g['metrics']['observations'],'listed_citations'=>$g['metrics']['listed_citations'],'responses_with_citations'=>$g['metrics']['responses_with_citations']],$present,$limit.' Citations may reference any host; the count is not brand-specific.');
  }elseif($service==='cannibalization'){
   $g=Analytics::cannibalization($data);$present=count($data['rows'])>0;$overlap=$g['metrics']['overlap_contexts']>0;
   foreach(['B26','E12','P07'] as $id)$add($id,['period'=>$g['period'],'overlap_contexts'=>$g['metrics']['overlap_contexts'],'queries_with_multiple_pages'=>$g['metrics']['queries_with_multiple_pages'],'same_context_overlaps'=>$g['overlaps']],$present,'Supplied query/date/device/country overlap candidates only; multiple pages are not proof of cannibalization or ranking harm. Cross-date URL changes alone are not a same-context overlap.',$overlap);
  }elseif(in_array($service,['ctr_opportunities','ranking_opportunities'],true)){
   $g=Analyses::run($service,$data);$id=$service==='ctr_opportunities'?'P01':'P02';
   $rule=$id==='P01'?'impressions >=100 AND position <=10 AND CTR <0.03':'impressions >=50 AND position >=4 AND position <=20';
   $suppressed=$g['data_quality']['recommendations_suppressed'];
   $candidates=$suppressed?$g['suppressed_candidates']:$g['opportunities'];
   $add($id,['rows_checked'=>$g['rows_checked'],'candidate_count'=>count($candidates),'candidates'=>$candidates,'rule'=>$rule,'data_quality'=>$g['data_quality']],!$suppressed,'Explicit fixed-method candidate heuristic on supplied aggregates; thresholds are not universal SEO standards and priority scores are not forecasts.'.($suppressed?' Source declared incomplete or sampled; candidate assessment withheld.':''),count($g['opportunities'])>0);
  }elseif($service==='mobile'){
   $g=Analyses::run($service,$data);
   $add('I01',['observed_at'=>$g['observed_at']]+$g['metrics'],true,'One supplied viewport/content-width measurement only; no browser, breakpoint, touch, rendering or full mobile-usability assessment.', $g['metrics']['horizontal_overflow']);
  }else throw new \InvalidArgumentException('UNSUPPORTED_IMPORTED_FACTOR_SOURCE');
  return $items;
 }
}
