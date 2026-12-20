<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** One bounded static text rule for PageSet and single-page evidence. Not browser rendering. */
final class HtmlTextEvidence {
 public const VERSION='static-readable-text-v513';
 public static function fromDocument(\DOMDocument $doc):array {
  $xp=new \DOMXPath($doc);
  $mains=$xp->query('//main');$articles=$xp->query('//article');
  $scope=$mains->length>0?'main':($articles->length===1?'article':'body');
  $node=$xp->query('//'.$scope)->item(0);$count=0;
  if($node && $scope!=='body'){
   for($ancestor=$node->parentNode;$ancestor instanceof \DOMElement;$ancestor=$ancestor->parentNode){
    if(self::excluded($ancestor,'body')){$node=null;break;}
   }
  }
  $raw=$node?self::walk($node,$scope,0,$count):'';
  $text=preg_replace('/[\p{Z}\s]+/u',' ',$raw);
  if(!is_string($text))throw new \InvalidArgumentException('INVALID_HTML_ENCODING');
  $text=trim($text);
  return ['sentence_text'=>trim(preg_replace('/[^\S\r\n]+/u',' ',$raw)??''),'text'=>$text,'scope'=>$scope,'ambiguous_main'=>$mains->length>1,'method'=>self::VERSION,
   'sha256'=>$text!==''?hash('sha256',$text):null,'chars'=>mb_strlen($text,'UTF-8'),
   'word_count'=>preg_match_all('/[\p{L}\p{N}]+/u',$text)?:0,
   'limitation'=>'Static supplied markup only; first main is selected when ambiguous; external CSS, layout and JavaScript are not evaluated.'];
 }
 private static function excluded(\DOMElement $node,string $scope):bool {
  $tag=strtolower($node->tagName);
  return in_array($tag,['script','style','template','noscript','svg','canvas','nav','aside','form'],true)
   ||($tag==='footer'||($scope==='body'&&$tag==='header'))||$node->hasAttribute('hidden')
   ||strtolower(trim($node->getAttribute('aria-hidden')))==='true'
   ||preg_match('/(?:^|;)\s*(?:display\s*:\s*none|visibility\s*:\s*hidden)\s*(?:!important\s*)?(?:;|$)/i',$node->getAttribute('style'));
 }
 public static function visibleHeading(\DOMElement $node):bool {
  $count=0;
  if(trim(self::walk($node,'body',0,$count))==='')return false;
  for($p=$node->parentNode;$p instanceof \DOMElement;$p=$p->parentNode){
   if(self::excluded($p,'body'))return false;
  }
  return true;
 }
 private static function walk(\DOMNode $node,string $scope,int $depth,int &$count):string {
  if($depth>128||++$count>50000)throw new \InvalidArgumentException('HTML_COMPLEXITY_LIMIT');
  if($node instanceof \DOMText)return (string)$node->nodeValue;
  if(!$node instanceof \DOMElement)return '';
  $tag=strtolower($node->tagName);
  if(self::excluded($node,$scope))return '';
  $block=in_array($tag,['main','article','body','header','footer','section','div','p','br','hr','h1','h2','h3','h4','h5','h6','ul','ol','li','dl','dt','dd','table','tr','td','th','blockquote','pre','figure','figcaption'],true);
  $out=$block?"\n":'';
  foreach($node->childNodes as $child)$out.=self::walk($child,$scope,$depth+1,$count);
  return $out.($block?"\n":'');
 }
}
