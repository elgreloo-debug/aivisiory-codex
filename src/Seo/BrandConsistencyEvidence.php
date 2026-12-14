<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Compare an explicitly supplied brand label with page title and social title declarations.
 * No inference of brand identity from arbitrary text and no external verification.
 */
final class BrandConsistencyEvidence {
 public static function inspect(?string $brand, array $titles):array {
  $brand=is_string($brand)?trim($brand):'';
  if(strlen($brand)>200)throw new \InvalidArgumentException('BRAND_TOO_LONG');
  $fields=['html_title','og_title','twitter_title'];$checked=0;$matches=0;$missing=[];$present=[];
  foreach($fields as $field){
   $value=$titles[$field]??null;
   if(!is_string($value)||trim($value)==='')continue;
   if(strlen($value)>2048)throw new \InvalidArgumentException('TITLE_TOO_LONG');
   $checked++;$present[]=$field;
   if($brand!=='' && self::containsBrandLabel($value,$brand))$matches++;
   else $missing[]=$field;
  }
  return ['status'=>$brand===''||$checked===0?'NOT_MEASURED':($matches===$checked?'OBSERVED':'NEEDS_REVIEW'),
   'brand_reference_supplied'=>$brand!=='','brand_reference'=>$brand!==''?$brand:null,'checked_title_declarations'=>$checked,
   'matching_title_declarations'=>$brand===''?null:$matches,'nonmatching_title_fields'=>$brand===''?[]:$missing,
   'present_title_fields'=>$present,'source'=>'EXPLICIT_BRAND_REFERENCE_AND_HTML_ONLY',
   'limitation'=>'Literal brand label comparison only; no proof of brand identity, entity recognition or search performance.'];
 }
 /** Unicode-aware whole-label comparison, independent of mbstring.
  * Prevents matching short brand labels inside unrelated words (e.g. AND in CANDY).
  */
 private static function containsBrandLabel(string $title,string $brand):bool {
  if(!preg_match('//u',$title)||!preg_match('//u',$brand))return false;
  $quoted=preg_quote($brand,'~');
  return preg_match('~(?<![\p{L}\p{N}\p{M}])'.$quoted.'(?![\p{L}\p{N}\p{M}])~iu',$title)===1;
 }
}
