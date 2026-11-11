<?php
declare(strict_types=1);
namespace AIVisiory\Finance;

/** Compares JSON values by meaning, not object-member order (MySQL JSON reorders keys). */
final class CanonicalJson {
 public static function storedValueMatches(string $storedJson,array $candidate):bool {
  try {
   $stored=json_decode($storedJson,false,512,JSON_THROW_ON_ERROR);
   $candidateJson=json_encode($candidate,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
   $expected=json_decode($candidateJson,false,512,JSON_THROW_ON_ERROR);
   return json_encode(self::normalize($stored),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)
    ===json_encode(self::normalize($expected),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  } catch(\JsonException $e) {
   throw new \DomainException('INVALID_QUOTE_JSON',0,$e);
  }
 }
 public static function digest(array $value):string {
  $object=json_decode(json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),false,64,JSON_THROW_ON_ERROR);
  return hash('sha256',json_encode(self::normalize($object),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
 }
 private static function normalize(mixed $value):mixed {
  if($value instanceof \stdClass) {
   $properties=get_object_vars($value);ksort($properties,SORT_STRING);$normalized=new \stdClass();
   foreach($properties as $key=>$child)$normalized->{$key}=self::normalize($child);
   return $normalized;
  }
  if(is_array($value))return array_map(self::normalize(...),$value);
  return $value;
 }
}
