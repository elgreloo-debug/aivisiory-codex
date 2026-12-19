<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\Crawl\UrlReference as Url;
use AIVisiory\ServiceWorkbench\Input;

/** Compare the declared language URLs with a closed set of supplied HTML snapshots. */
final class LocaleCluster {
 private static function tag(string $s):bool {
  return (bool)preg_match('/^[a-z]{2,3}(?:-[a-z]{4})?(?:-(?:[a-z]{2}|[0-9]{3}))?$/D',$s);
 }
 private static function reject():never {throw new \InvalidArgumentException('INVALID_HTML_INPUT');}
 private static function head(string $html,string $url):array {
  $doc=new \DOMDocument();
  $prev=libxml_use_internal_errors(true);
  try{$doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}
  finally{libxml_clear_errors();libxml_use_internal_errors($prev);}
  $xp=new \DOMXPath($doc);
  if($xp->query('//*')->length>4000)self::reject();
  $base=$url;
  $baseTag=$xp->query('/html/head/base[@href]')->item(0);
  if($baseTag)$base=Url::resolve($url,trim($baseTag->getAttribute('href')));
  $refs=$canon=[];
  $bad=0;
  foreach($xp->query('/html/head/link[@rel]') as $node){
   $rel=preg_split('/\s+/',strtolower(trim($node->getAttribute('rel'))));
   $alt=in_array('alternate',$rel,true)&&$node->hasAttribute('hreflang');
   $canonical=in_array('canonical',$rel,true);
   if(!$alt&&!$canonical)continue;
   $raw=trim($node->getAttribute('href'));
   $to=null;
   if($raw!==''&&!str_contains($raw,'#')){
    try{$to=Url::resolve($base,$raw);}catch(\InvalidArgumentException){}
   }
   if($canonical)$canon[]=$to;
   if(!$alt)continue;
   $lang=strtolower(trim($node->getAttribute('hreflang')));
   if((!self::tag($lang)&&$lang!=='x-default')||!$to||!preg_match('~^https?://~i',$raw)||isset($refs[$lang])||$canonical){
    $bad++;
    continue;
   }
   $refs[$lang]=$to;
  }
  return [$refs,$canon,$bad];
 }
 public static function check(string $url,string $html,mixed $cluster,callable $add):void {
  if(!is_array($cluster)||array_diff(array_keys($cluster),['language','translations']))self::reject();
  $main=strtolower(Input::text($cluster['language']??null,16));
  if(!self::tag($main))self::reject();
  $urls=[$main=>$url];$pages=[$main=>$html];
  foreach(Input::rows($cluster['translations']??null,8) as $row){
   if(array_diff(array_keys($row),['language','url','html']))self::reject();
   $lang=strtolower(Input::text($row['language']??null,16));
   $target=Input::url($row['url']??null);
   if(!self::tag($lang)||isset($urls[$lang])||in_array($target,$urls,true)||str_contains($row['url'],'#'))self::reject();
   $urls[$lang]=$target;
   $pages[$lang]=isset($row['html'])?Input::text($row['html'],50000):null;
   if(array_key_exists('html',$row)&&$pages[$lang]===null)self::reject();
  }
  $missing=$bad=$foreign=$returns=$canonical=$local=0;
  $rows=[];
  foreach($pages as $lang=>$snapshot){
   if($snapshot===null){$missing++;continue;}
   [$refs,$canon,$errors]=self::head($snapshot,$urls[$lang]);
   $bad+=$errors;
   foreach($urls as $key=>$expected){
    if(($refs[$key]??null)===$expected)continue;
    if($key===$lang||$lang===$main)$bad++;
    else $returns++;
   }
   foreach($refs as $key=>$target)if($key!=='x-default'&&!isset($urls[$key]))$foreign++;
   if($canon!==[$urls[$lang]]){
    if($lang===$main)$local++;
    else $canonical++;
   }
   if($errors||$canon!==[$urls[$lang]]||array_diff_assoc($urls,$refs))$rows[]=$lang;
  }
  $basis=['brief_sha256'=>hash('sha256',json_encode($cluster,JSON_THROW_ON_ERROR)),'locale_pages'=>count($urls),'missing_snapshots'=>$missing];
  if($rows)$basis['flagged_languages']=implode(', ',$rows);
  // Known defects survive missing pages. A clean partial sample cannot establish zero.
  $emit=static function(string $id,string $field,int $count,bool $incomplete)use($add,$basis){
   $value=$incomplete&&$count===0?null:$count;
   $add($id,$value===null?null:$value>0,$basis+[$field=>$value]);
  };
  $basis['outside_cluster']=$foreign;
  $emit('A22','alternate_errors',$bad,$missing||$foreign);
  $emit('N10','return_errors',$returns,$missing||$foreign);
  $emit('A31','canonical_errors',$local,false);
  $emit('N15','translation_canonical_errors',$canonical,$missing>0);
 }
}
