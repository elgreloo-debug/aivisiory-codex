<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/DatasetFactorEvidence.php';
use AIVisiory\Seo\DatasetFactorEvidence as Dataset;
const O='OBSERVED',R='NEEDS_REVIEW',N='NOT_MEASURED';
$inputs=json_decode(file_get_contents(__DIR__.'/fixtures/service_inputs_v276.json'),true,64,JSON_THROW_ON_ERROR)['inputs'];
$ids=[];
function compareImports(string $service,array $a,array $b,array $expect):void{
 $reports=[Dataset::build($service,$a)['factors'],Dataset::build($service,$b)['factors']];
 foreach($reports as $rows)if(count($rows)!==349)throw new RuntimeException('Missing registry records');
 compareRows($reports,$expect);
}
function compareRows(array $reports,array $expect):void{
 global $ids;
 foreach($expect as $id=>$check){
  if(isset($ids[$id])||$check[1]===$check[2])throw new RuntimeException($id);
  $ids[$id]=true;
 }
 foreach($reports as $i=>$rows){
  foreach($expect as $id=>$check){
   $row=$rows[$id];
   $value=$row['evidence'];
   foreach(explode('.',$check[0]) as $field){
    if($field==='@incoming'){$value=array_sum(array_column($value,'incoming_unique_pages'));continue;}
    if($field==='@keys'){$value=array_keys($value);continue;}
    if(!array_key_exists($field,$value))throw new RuntimeException($id.' missing '.$field);
    $value=$value[$field];
   }
   $want=$check[1+$i];
   $ok=is_float($want)&&is_numeric($value)?abs($value-$want)<1e-8:$value===$want;
   if(!$ok||$row['status']!==($check[3+$i]??O)||$row['source']!=='USER_IMPORTED_DATA'){
    throw new RuntimeException("$id case $i ".json_encode([$value,$row['status'],$row['source']]));
   }
  }
 }
}
$a=$b=$inputs['ga4'];
$a['url_dimension']='landingPage';
$b['url_dimension']='pagePath';
$b['rows'][0]=array_replace($b['rows'][0],['converted_sessions'=>0,'conversions'=>0,'revenue_cents'=>0]);
compareImports('ga4',$a,$b,[
 'H25'=>['session_conversion_rate',0.02,0.0],
 'H27'=>['revenue_minor_units_per_session',120.0,0.0],
 'H31'=>['revenue_cents',12000,0],
 'O13'=>['revenue_cents',12000,0],
 'O11'=>['url_dimension','landingPage','pagePath',O,N],
]);
$a=$b=$inputs['gsc'];
$a['rows'][0]+=['country'=>'ukr','device'=>'mobile'];
$a['rows'][1]+=['country'=>'ukr','device'=>'mobile'];
$b['rows']=[$b['rows'][0]];
$b['rows'][0]['clicks']=0;
compareImports('gsc',$a,$b,[
 'K01'=>['impressions',150,100],
 'K02'=>['clicks',3,0],
 'K03'=>['ctr',0.02,0.0],
 'K04'=>['position',1400/150,8.0],
 'K05'=>['groups.brake parts.clicks',3,0],
 'K06'=>['groups.@keys',['https://example.org/other','https://example.org/page'],['https://example.org/page']],
 'K07'=>['groups.@keys',['mobile'],[],O,N],
 'K08'=>['groups.@keys',['ukr'],[],O,N],
]);
compareImports('cannibalization',$inputs['cannibalization'],$b,[
 'B26'=>['overlap_contexts',1,0,R,O],
 'E12'=>['queries_with_multiple_pages',1,0,R,O],
 'P07'=>['overlap_contexts',1,0,R,O],
]);
$a=$inputs['pagespeed'];
$a['fcp_ms']=[1000,2000,3000,4000];
$b=['observed_at'=>$a['observed_at'],'kind'=>'lab','lighthouse_performance'=>0.8];
compareImports('pagespeed',$a,$b,[
 'C01'=>['lcp_ms',4500.0,null,O,N],
 'C02'=>['inp_ms',150.0,null,O,N],
 'C03'=>['cls',0.03,null,O,N],
 'C05'=>['fcp_ms',3000.0,null,O,N],
 'C06'=>['lighthouse_performance',null,0.8,N,O],
]);
$a=$b=$inputs['backlinks'];
$a['rows'][0]+=['source_topic'=>'cars','target_topic'=>'cars'];
$b['rows'][0]+=['source_topic'=>'food','target_topic'=>'cars'];
foreach(['https://competitor.example/b','https://another.example/a','https://another.example/b'] as $url)
 $b['rows'][]=array_replace($b['rows'][0],['source_url'=>$url]);
$b['rows'][3]['anchor']='';
compareImports('backlinks',$a,$b,[
 'F01'=>['backlinks',1,4],
 'F02'=>['distinct_referring_hosts',1,2],
 'F03'=>['topic_differences',0,4,O,R],
 'F04'=>['review_pairs',0,1,O,R],
 'F05'=>['anchor_counts.parts',1,3],
 'F09'=>['within_host_pairs',null,2,N,R],
 'F15'=>['cross_host_pairs',null,3,N,R],
]);
$a=$b=$inputs['keyword_research'];
$b['rows'][0]['volume']=0;
$b['rows'][0]['difficulty']=0;
compareImports('keyword_research',$a,$b,[
 'J15'=>['keyword_volumes.brake parts',100,0],
 'J18'=>['keyword_difficulties.brake parts',20.0,0.0],
]);
$a=$b=$inputs['ai_mentions'];
$b['responses'][0]['answer']='Auto Examples is a different name.';
$b['responses'][0]['citations']=[];
compareImports('ai_mentions',$a,$b,[
 'G20'=>['entity_matches',1,0],
 'G21'=>['listed_citations',1,0],
]);
foreach(['ctr_opportunities'=>'P01','ranking_opportunities'=>'P02'] as $key=>$id){
 $a=$b=$inputs[$key];
 $b['gsc_metrics'][0]['position']=21;
 compareImports($key,$a,$b,[$id=>['candidate_count',1,0,R,O]]);
}

