<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\Crawl\{RobotsPolicy,UrlReference};
require_once __DIR__.'/ModifiedDateEvidence.php';
require_once __DIR__.'/PageFocus.php';
require_once __DIR__.'/ContextualLinks.php';

/** Local checks on a single supplied page and its optional HTTP observations. */
final class CaptureSignals {
 private static function requireInput(bool $ok):void{
  if(!$ok)throw new \InvalidArgumentException('INVALID_HTML_INPUT');
 }

 public static function phrases(\DOMXPath $xp,array $capture):array{
  $primary=array_key_exists('primary_keyword',$capture)?PageFocus::keyword($capture['primary_keyword']):null;
  $terms=[];
  if(array_key_exists('secondary_keywords',$capture)){
   $list=$capture['secondary_keywords'];
   self::requireInput(is_array($list)&&array_is_list($list)&&count($list)>0&&count($list)<=20);
   foreach($list as $raw){
    $word=PageFocus::keyword($raw);
    self::requireInput($word!==$primary&&!in_array($word,$terms,true));
    $terms[]=$word;
   }
  }
  if(!$terms&&$primary===null)return [];
  $seen=[];$paragraphs=$hits=$repeated=0;
  foreach($xp->query('//head/title|//body//h1|//body//h2|//body//h3|//body//p[not(ancestor::nav or ancestor::footer or ancestor::header)]') as $node){
   $text=PageFocus::words($node->textContent);
   if($text==='')continue;
   $line=' '.$text.' ';
   foreach($terms as $i=>$term)if(str_contains($line,' '.$term.' '))$seen[$i]=true;
   if($node->nodeName!=='p'||$primary===null)continue;
   $paragraphs++;
   // Lookahead preserves the delimiter for the next non-overlapping match.
   $hits+=preg_match_all('~ '.preg_quote($primary,'~').'(?= )~u',$line);
   if(str_contains($line,' '.$primary.' '.$primary.' '))$repeated++;
  }
  $checks=[];
  if($terms){
   $missing=array_diff(array_keys($terms),array_keys($seen));
   $checks['B06']=[count($missing),['secondary_total'=>count($terms),'secondary_found'=>count($seen),
    'secondary_missing'=>$missing?implode(', ',array_map(static fn($k)=>$k+1,$missing)):'—']];
  }
  if($primary!==null)$checks['B13']=[$paragraphs?$repeated:null,
   ['phrase_paragraphs'=>$paragraphs,'phrase_hits'=>$hits,'phrase_repeats'=>$repeated]];
  return $checks;
 }

 public static function freshness(\DOMXPath $xp,int $days,?string $observed):array{
  self::requireInput($days>=1&&$days<=3650);
  $date=ModifiedDateEvidence::inspect($xp);
  $facts=['review_interval_days'=>$days,'date_review_errors'=>(int)($date['status']==='NEEDS_REVIEW')];
  if($date['status']==='NEEDS_REVIEW')return [1,$facts];
  if(!$observed||$date['status']!=='OBSERVED')return [null,$facts];
  $value=$date['evidence']['unique_normalized_values'][0];
  $utc=new \DateTimeZone('UTC');
  $then=new \DateTimeImmutable($value,$utc);
  $now=new \DateTimeImmutable($observed,$utc);
  $age=(int)$then->setTime(0,0)->diff($now->setTime(0,0))->format('%r%a');
  $future=$then>$now;
  return [(int)($future||$age>$days),$facts+['declared_age_days'=>$age,'future_change'=>(int)$future]];
 }

 public static function cache(array $http):array{
  $headers=$http['headers']['cache-control']??[];
  if(!$headers||($http['status']??null)!==200)return [null,['cache_fields'=>count($headers)]];
  $ages=[];$stop=$revalidate=$invalid=0;
  foreach($headers as $header){
   // Only split commas outside quoted field lists. Unsupported escapes are inconclusive.
   if(substr_count($header,'"')%2||str_contains($header,'\\')){$invalid++;continue;}
   preg_match_all('~(?:[^,"]|"[^"]*")+~',$header,$matches);
   foreach($matches[0] as $part){
    $pair=explode('=',strtolower(trim($part)),2);
    $name=trim($pair[0]);
    if($name==='no-store')$stop=1;
    if($name==='no-cache')$revalidate=1;
    if($name!=='max-age')continue;
    $v=trim($pair[1]??'');
    if(!preg_match('~^(?:"[0-9]{1,10}"|[0-9]{1,10})$~D',$v)){$invalid++;continue;}
    $ages[]=(int)trim($v,'"');
   }
  }
  if(count($ages)>1)$invalid++;
  $ttl=$invalid?null:($ages[0]??null);
  $facts=['cache_fields'=>count($headers),'cache_no_store'=>$stop,'cache_revalidate'=>$revalidate,
   'cache_invalid'=>$invalid,'cache_ttl_seconds'=>$ttl];
  // Private or sensitive HTML can deliberately forbid storage.
  return [$invalid?1:($stop||$revalidate||$ttl!==null?0:null),$facts];
 }

