<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Parsed declarations only; no computed visibility, intent or ranking inference. */
final class OnPageMetadata {
 public const VERSION='on-page-metadata-20261103';
 /** DOMDocument treats template content as children, unlike a browser.
  * Only call on a private analysis document. Keep the original input for hashes. */
 public static function analysisDom(\DOMDocument $doc):\DOMXPath {
  $xp=new \DOMXPath($doc);
  foreach(iterator_to_array($xp->query('//template[not(ancestor::template)]')) as $template)
   $template->parentNode?->removeChild($template);
  return $xp;
 }
 public static function text(string $text):string {
  return trim(preg_replace('/[\p{Z}\s]+/u',' ',$text)??'');
 }
 public static function fromDom(\DOMXPath $xp):array {
  $titles=[];$descriptions=[];$h1=[];$sequence=[];$jumps=[];$empty=0;$emptySecondary=0;$previous=0;
  foreach($xp->query('//head/title') as $node)$titles[]=self::text($node->textContent);
  foreach($xp->query('//head/meta[@name]') as $node)if(strtolower($node->getAttribute('name'))==='description')$descriptions[]=self::text($node->getAttribute('content'));
  foreach($xp->query('//*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6][not(ancestor::template)]') as $node){
   $level=(int)substr($node->nodeName,1);$text=self::text($node->textContent);
   if($level===1)$h1[]=$text;
   if($text===''){$empty++;if($level>1)$emptySecondary++;}
   $sequence[]=['level'=>$level,'text'=>$text];
   if($previous>0&&$level>$previous+1)$jumps[]=['from'=>$previous,'to'=>$level];
   $previous=$level;
  }
  return ['title_texts'=>$titles,'description_texts'=>$descriptions,'h1_texts'=>$h1,'heading_sequence'=>$sequence,'heading_level_jumps'=>$jumps,'empty_headings'=>$empty,'empty_secondary_headings'=>$emptySecondary];
 }
}
