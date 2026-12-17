<?php
declare(strict_types=1);
namespace AIVisiory\Serialization;
require_once __DIR__.'/Json.php';

final class HistoryNumberPrecision {
 /** Only after syntax validation. Ignore strings, including escaped quotes and URL digits. */
 public static function requireRoundTripNumbers(string $json):void {
  $size=strlen($json);
  for($i=0;$i<$size;){
   $char=$json[$i];
   if($char==='"'){
    ++$i;
    while($i<$size){
     if($json[$i]==='"'){++$i;break;}
     $i+=($json[$i]==='\\'?2:1);
    }
    continue;
   }
   if($char!=='-'&&($char<'0'||$char>'9')){++$i;continue;}
   $length=strspn($json,'-+0123456789.eE',$i);
   $literal=substr($json,$i,$length);
   $i+=$length;
   // Integer limits are enforced by the metric contract.
   if(strpbrk($literal,'.eE')===false)continue;
   $number=(float)$literal;
   if(!is_finite($number)||self::decimalParts($literal)!==self::decimalParts(Json::encode($number))){
    throw new \InvalidArgumentException('HISTORY_PRECISION_LOSS');
   }
  }
 }
 private static function decimalParts(string $literal):array {
  [$mantissa,$power]=array_pad(explode('e',strtolower($literal),2),2,'0');
  $point=strpos($mantissa,'.');
  $fraction=$point===false?0:strlen($mantissa)-$point-1;
  $digits=ltrim(str_replace('.','',$mantissa),'-0');
  if($digits==='')return ['0',0];
  $significant=rtrim($digits,'0');
  return [($literal[0]==='-'?'-':'').$significant,(int)$power-$fraction+strlen($digits)-strlen($significant)];
 }
}
