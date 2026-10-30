<?php
declare(strict_types=1);
namespace AIVisiory\Services;
/** Pure, provider-fixture-only executors. NEVER claim fresh/live metrics. */
final class OfflineEvidenceExecutors {
 private static function validUrl(string $url):string {
  if(!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true)||parse_url($url,PHP_URL_USER)!==null||parse_url($url,PHP_URL_PASS)!==null)throw new \InvalidArgumentException('INVALID_URL');
  return $url;
 }
 private static function host(string $url):string {return strtolower((string)parse_url(self::validUrl($url),PHP_URL_HOST));}
 /** Strict fixture execution: binds fixture to requested subject, never to live data. */
 public static function runBound(string $service,array $input,array $fixture):array {
  if(($fixture['source']??null)!=='MOCK_FIXTURE')throw new \InvalidArgumentException('MOCK_SOURCE_REQUIRED');
  $binding=$fixture['binding']??null;
  if(!is_array($binding)||($binding['service']??null)!==$service)throw new \InvalidArgumentException('FIXTURE_BINDING_REQUIRED');
  switch($service){
   case 'rank_tracking':
    foreach(['keyword','location'] as $field){
     if(!is_string($input[$field]??null)||!is_string($binding[$field]??null)||trim($input[$field])!==$binding[$field])throw new \InvalidArgumentException('FIXTURE_SUBJECT_MISMATCH');
    }
    break;
   case 'competitor_analysis':
    $site=self::host((string)($input['url']??''));
    if(($binding['site']??null)!==$site)throw new \InvalidArgumentException('FIXTURE_SUBJECT_MISMATCH');
    $urls=$input['competitor_urls']??null;
    if(!is_array($urls)||!is_array($binding['competitor_hosts']??null))throw new \InvalidArgumentException('FIXTURE_SUBJECT_MISMATCH');
    $hosts=array_map(static fn($url)=>self::host((string)$url),$urls);
    $expected=$binding['competitor_hosts'];
    if(count($hosts)!==count($expected)||array_diff($hosts,$expected)||array_diff($expected,$hosts))throw new \InvalidArgumentException('FIXTURE_SUBJECT_MISMATCH');
    break;
   case 'pagespeed':
    if(($binding['url']??null)!==self::validUrl((string)($input['url']??'')))throw new \InvalidArgumentException('FIXTURE_SUBJECT_MISMATCH');
    break;
   case 'backlinks':
    $target=trim((string)($input['domain_or_url']??''));
    $domain=str_contains($target,'://')?self::host($target):strtolower($target);
    if(($binding['domain']??null)!==$domain)throw new \InvalidArgumentException('FIXTURE_SUBJECT_MISMATCH');
    break;
   default: throw new \InvalidArgumentException('UNKNOWN_SERVICE');
  }
  $out=self::run($service,$input,$fixture);
  $out['fixture_bound']=true;
  return $out;
 }
 public static function run(string $service,array $input,array $fixture):array {
  if(!in_array($service,['rank_tracking','competitor_analysis','pagespeed','backlinks'],true))throw new \InvalidArgumentException('UNKNOWN_SERVICE');
  if(($fixture['source']??'')!=='MOCK_FIXTURE')throw new \InvalidArgumentException('MOCK_SOURCE_REQUIRED');
  $base=['service'=>$service,'source'=>'MOCK_FIXTURE','status'=>'DEMO_NOT_LIVE','observed_at'=>null];
  switch($service){
   case 'rank_tracking':
    $keyword=trim((string)($input['keyword']??''));$location=trim((string)($input['location']??''));
    if($keyword===''||strlen($keyword)>800||$location==='')throw new \InvalidArgumentException('INVALID_RANK_INPUT');
    $items=$fixture['items']??null;if(!is_array($items)||count($items)>100)throw new \InvalidArgumentException('INVALID_RANK_FIXTURE');
    $out=[];foreach($items as $item){$pos=$item['position']??null;$url=$item['url']??null;if(!is_int($pos)||$pos<1||$pos>100||!is_string($url))throw new \InvalidArgumentException('INVALID_RANK_ITEM');$out[]=['position'=>$pos,'url'=>self::validUrl($url)];}
    return $base+['keyword'=>$keyword,'location'=>$location,'observations'=>$out,'count'=>count($out)];
   case 'competitor_analysis':
    $site=self::host((string)($input['url']??''));$competitors=$input['competitor_urls']??null;
    if(!is_array($competitors)||!$competitors||count($competitors)>20)throw new \InvalidArgumentException('INVALID_COMPETITORS');
    $seen=[];foreach($competitors as $url){if(!is_string($url))throw new \InvalidArgumentException('INVALID_COMPETITOR_URL');$host=self::host($url);if($host===$site||isset($seen[$host]))throw new \InvalidArgumentException('DUPLICATE_OR_SELF_COMPETITOR');$seen[$host]=true;}
    $metrics=$fixture['metrics']??null;if(!is_array($metrics)||count($metrics)>20)throw new \InvalidArgumentException('INVALID_COMPETITOR_FIXTURE');
    $out=[];foreach($metrics as $host=>$value){if(!isset($seen[$host])||!is_array($value)||!isset($value['indexed_keywords'])||!is_int($value['indexed_keywords'])||$value['indexed_keywords']<0)throw new \InvalidArgumentException('INVALID_COMPETITOR_METRIC');$out[$host]=['indexed_keywords'=>$value['indexed_keywords']];}
    if(count($out)!==count($seen))throw new \InvalidArgumentException('MISSING_COMPETITOR_METRICS');
    return $base+['site'=>$site,'comparisons'=>$out,'count'=>count($out)];
   case 'pagespeed':
    $url=self::validUrl((string)($input['url']??''));$lhr=$fixture['lighthouseResult']??null;
    if(!is_array($lhr)||!isset($lhr['categories']['performance']['score']))throw new \InvalidArgumentException('INVALID_LIGHTHOUSE_FIXTURE');
    $score=$lhr['categories']['performance']['score'];if(!is_int($score)&&!is_float($score))throw new \InvalidArgumentException('INVALID_PERFORMANCE_SCORE');if($score<0||$score>1)throw new \InvalidArgumentException('INVALID_PERFORMANCE_SCORE');
    return $base+['url'=>$url,'performance_score'=>(int)round($score*100),'metric_origin'=>'fixture'];
   case 'backlinks':
    $target=trim((string)($input['domain_or_url']??''));if($target==='')throw new \InvalidArgumentException('INVALID_TARGET');
    $domain=str_contains($target,'://')?self::host($target):strtolower($target);
    if(!preg_match('/^(?:[a-z0-9-]+\.)+[a-z]{2,63}$/D',$domain))throw new \InvalidArgumentException('INVALID_DOMAIN');
    $total=$fixture['total_backlinks']??null;$ref=$fixture['referring_domains']??null;
    if(!is_int($total)||$total<0||!is_int($ref)||$ref<0||$ref>$total)throw new \InvalidArgumentException('INVALID_BACKLINK_FIXTURE');
    return $base+['domain'=>$domain,'total_backlinks'=>$total,'referring_domains'=>$ref];
  }
  throw new \LogicException('UNREACHABLE');
 }
}
