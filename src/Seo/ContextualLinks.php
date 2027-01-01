<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\Crawl\UrlReference as Url;
require_once __DIR__.'/../Crawl/UrlReference.php';

final class ContextualLinks {
 /** Text and image alternatives in supplied markup. CSS visibility is unknown. */
 public static function linkText(\DOMNode $node,bool $referenced=false):string {
  if($node instanceof \DOMText)return $node->textContent;
  if(!$node instanceof \DOMElement||(!$referenced&&($node->hasAttribute('hidden')||$node->hasAttribute('inert')
    ||strtolower(trim($node->getAttribute('aria-hidden')))==='true'))
    ||in_array($node->tagName,['script','style','template','noscript'],true))return '';
  if($node->tagName==='img')return $node->getAttribute('alt');
  $text='';
  foreach($node->childNodes as $child)$text.=' '.self::linkText($child,$referenced);
  return $text;
 }
 /** One level of ID references, in author order. Never follow a reference chain. */
 public static function referencedLabel(\DOMElement $node):string {
  if(!$node->hasAttribute('aria-labelledby'))return '';
  $parts=[];
  foreach(preg_split('/\s+/', $node->getAttribute('aria-labelledby'),-1,PREG_SPLIT_NO_EMPTY) as $id){
   if(isset($parts[$id]))continue;
   $target=$node->ownerDocument->getElementById($id);
   if(!$target||$target===$node)continue;
   for($parent=$target;$parent instanceof \DOMElement;$parent=$parent->parentNode){
    if(in_array($parent->tagName,['script','style','template','noscript'],true))continue 2;
   }
   $label=$target->getAttribute('aria-label');
   $hidden=$target->hasAttribute('hidden')||strtolower(trim($target->getAttribute('aria-hidden')))==='true';
   $parts[$id]=preg_match('/\S/u',$label)?$label:self::linkText($target,$hidden);
  }
  return trim(preg_replace('/\s+/u',' ',implode(' ',$parts)));
 }
 /** Static name estimate for navigation, separate from visible SEO anchor text. */
 public static function navigationName(\DOMElement $node):string {
  $name=self::referencedLabel($node);
  if($name!=='')return $name;
  $label=$node->getAttribute('aria-label');
  return trim(preg_replace('/\s+/u',' ',preg_match('/\S/u',$label)?$label:self::linkText($node)));
 }
 /** Resolve against the document base, but compare origins against the page. */
 public static function inspect(\DOMXPath $xp,string $url,string $base):array {
  $inside=$context=$invalid=0;
  try{$origin=Url::origin($url);}catch(\InvalidArgumentException){return [];}
  foreach($xp->query('//a[@href and not(ancestor-or-self::*[self::template or self::noscript or @hidden or @inert or translate(@aria-hidden,"TRUE","true")="true"])]') as $link){
   $ref=trim($link->getAttribute('href'));
   if($ref===''||$ref[0]==='#'||preg_match('~^(?!https?:)[a-z][a-z0-9+.\-]*:~i',$ref))continue;
   try{$target=Url::resolve($base,$ref);$same=Url::origin($target)===$origin;}
   catch(\InvalidArgumentException){$invalid++;continue;}
   if(!$same)continue;
   $inside++;
   if($xp->evaluate('boolean(ancestor::p and (ancestor::article or ancestor::main) and not(ancestor::nav or ancestor::footer or ancestor::header or ancestor::aside))',$link))$context++;
  }
  return ['internal_count'=>$inside,'in_body_paragraphs'=>$context,'unresolved_hrefs'=>$invalid];
 }
}
