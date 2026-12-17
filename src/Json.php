<?php
declare(strict_types=1);
namespace AIVisiory\Serialization;
/** Round-trip JSON for durable numeric data and its hashes; no key reordering. */
final class Json {
 public static function encode(mixed $value,int $flags=0,int $depth=512):string {
  $previous=ini_get('serialize_precision');
  try {
   if(ini_set('serialize_precision','-1')===false)throw new \RuntimeException('JSON_PRECISION_UNAVAILABLE');
   return json_encode($value,$flags|JSON_THROW_ON_ERROR,$depth);
  }finally{if($previous!==false)ini_set('serialize_precision',$previous);}
 }
}
