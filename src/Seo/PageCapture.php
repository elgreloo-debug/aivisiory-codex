<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\Audit\HttpEvidence;
use AIVisiory\Crawl\{RobotsPolicy,UrlReference as Url};
require_once __DIR__.'/../Crawl/RobotsPolicy.php';
require_once __DIR__.'/RobotsMetaPolicy.php';
require_once __DIR__.'/CaptureSignals.php';
require_once __DIR__.'/ComparisonChecks.php';
require_once __DIR__.'/ContentReview.php';

/** Compare bounded observations. Never execute client HTML or fetch a URL here. */
final class PageCapture {
 public const VERSION='page-capture-content-20261231-v2';
 private static function check(bool $ok):void {
  if(!$ok)throw new \InvalidArgumentException('INVALID_HTML_INPUT');
 }
 private static function text(string $s):string {
  return trim(preg_replace('/[\s\p{Z}]+/u',' ',$s));
 }
 private static function snapshot(string $html,string $url,?array $focus=null,?string $observed=null):array {
  self::check(trim($html)!==''&&!str_contains($html,"\0")&&substr_count($html,'<')<=10000);
  $doc=new \DOMDocument();
  $old=libxml_use_internal_errors(true);
  try{
   self::check($doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING));
   foreach(libxml_get_errors() as $err)self::check(!preg_match('/excessive depth|resource limit|huge text node/i',$err->message));
  }finally{libxml_clear_errors();libxml_use_internal_errors($old);}
  $xp=new \DOMXPath($doc);
  foreach(iterator_to_array($xp->query('//template|//noscript')) as $el)$el->parentNode?->removeChild($el);
  $base=$url;$malformed=0;
  $ref=trim($xp->evaluate('string(//base[@href]/@href)'));
  if($ref!=='')try{$base=Url::resolve($url,$ref);}catch(\InvalidArgumentException){$malformed++;}
  $mixed=$forms=0;$canonical=[];$viewport=false;
  $secure=str_starts_with($url,'https://');
  foreach($xp->query('//script[@src]|//img[@src]|//iframe[@src]|//source[@src]|//video[@src]|//audio[@src]|//link|//form[@action]') as $el){
   $rel=preg_split('/\s+/',strtolower(trim($el->getAttribute('rel'))));
   $canon=$el->tagName==='link'&&in_array('canonical',$rel,true);
   if($el->tagName==='link'&&!$canon&&!array_intersect($rel,['stylesheet','preload','modulepreload','icon']))continue;
   $attr=match($el->tagName){'link'=>'href','form'=>'action',default=>'src'};
   $target=trim($el->getAttribute($attr));
   if($canon&&$target===''){$canonical[]='';continue;}
   if($target===''||(!$canon&&preg_match('~^(?:data|blob|about):~i',$target)))continue;
   try{$absolute=Url::resolve($base,$target);}catch(\InvalidArgumentException){
    if($canon)$canonical[]='';else $malformed++;
    continue;
   }
   if($canon)$canonical[]=$absolute;
   elseif($secure&&str_starts_with($absolute,'http://')){
    if($attr==='action')$forms++;else $mixed++;
   }
  }
  $botMeta=false;
  if(isset($focus['robots'])||isset($focus['content_review']['observed']['records']['bot'])){
   $agent=$focus['content_review']['observed']['records']['bot']['agent']??'OAI-SearchBot';
   self::check(is_string($agent));
   $botMeta=RobotsMetaPolicy::inspect(RobotsMetaPolicy::fromDom($xp,$agent),$agent)['noindex'];
  }
  $noindex=RobotsMetaPolicy::inspect(RobotsMetaPolicy::fromDom($xp))['noindex'];
  foreach($xp->query('//head/meta[@name]') as $el)
   if(strtolower(trim($el->getAttribute('name')))==='viewport'&&preg_match('/(?:^|[,;\s])width\s*=\s*device-width(?:[,;\s]|$)/i',$el->getAttribute('content')))$viewport=true;
  $assets=$focus===null?[]:PageFocus::assets($xp,$base);
  if($focus!==null){
   $assets['H11']=CaptureSignals::navigation($xp,$base);
   $assets['C15']=CaptureSignals::fonts($xp,$base);
   if(array_key_exists('review_days',$focus)){
    self::check(is_int($focus['review_days']));
    $assets['B11']=CaptureSignals::freshness($xp,$focus['review_days'],$observed);
   }
  }
  $title=self::text($xp->evaluate('string(//head/title)'));
  foreach(iterator_to_array($xp->query('//script|//style|//*[@hidden or @aria-hidden="true"]')) as $el)$el->parentNode?->removeChild($el);
  $placement=$focus!==null&&array_key_exists('primary_keyword',$focus)
    ?PageFocus::placement($xp,PageFocus::keyword($focus['primary_keyword'])):null;
  if($focus!==null){
   $assets+=CaptureSignals::phrases($xp,$focus);
   $assets['D12']=CaptureSignals::citations($xp,$base);
  }
  $review=isset($focus['content_review'])?HtmlTextEvidence::fromDocument($doc):null;
  if(isset($focus['content_review']['structure'])){
   $review['headings']=[0,0];
   foreach($xp->query('//body//h1 | //body//h2') as $heading){
    if(HtmlTextEvidence::visibleHeading($heading))++$review['headings'][$heading->tagName==='h1'?0:1];
   }
  }
  $h=[];$links=[];
  foreach($xp->query('//body//h1') as $el)$h[]=self::text($el->textContent);
  foreach($xp->query('//body//a[@href]') as $el){
   $href=trim($el->getAttribute('href'));
   if($href===''||str_starts_with($href,'#')||preg_match('~^(?:tel|mailto|javascript|data):~i',$href))continue;
   try{$links[Url::resolve($base,$href)]=true;}catch(\InvalidArgumentException){continue;}
  }
  ksort($links);
  $text=self::text(implode(' ',array_map(fn($node)=>$node->textContent,iterator_to_array($xp->query('//body//text()')))));
  $signal=false;
  foreach(array_merge([$title],$h,[$text]) as $label)
   if(preg_match('~^(?:(?:error|ошибка|помилка)\s*)?(?:404|(?:404\s*[:|–—-]?\s*)?(?:page not found|not found|страница не найдена|страницу не нашли|сторінку не знайдено|сторінка не знайдена))(?:\s*[.!]?|\s*[|–—-]\s*[^\n]{1,80})$~iuD',$label))$signal=true;
  return compact('botMeta','review','placement','assets','title','h','text','links','canonical','noindex','mixed','forms','malformed','signal','viewport');
 }
 public static function analyze(string $url,array $data,array $http,string $lang):array {
  $capture=$data['page_capture'];
  self::check(is_array($capture)&&!array_diff(array_keys($capture),['url','primary_keyword','secondary_keywords','review_days','network','robots','content_review','observations','desktop','mobile','disabled'])&&($capture['url']??null)===$url);
  $raw=self::snapshot($data['html'],$url,$capture,$http['observed_at']??null);
  $views=[];
  foreach(['desktop','mobile','disabled'] as $view){
   if(!array_key_exists($view,$capture))continue;
   $v=$capture[$view];
   self::check(is_array($v)&&!array_diff(array_keys($v),['url','html','width','scroll_width'])&&($v['url']??null)===$url&&is_string($v['html']??null)&&strlen($v['html'])<=262144);
   foreach(['width','scroll_width'] as $k)self::check(is_int($v[$k]??null)&&$v[$k]>0&&$v[$k]<=100000);
   self::check($view==='mobile'?($v['width']>=240&&$v['width']<=600):($v['width']>=768&&$v['width']<=7680));
   $views[$view]=self::snapshot($v['html'],$url);
  }
  if(isset($views['disabled'],$views['desktop']))self::check($capture['disabled']['width']===$capture['desktop']['width']);
  $policy=null;
  if(array_key_exists('robots',$capture)){
   $r=$capture['robots'];
   self::check(is_array($r)&&!array_diff(array_keys($r),['url','body','status'])&&($r['url']??null)===Url::origin($url).'/robots.txt'&&is_string($r['body']??null)&&is_int($r['status']??null));
   $res=RobotsPolicy::evaluate($r['body'],$url,'Googlebot',$r['status']);
   $raw['assets']['G01']=CaptureSignals::robots($r,$url);
   $policy=match($res['decision']){'DISALLOWED'=>1,'ALLOWED','NO_RULES_HTTP_4XX'=>$res['warnings']?null:0,default=>null};
  }
  $status=$http['status']??null;
  $header=array_column(HttpEvidence::checks($http,[]),null,'code')['HTTP_ROBOTS']['evidence']['google_or_global_noindex']??false;
  $basis=['measurement_version'=>PageElements::VERSION,'html_sha256'=>hash('sha256',$data['html']),
   'capture_sha256'=>hash('sha256',json_encode([$capture,$http],JSON_THROW_ON_ERROR)),'snapshots'=>count($views)];
  $out=[];$texts=PageElements::texts($lang);
  $emit=static function(string $id,?int $count,array $facts)use(&$out,$basis,$texts){
   $out[]=['code'=>$id,'status'=>$count===null?'NOT_MEASURED':($count?'NEEDS_REVIEW':'OBSERVED'),
    'severity'=>'medium','source'=>'USER_IMPORTED_DATA','evidence'=>$basis+['capture_issues'=>$count]+$facts,
    'recommendation'=>$texts[$id],'limitation'=>$texts['capture_limit']];
  };
  // A supplied bot observation takes precedence. Never combine Google-only bans with AI agents.
  $bot=$capture['content_review']['observed']['records']['bot']??null;
  $botHeader=HttpEvidence::disallowsIndex($http,$bot['agent']??'OAI-SearchBot');
  if($bot===null&&isset($capture['robots'])){
   $denied=$raw['assets']['G01'][1]['deny_oaisearchbot'];
   $issues=$status===200&&$denied!==null?$denied+(int)$raw['botMeta']+(int)$botHeader:null;
   $raw['assets']['G02']=[$issues,['response_code'=>$status,'deny_oaisearchbot'=>$denied,
    'meta_denial'=>(int)$raw['botMeta'],'header_denial'=>(int)$botHeader]];
  }
  if(array_key_exists('content_review',$capture)){
   self::check(is_array($raw['review']));
  }
  if(isset($capture['content_review'])||$status===200){
   $out=ContentReview::analyze($capture['content_review']??[],$raw['review']??[],$url,$status,
    $raw['noindex'],(bool)$header,$basis,$lang,$raw['botMeta']||$botHeader);
  }
  $canon=(int)($raw['canonical']&&$raw['canonical']!==[$url]);
  $block=(int)($status!==null&&$status!==200)+(int)$header+(int)$raw['noindex']+$canon+($policy??0);
  $emit('A02',$block?:($status===200&&$policy===0?0:null),['response_code'=>$status,'robots_denial'=>$policy,'meta_denial'=>(int)$raw['noindex'],'header_denial'=>$http?(int)$header:null,'canonical_difference'=>$canon]);
  $emit('A20',$status===200&&($raw['text']!==''||$raw['title']!=='')?(int)$raw['signal']:null,['response_code'=>$status]);
  $risks=(int)!str_starts_with($url,'https://')+$raw['mixed']+$raw['forms'];
  $emit('A29',$risks?:($raw['malformed']?null:0),['mixed_resources'=>$raw['mixed'],'insecure_forms'=>$raw['forms'],'unparsed_resources'=>$raw['malformed']]);
  $desktop=$views['desktop']??null;$mobile=$views['mobile']??null;$off=$views['disabled']??null;
  $diff=[];
  foreach(['title','h','text','links','canonical','noindex'] as $field)$diff['changed_'.$field]=$desktop?(int)($desktop[$field]!==$raw[$field]):null;
  $emit('A34',$desktop?array_sum($diff):null,$diff);
  $js=[];
  if($desktop&&$off)$js=['script_text_change'=>(int)($desktop['text']!==$off['text']),
   'script_links'=>count(array_diff_key($desktop['links'],$off['links']))+count(array_diff_key($off['links'],$desktop['links'])),'empty_render'=>(int)($desktop['text']===''),
   'script_metadata'=>(int)($desktop['title']!==$off['title']||$desktop['canonical']!==$off['canonical']||$desktop['noindex']!==$off['noindex']||$desktop['h']!==$off['h'])];
  $emit('A15',$js?array_sum($js):null,$js);
  $phone=[];
  if($mobile&&$desktop)$phone=['viewport_missing'=>(int)!$mobile['viewport'],'mobile_overflow'=>(int)($capture['mobile']['scroll_width']>$capture['mobile']['width']+1),
   'mobile_links_lost'=>count(array_diff_key($desktop['links'],$mobile['links'])),'mobile_content_change'=>(int)($desktop['text']!==$mobile['text']||$desktop['h']!==$mobile['h']),
   'mobile_metadata'=>(int)($desktop['title']!==$mobile['title']||$desktop['canonical']!==$mobile['canonical']||$desktop['noindex']!==$mobile['noindex'])];
  $emit('A16',$phone?array_sum($phone):null,$phone);
  if(array_key_exists('observations',$capture)){
   $series=$capture['observations'];
   self::check(is_array($series)&&array_is_list($series)&&count($series)<=100);
   $timings=['lab'=>[],'field'=>[]];
   $previous=null;$last=null;$changes=$errors=$timeouts=$denials=0;
   foreach($series as $row){
    self::check(is_array($row)&&!array_diff(array_keys($row),['url','at','status','sample_kind','response_ms'])&&($row['url']??null)===$url&&is_string($row['at']??null)&&preg_match('~^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$~D',$row['at']));
    $at=$row['at'];
    $date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$at,new \DateTimeZone('UTC'));
    self::check($date&&$date->format('Y-m-d\TH:i:s\Z')===$at&&($previous===null||$previous<$at));
    $code=$row['status']??null;
    self::check($code==='timeout'||(is_int($code)&&$code>=200&&$code<=599));
    if(array_key_exists('response_ms',$row)||array_key_exists('sample_kind',$row)){
     $kind=$row['sample_kind']??null;
     $ms=$row['response_ms']??null;
     self::check($code===200&&in_array($kind,['lab','field'],true)
      &&(is_int($ms)||is_float($ms))&&is_finite($ms)&&$ms>=0&&$ms<=3600000);
     $timings[$kind][]=$ms;
    }
    if($last!==null&&$code!==$last)$changes++;
    if($code==='timeout')$timeouts++;
    elseif($code>=500||in_array($code,[408,429],true))$errors++;
    if($code!=='timeout'&&$code>=400)$denials++;
    $last=$code;$previous=$at;
   }
   $out[]=ComparisonChecks::timing($timings,$basis['capture_sha256'],$lang,$http['response_ms']??null);
   $n=count($series);
   $facts=['request_samples'=>$n,'request_timeouts'=>$timeouts];
   // Supplied GETs using a Googlebot user agent do not establish crawler identity.
   $concerns=($policy??0)+$denials+$timeouts;
   $emit('A17',$concerns?:($policy===0&&$n&&$last===200&&!$changes?0:null),
    $facts+['robots_denial'=>$policy,'http_failures'=>$denials,'last_http_status'=>is_int($last)?$last:null]);
   $emit('A25',$n<2?null:$changes+$errors+$timeouts,
    $facts+['status_changes'=>$changes,'server_failures'=>$errors]);
  }
  if(!isset($capture['observations'])&&isset($http['response_ms']))
   $out[]=ComparisonChecks::timing(['lab'=>[],'field'=>[]],$basis['capture_sha256'],$lang,$http['response_ms']);
  if(array_key_exists('network',$capture)){
   // One sanitized HTTP log. Repeated requests remain separate, even at the same URL.
   $rows=$capture['network'];
   self::check(is_array($rows)&&array_is_list($rows)&&count($rows)<=1000);
   $bytes=['html'=>0,'css'=>0,'js'=>0];
   $failed=0;
   foreach($rows as $row){
    self::check(is_array($row)&&count($row)===3&&in_array($row['type']??null,['html','css','js','other'],true)
     &&is_int($row['bytes']??null)&&$row['bytes']>=0&&$row['bytes']<=1000000000
     &&is_int($row['status']??null)&&($row['status']===0||($row['status']>=100&&$row['status']<=599)));
    if(isset($bytes[$row['type']]))$bytes[$row['type']]+=$row['bytes'];
    if(!$row['status']||$row['status']>=400)$failed++;
   }
   $emit('C16',$rows?0:null,$rows?['net_html_bytes'=>$bytes['html'],'net_css_bytes'=>$bytes['css'],'net_js_bytes'=>$bytes['js'],'net_code_bytes'=>array_sum($bytes)]:[]);
   $emit('C20',$rows?$failed:null,$rows?['net_requests'=>count($rows),'net_failures'=>$failed]:[]);
  }
  if($http)$raw['assets']['C13']=CaptureSignals::cache($http);
  foreach($raw['assets'] as $id=>[$issues,$facts])$emit($id,$issues,$facts);
  if(($placement=$raw['placement'])!==null){
   $matched=array_sum($placement);
   $emit('B05',(int)($matched===0),['keyword_matches'=>$matched]);
   $emit('B12',(int)!$placement['keyword_titles']+(int)!$placement['keyword_h1'],$placement);
  }
  return $out;
 }
}
