<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Deterministic question/answer proximity in supplied HTML; no semantic correctness or AI visibility claims. */
final class AnswerStructureEvidence {
 public static function inspect(\DOMXPath $xp):array {
  $questions=0;$answered=0;$unanswered=0;$samples=[];
  foreach($xp->query('//main//*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6] | //body//*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6][not(ancestor::main)]') as $heading){
   $label=trim(preg_replace('/\s+/u',' ',$heading->textContent)??'');
   if($label===''||strlen($label)>300||!preg_match('/[?？]$/u',$label))continue;
   $questions++;
   $node=$heading->nextSibling;$text='';$steps=0;
   while($node!==null&&$steps++<12){
    if($node instanceof \DOMElement&&preg_match('/^h[1-6]$/i',$node->tagName))break;
    if($node instanceof \DOMElement&&in_array(strtolower($node->tagName),['p','ul','ol','div','section'],true)){
     $text=trim(preg_replace('/\s+/u',' ',$node->textContent)??'');
     if($text!=='')break;
    }
    $node=$node->nextSibling;
   }
   $hasAnswer=$text!=='' && (preg_match_all('/[\p{L}\p{N}]+/u',$text)?:0)>=5;
   if($hasAnswer)$answered++;else $unanswered++;
   if(count($samples)<10)$samples[]=['heading'=>mb_substr_safe($label,180),'has_nearby_text'=>$hasAnswer];
  }
  return ['source'=>'HTML_ONLY','question_headings'=>$questions,'nearby_answer_candidates'=>$answered,'missing_nearby_answer_candidates'=>$unanswered,'samples'=>$samples,'limitation'=>'Proximity and minimum word count only. No verification of answer relevance, factual accuracy, intent satisfaction or AI citations.'];
 }
}
function mb_substr_safe(string $value,int $max):string {return function_exists('mb_substr')?mb_substr($value,0,$max,'UTF-8'):substr($value,0,$max);}
