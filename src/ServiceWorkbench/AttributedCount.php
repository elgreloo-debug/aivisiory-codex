<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
/** Nonnegative attributed event counts, six decimal places. Money never uses this type. */
final class AttributedCount {
 public const MAX_TOTAL=9007199254740991;
 private static function parts(mixed $value,int $max):array {
  if(is_int($value)){$text=(string)$value;}
  elseif(is_float($value)){
   if(!is_finite($value)||$value<0||$value>$max)throw new \InvalidArgumentException('INVALID_ATTRIBUTED_COUNT');
   $text=number_format($value,6,'.','');
   if((float)$text!==$value)throw new \InvalidArgumentException('ATTRIBUTION_PRECISION_LOSS');
  }elseif(is_string($value)){$text=$value;}
  else throw new \InvalidArgumentException('INVALID_ATTRIBUTED_COUNT');
  if(!preg_match('/^(0|[1-9][0-9]{0,15})(?:\.([0-9]{1,20}))?$/D',$text,$m))throw new \InvalidArgumentException('INVALID_ATTRIBUTED_COUNT');
  $fraction=rtrim($m[2]??'','0');if(strlen($fraction)>6)throw new \InvalidArgumentException('ATTRIBUTION_PRECISION_LOSS');
  $whole=(int)$m[1];$fraction=(int)str_pad($fraction,6,'0');if($whole>$max||($whole===$max&&$fraction!==0))throw new \InvalidArgumentException('ATTRIBUTION_TOTAL_TOO_LARGE');
  return [$whole,$fraction];
 }
 private static function value(int $whole,int $fraction):int|float {
  if($fraction===0)return $whole;
  $fixed=$whole.'.'.str_pad((string)$fraction,6,'0',STR_PAD_LEFT);$numeric=(float)$fixed;
  if(number_format($numeric,6,'.','')!==$fixed)throw new \InvalidArgumentException('ATTRIBUTION_PRECISION_LOSS');
  return $numeric;
 }
 public static function normalize(mixed $value):int|float {
  [$whole,$fraction]=self::parts($value,1000000000000);return self::value($whole,$fraction);
 }
 public static function add(int|float $left,int|float $right):int|float {
  [$a,$af]=self::parts($left,self::MAX_TOTAL);[$b,$bf]=self::parts($right,self::MAX_TOTAL);
  $fraction=$af+$bf;$carry=intdiv($fraction,1000000);$whole=$a+$b+$carry;
  if($whole>self::MAX_TOTAL)throw new \InvalidArgumentException('ATTRIBUTION_TOTAL_TOO_LARGE');
  return self::value($whole,$fraction%1000000);
 }
}
