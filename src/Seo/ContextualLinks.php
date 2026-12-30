<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\Crawl\UrlReference as Url;
require_once __DIR__.'/../Crawl/UrlReference.php';

final class ContextualLinks {
 /** Text and image alternatives in supplied markup. CSS visibility is unknown. */
 public static function linkText(\DOMNode $node):string {
  if($node instanceof \DOMText)return $node->textContent;
  if(!$node instanceof \DOMElement||$node->hasAttribute('hidden')||$node->hasAttribute('inert')
    ||strtolower(trim($node->getAttribute('aria-hidden')))==='true'
    ||in_array($node->tagName,['script','style','template'],true))return '';
  if($node->tagName==='img')return $node->getAttribute('alt');
  $text='';
  foreach($node->childNodes as $child)$text.=' '.self::linkText($child);
  return $text;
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