 public static function robots(array $r,string $url):array{
  $facts=[];$unknown=$blocked=0;
  foreach(['OAI-SearchBot','GPTBot','ClaudeBot','PerplexityBot'] as $agent){
   $policy=RobotsPolicy::evaluate($r['body'],$url,$agent,$r['status']);
   $denied=$policy['warnings']?null:match($policy['decision']){'DISALLOWED'=>1,'ALLOWED'=>0,default=>null};
   $facts['deny_'.strtolower(str_replace('-','',$agent))]=$denied;
   if($denied===null)$unknown++;else $blocked+=$denied;
  }
  return [$blocked?:($unknown?null:0),$facts+['bot_unknown'=>$unknown]];
 }

 private static function resolve(string $base,string $href):?string{
  $href=trim($href);
  if($href===''||$href[0]==='#')return null;
  try{return UrlReference::resolve($base,$href);}catch(\InvalidArgumentException){return null;}
 }

 public static function fonts(\DOMXPath $xp,string $base):array{
  $count=$cors=$duplicate=$broken=0;$seen=[];
  foreach($xp->query('//link[@rel and @as]') as $link){
   if(strtolower(trim($link->getAttribute('as')))!=='font'
    ||!in_array('preload',preg_split('/\s+/',strtolower(trim($link->getAttribute('rel')))),true))continue;
   $count++;
   $target=self::resolve($base,$link->getAttribute('href'));
   if($target===null){$broken++;continue;}
   if(isset($seen[$target]))$duplicate++;
   $seen[$target]=true;
   if(!$link->hasAttribute('crossorigin')||!in_array(strtolower(trim($link->getAttribute('crossorigin'))),['','anonymous'],true))$cors++;
  }
  return [$count?$broken+$duplicate+$cors:null,['font_preloads'=>$count,'font_cors_review'=>$cors,'font_duplicates'=>$duplicate,'font_bad_urls'=>$broken]];
 }

 public static function citations(\DOMXPath $xp,string $base):array{
  $count=$broken=0;$seen=[];
  foreach($xp->query('//blockquote[@cite]|//q[@cite]|//cite|//a[@rel]') as $node){
   if($node->nodeName==='a'){
    if($xp->evaluate('boolean(ancestor::cite)',$node)
     ||!in_array('cite',preg_split('/\s+/',strtolower(trim($node->getAttribute('rel')))),true))continue;
    $refs=[$node->getAttribute('href')];
   }elseif($node->nodeName==='cite'){
    $refs=[];
    foreach($xp->query('.//a[@href]',$node) as $a)$refs[]=$a->getAttribute('href');
    if(!$refs){$count++;$broken++;continue;}
   }else $refs=[$node->getAttribute('cite')];
   foreach($refs as $ref){
    $count++;
    $target=self::resolve($base,$ref);
    if($target===null)$broken++;else $seen[$target]=true;
   }
  }
  return [$count?$broken:null,['citation_refs'=>$count,'citation_targets'=>count($seen),'citation_unlinked'=>$broken]];
 }

 public static function navigation(\DOMXPath $xp,string $base):array{
  $count=$vague=$ambiguous=$empty=0;$names=[];
  foreach($xp->query('//a[@href and ancestor::*[self::nav or @role="navigation"] and not(ancestor-or-self::*[@hidden or @inert or @aria-hidden="true" or self::noscript or self::template or self::script or self::style])]') as $node){
   $count++;
   $key=mb_strtolower(ContextualLinks::navigationName($node),'UTF-8');
   if($key===''){$empty++;continue;}
   if(in_array($key,['click here','here','more','learn more','read more','здесь','тут','подробнее','далее','детальніше','далі'],true))$vague++;
   $href=trim($node->getAttribute('href'));
   $target=self::resolve($base,$href);
   $dest=$target===null?$href:$target.(str_contains($href,'#')?'#'.explode('#',$href,2)[1]:'');
   if(isset($names[$key])&&$names[$key]!==$dest)$ambiguous++;
   $names[$key]??=$dest;
  }
  return [$count?$empty+$vague+$ambiguous:null,['menu_links_checked'=>$count,'menu_missing_names'=>$empty,'menu_vague'=>$vague,'menu_conflicts'=>$ambiguous]];
 }
}