require_once __DIR__.'/../src/Seo/SiteGraphEvidence.php';
require_once __DIR__.'/../src/Seo/CrawlFactorEvidence.php';
require_once __DIR__.'/../src/Seo/LinkResponseFactorEvidence.php';
use AIVisiory\Seo\{SiteGraphEvidence,CrawlFactorEvidence,LinkResponseFactorEvidence};
$root='https://example.org/';$target=$root.'page';$time='2026-01-10T00:00:00Z';
foreach([0,1] as $bad){
 $nodes=[['url'=>$root,'content_sha256'=>hash('sha256','home')],['url'=>$target,'content_sha256'=>hash('sha256',$bad?'home':'page')]];
 $graph=SiteGraphEvidence::analyze(['root'=>$root,'observed_at'=>$time,'inventory_complete'=>true,'pages'=>$nodes,'edges'=>$bad?[]:[['from'=>$root,'to'=>$target]]]);
 $capture=['status'=>200,'observed_at'=>$time];
 $crawl=CrawlFactorEvidence::build(['robots'=>$capture+['body'=>"User-agent: *\nDisallow: ".($bad?'/page':'/private')."\n"],
 'sitemap'=>$capture+['body'=>'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>'.($bad?$root:$target).'</loc></url>'.($bad?'':'<url><loc>'.$root.'</loc></url>').'</urlset>']],$target);
 $links=LinkResponseFactorEvidence::build('<html><body><a href="/page">Page</a></body></html>',$root,[['url'=>$target,'observed_at'=>$time,'status'=>$bad?404:200]]);

 $snapshots[]=$graph['site_graph_factor_observations']+$links['factors']+$crawl['factors'];
}
$dupes=[hash('sha256','home')=>[$root,$target]];
compareRows($snapshots,[
 'A05'=>['decision','ALLOWED','DISALLOWED',O,R],
 'A06'=>['entries',2,1],
 'A32'=>['listed_in_provided_file',true,false,O,R],
 'A21'=>['not_found_observations',0,1,O,R],
 'E08'=>['available_observations',1,0,O,R],
 'A18'=>['unreachable_urls',[],[$target]],
 'E07'=>['shortest_depth_by_url',[$root=>0,$target=>1],[$root=>0]],
 'A19'=>['zero_inlink_nonroot_urls',[],[$target],O,R],
 'E06'=>['zero_inlink_nonroot_urls',[],[$target],O,R],
 'A30'=>['equal_hash_groups',[],$dupes,O,R],
 'B20'=>['equal_hash_groups',[],$dupes,O,R],
 'E10'=>['link_distribution.@incoming',1,0],
]);
require_once __DIR__.'/../src/Seo/UrlInventoryEvidence.php';
$inventory=[];
foreach([$target.'/',$target] as $second){
 $input=['root'=>$root,'observed_at'=>$time,'inventory_complete'=>true,
  'records'=>[['url'=>$target],['url'=>$second]]];
 $inventory[]=AIVisiory\Seo\UrlInventoryEvidence::analyze($input)['url_inventory_factor_observations'];
}
compareRows($inventory,['A14'=>['duplicate_url_groups',0,1,O,R]]);
// Same scope and equally spaced snapshots. Different sources, identical totals.
$links=[];
foreach([false,true] as $changed){
 $sample=$inputs['backlinks']+['scope'=>'whole','complete'=>true];
 $previous=$sample;
 $previous['observed_at']='2026-10-25T10:00:00Z';
 if($changed)$previous['rows'][0]['source_url']='https://news.example/before';
 $baseline=$previous;
 $baseline['observed_at']='2026-10-24T10:00:00Z';
 $sample['link_history']=['scope'=>'whole','complete'=>true,'previous'=>$previous,'baseline'=>$baseline];
 $sample['publications']=['brand'=>'Example','competitor_url'=>'https://rival.example/','pages'=>[
  ['source_url'=>$sample['rows'][0]['source_url'],'excerpt'=>'Example shop','editorial'=>!$changed,
   'author'=>'Editor','competitor_link'=>$changed],
  ['source_url'=>'https://news.example/story','excerpt'=>$changed?'Example store':'Other store',
   'target_link'=>false,'editorial'=>false,'competitor_link'=>false],
 ]];
 $links[]=$sample;
}
compareImports('backlinks',$links[0],$links[1],[
 'F06'=>['lost_links',0,1],
 'F07'=>['added_links',0,1],
 'F08'=>['added_delta',0,1],
 'F10'=>['brand_pages',1,2],
 'F11'=>['editorial_mentions',1,0],
 'F12'=>['competitor_links',0,1],
 'F13'=>['unlinked_mentions',0,1,O,R],
 'F14'=>['attributed_hosts',1,null,O,N],
]);
echo 'PASS '.count($ids).' imported pairs '.implode(',',array_keys($ids))."\n";
