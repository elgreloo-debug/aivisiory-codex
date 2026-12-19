<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\Crawl\UrlReference;

/** Local HTML observations only. Never execute CSS or script bodies. */
final class PageFocus {
 private static function words(string $s):string {
  return trim(preg_replace('/[^\p{L}\p{N}\p{M}]+/u',' ',mb_strtolower($s,'UTF-8')));
 }

 public static function keyword(mixed $input):string {
  if(!is_string($input)||strlen($input)>512||!preg_match('/^[^\p{C}]+$/uD',$input)
   ||mb_strlen($input,'UTF-8')>120||($phrase=self::words($input))==='')
   throw new \InvalidArgumentException('INVALID_HTML_INPUT');
  return $phrase;
 }

 public static function placement(\DOMXPath $xp,string $phrase):array {
  // Keep fields separate so a phrase cannot span unrelated headings or paragraphs.
  $fields=['keyword_titles'=>'//head/title','keyword_h1'=>'//body//h1',
   'keyword_descriptions'=>'//head/meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="description"]/@content',
   'keyword_paragraphs'=>'//body//p[not(ancestor::nav or ancestor::footer or ancestor::header)]'];
  $facts=[];
  foreach($fields as $key=>$path){
   $facts[$key]=0;
   foreach($xp->query($path) as $node){
    if(str_contains(' '.self::words($node->textContent).' ',' '.$phrase.' '))$facts[$key]++;
   }
  }
  return $facts;
 }

 public static function assets(\DOMXPath $xp,string $base):array {
  $seen=[];
  $css=$js=$sync=$headCss=$repeatCss=$repeatJs=$deferred=$badCss=$badJs=0;
  foreach($xp->query('//link[@href]|//script[@src]') as $node){
   $style=$node->tagName==='link';
   $head=$node->parentNode?->nodeName==='head';
   $type=strtolower(trim(explode(';',$node->getAttribute('type'))[0]));
   if($style){
    $rel=preg_split('/\s+/',strtolower(trim($node->getAttribute('rel'))));
    if(!in_array('stylesheet',$rel,true)||in_array('alternate',$rel,true)||$node->hasAttribute('disabled')
      ||!in_array($type,['','text/css'],true)||in_array(strtolower(trim($node->getAttribute('media'))),['print','not all'],true))continue;
   }elseif(!in_array($type,['','module','application/javascript','text/javascript','text/ecmascript','application/ecmascript'],true)||$node->hasAttribute('nomodule'))continue;
   $ref=trim($node->getAttribute($style?'href':'src'));
   if($ref===''||str_starts_with($ref,'#'))continue;
   try{$url=UrlReference::resolve($base,$ref);}
   catch(\InvalidArgumentException){if($style)$badCss++;else $badJs++;continue;}
   $key=($style?'css:':'js:').$url;
   if($style){
    $css++;
    if($head)$headCss++;
    if(isset($seen[$key]))$repeatCss++;
   }else{
    $js++;
    if(isset($seen[$key]))$repeatJs++;
    if($type==='module'||$node->hasAttribute('async')||$node->hasAttribute('defer'))$deferred++;
    elseif($head)$sync++;
   }
   $seen[$key]=true;
  }
  return [
   'C07'=>[$headCss+$sync,['focus_head_css'=>$headCss,'focus_sync_js'=>$sync]],
   'C08'=>[$repeatCss+$badCss,['focus_css'=>$css,'focus_css_repeats'=>$repeatCss,'focus_css_bad'=>$badCss]],
   'C09'=>[$repeatJs+$badJs+$sync,['focus_js'=>$js,'focus_js_repeats'=>$repeatJs,'focus_js_bad'=>$badJs,'focus_async'=>$deferred]],
  ];
 }
}
