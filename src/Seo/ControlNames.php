<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/ContextualLinks.php';

/** Reuse the same field and action scope in factor results and fix comparisons. */
final class ControlNames {
 private \SplObjectStorage $labels;
 public function __construct(private \DOMXPath $xp){
  // A label names one target. Its options and current field value are not label text.
  $this->labels=new \SplObjectStorage();
  $labelable='self::input[not(translate(@type,"HIDDEN","hidden")="hidden")] or self::select or self::textarea or self::button or self::meter or self::output or self::progress';
  foreach($xp->query('//label[not(ancestor::template or ancestor::noscript)]') as $label){
   $target=$label->hasAttribute('for')?$xp->document->getElementById($label->getAttribute('for')):$xp->query("(.//*[$labelable])[1]",$label)->item(0);
   if(!$target||!$xp->evaluate("boolean($labelable)",$target))continue;
   foreach($xp->query(".//text()[normalize-space()] | .//img/@alt",$label) as $part){
    if(!preg_match('/\S/u',$part->nodeValue)||$xp->evaluate("boolean(ancestor::*[$labelable or self::script or self::style or self::template or self::noscript])",$part))continue;
    $this->labels[$target]=true;
    break;
   }
  }
 }
 public function available(\DOMElement $node):bool{
   return !$node->hasAttribute('disabled')&&!$this->xp->query('ancestor-or-self::*[@hidden or @inert or self::template or self::noscript or self::fieldset[@disabled] or translate(@aria-hidden,"TRUE","true")="true" or translate(@aria-disabled,"TRUE","true")="true"]',$node)->length;
 }
 public function isField(\DOMElement $node):bool{
  return $this->available($node)&&($node->nodeName!=='input'||!in_array(strtolower(trim($node->getAttribute('type'))),['hidden','submit','reset','button','image'],true));
 }
 public function hasLabel(\DOMElement $node):bool{
  return isset($this->labels[$node])||preg_match('/\S/u',$node->getAttribute('aria-label'))||ContextualLinks::referencedLabel($node)!=='';
 }
 public function hasName(\DOMElement $node):bool{
  return isset($this->labels[$node])||ContextualLinks::navigationName($node)!==''||preg_match('/\S/u',$node->getAttribute('title'));
 }
}
