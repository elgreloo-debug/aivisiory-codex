<?php
declare(strict_types=1);
namespace AIVisiory\Audit;
require_once __DIR__.'/HttpEvidence.php';require_once __DIR__.'/../Crawl/RobotsPolicy.php';require_once __DIR__.'/../Crawl/SitemapPolicy.php';
use AIVisiory\Crawl\UrlReference;
use AIVisiory\Crawl\RobotsPolicy;
use AIVisiory\Crawl\SitemapPolicy;
/** Supplemental, unverified captures. Raw file bodies are parsed but never persisted in the result. */
final class CrawlEvidence {
 public static function normalize(array $input,string $url):array {
  if($input===[])return [];
  if(array_is_list($input)||array_diff(array_keys($input),['robots','sitemap','redirects']))throw new \InvalidArgumentException('INVALID_CRAWL_EVIDENCE');
  $out=[];$url=UrlReference::absolute($url);
  foreach(['robots','sitemap'] as $kind){if(!isset($input[$kind]))continue;$v=$input[$kind];
   if(!is_array($v)||array_diff(array_keys($v),['status','observed_at','body','url']))throw new \InvalidArgumentException('INVALID_CRAWL_EVIDENCE');
   $capture=HttpEvidence::normalize(['status'=>$v['status']??null,'observed_at'=>$v['observed_at']??null]);
   if($capture['observed_at']>gmdate('Y-m-d\TH:i:s\Z'))throw new \InvalidArgumentException('INVALID_CRAWL_EVIDENCE');
   $body=$v['body']??'';
   if(!is_string($body)||strlen($body)>($kind==='robots'?524288:1048576)||!preg_match('//u',$body)||str_contains($body,"\0"))throw new \InvalidArgumentException('INVALID_CRAWL_BODY');
   if(array_key_exists('url',$v)&&!is_string($v['url']))throw new \InvalidArgumentException('INVALID_CRAWL_URL');
   $target=isset($v['url'])&&is_string($v['url'])?UrlReference::absolute($v['url']):UrlReference::origin($url).($kind==='robots'?'/robots.txt':'/sitemap.xml');
   if(UrlReference::origin($target)!==UrlReference::origin($url)||($kind==='robots'&&(parse_url($target,PHP_URL_PATH)!=='/robots.txt'||isset(parse_url($target)['query']))))throw new \InvalidArgumentException('CRAWL_ORIGIN_MISMATCH');
   $out[$kind]=['status'=>$capture['status'],'observed_at'=>$capture['observed_at'],'url'=>$target,'body'=>$body];
  }
  if(isset($input['redirects'])){
   $v=$input['redirects'];if(!is_array($v)||array_is_list($v)||array_diff(array_keys($v),['observed_at','hops'])||!is_array($v['hops']??null)||!array_is_list($v['hops'])||!$v['hops']||count($v['hops'])>6)throw new \InvalidArgumentException('INVALID_REDIRECT_CAPTURE');
   HttpEvidence::normalize(['status'=>200,'observed_at'=>$v['observed_at']??null]);
   if($v['observed_at']>gmdate('Y-m-d\TH:i:s\Z'))throw new \InvalidArgumentException('INVALID_REDIRECT_CAPTURE');
   $hops=[];$expected=$url;
   foreach($v['hops'] as $i=>$hop){if(!is_array($hop)||array_diff(array_keys($hop),['url','status','location'])||!is_string($hop['url']??null)||!is_int($hop['status']??null)||$hop['status']<100||$hop['status']>599)throw new \InvalidArgumentException('INVALID_REDIRECT_HOP');
    $current=UrlReference::absolute($hop['url']);if($current!==$expected)throw new \InvalidArgumentException('REDIRECT_CHAIN_MISMATCH');
    $h=['url'=>$current,'status'=>$hop['status']];$redirect=in_array($hop['status'],[301,302,303,307,308],true);
    if(array_key_exists('location',$hop)){if(!$redirect||!is_string($hop['location'])||trim($hop['location'])==='')throw new \InvalidArgumentException('INVALID_REDIRECT_LOCATION');$h['location']=UrlReference::resolve($current,$hop['location']);}
    if($i<count($v['hops'])-1){if(!$redirect||!isset($h['location']))throw new \InvalidArgumentException('REDIRECT_CHAIN_MISMATCH');$expected=$h['location'];}
    $hops[]=$h;
   }
   $out['redirects']=['observed_at'=>$v['observed_at'],'hops'=>$hops];
  }
  if(strlen(json_encode($out,JSON_THROW_ON_ERROR))>524288)throw new \InvalidArgumentException('CRAWL_CAPTURE_LIMIT');
  return $out;
 }
 public static function analyze(array $input,string $url):array {
  $input=self::normalize($input,$url);$checks=[];$summaries=[];
  $add=static function($code,$factors,$status,$data,$severity,$date)use(&$checks):void{$checks[]=['code'=>$code,'factors'=>$factors,'status'=>$status,'evidence'=>$data,'severity'=>$severity,'source'=>'USER_SUPPLIED_CRAWL_CAPTURE','observed_at'=>$date];};
  if(isset($input['robots'])){
   $v=$input['robots'];$policy=RobotsPolicy::evaluate($v['body'],$url,'Googlebot',$v['status']);$summary=$policy;$summary['declared_sitemap_count']=count($summary['sitemaps']);unset($summary['sitemaps']);$summaries['robots']=$summary;
   $add('ROBOTS_FETCH',['A05'],$v['status']>=200&&$v['status']<300?'PASS':($v['status']>=500?'ISSUE':'REVIEW'),['http_status'=>$v['status'],'warnings'=>$policy['warnings'],'interpretation'=>$policy['decision']],'high',$v['observed_at']);
   $state=match($policy['decision']){'DISALLOWED'=>'ISSUE','ALLOWED'=>$policy['warnings']?'REVIEW':'PASS','NO_RULES_HTTP_4XX'=>'REVIEW',default=>'NOT_MEASURED'};
   $add('ROBOTS_ACCESS',['A05','A17'],$state,['crawler'=>'Googlebot','decision'=>$policy['decision'],'matched_group'=>$policy['matched_group'],'matched_rule'=>$policy['matched_rule'],'scope'=>'robots_rules_not_actual_crawler_access_or_indexing'],'high',$v['observed_at']);
  }
  if(isset($input['sitemap'])){
   $v=$input['sitemap'];$parsed=null;
   if($v['status']>=200&&$v['status']<300){try{$parsed=SitemapPolicy::inspect($v['body'],$url);}catch(\InvalidArgumentException $e){$parsed=['status'=>'UNSAFE_OR_LIMITED','kind'=>null,'listed'=>null];}}
   $summaries['sitemap']=$parsed??['status'=>'NOT_AVAILABLE','http_status'=>$v['status']];
   $add('SITEMAP_FORMAT',['A06'],$parsed===null?'NOT_MEASURED':($parsed['status']==='UNSAFE_OR_LIMITED'?'REVIEW':(($parsed['status']!=='PARSED'||($parsed['invalid_entries']??0)>0||($parsed['invalid_lastmod']??0)>0)?'ISSUE':'PASS')),$summaries['sitemap'],'medium',$v['observed_at']);
   $add('SITEMAP_MEMBERSHIP',['A32'],$parsed===null||($parsed['status']??null)!=='PARSED'||($parsed['kind']??null)!=='urlset'?'NOT_MEASURED':(($parsed['listed']??false)?'PASS':'REVIEW'),['listed_in_provided_file'=>$parsed['listed']??null,'scope'=>'one_file_not_complete_sitemap_index_or_Google_index'],'low',$v['observed_at']);
   $urlset=($parsed['status']??null)==='PARSED'&&$parsed['kind']==='urlset';
   $decision=($policy['warnings']??0)&&($policy['decision']??null)==='ALLOWED'?null:($policy['decision']??null);
   $blocked=$urlset&&$parsed['listed']&&$decision==='DISALLOWED';
   $errors=$urlset&&($parsed['duplicates']||$parsed['foreign_hosts']||$parsed['invalid_entries']||$parsed['invalid_lastmod']);
   $consistency=!$urlset?'NOT_MEASURED':(($blocked||$errors)?'ISSUE':(!$parsed['listed']||$decision!=='ALLOWED'?'REVIEW':'PASS'));
   $add('SITEMAP_CONSISTENCY',['A32'],$consistency,[
    'duplicate_entries'=>$parsed['duplicates']??null,'foreign_host_entries'=>$parsed['foreign_hosts']??null,
    'listed_but_blocked'=>$urlset&&$parsed['listed']&&in_array($decision,['ALLOWED','DISALLOWED'],true)?$blocked:null,
    'robots_observed_at'=>$input['robots']['observed_at']??null,'scope'=>'single_file_no_remote_target_fetch'
   ],'medium',$v['observed_at']);
  }
  if(isset($input['redirects'])){
   $v=$input['redirects'];$seen=[];$loop=false;$invalid=false;$redirects=0;
   foreach($v['hops'] as $h){if(isset($seen[$h['url']]))$loop=true;$seen[$h['url']]=true;if(in_array($h['status'],[301,302,303,307,308],true)){$redirects++;if(!isset($h['location']))$invalid=true;elseif(isset($seen[$h['location']]))$loop=true;}}
   $last=$v['hops'][array_key_last($v['hops'])];$complete=$last['status']>=200&&!in_array($last['status'],[301,302,303,307,308],true);$state=$loop?'LOOP':($invalid?'INVALID_LOCATION':($complete?'COMPLETE':'INCOMPLETE'));
   $summaries['redirects']=['state'=>$state,'redirects'=>$redirects,'hops'=>count($v['hops']),'final_status'=>$complete?$last['status']:null,'status_chain'=>array_column($v['hops'],'status'),'complete_capture'=>$complete];
   $add('REDIRECT_CHAIN',['A08'],$invalid?'ISSUE':($complete&&!$loop&&$redirects<=2?'PASS':'REVIEW'),$summaries['redirects'],'medium',$v['observed_at']);
   $add('REDIRECT_LOOP',['A09'],$loop?($complete?'REVIEW':'ISSUE'):($complete?'PASS':'NOT_MEASURED'),['loop_detected'=>$loop||$complete?$loop:null,'complete_capture'=>$complete],'high',$v['observed_at']);
  }
  return ['checks'=>$checks,'summaries'=>$summaries];
 }
}
