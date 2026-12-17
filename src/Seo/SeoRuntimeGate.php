<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Fail closed before rate limits, HTTP fetches, or database writes when runtime is incomplete. */
final class SeoRuntimeGate {
 public static function missing(?array $capabilities=null):array {
  $capabilities ??= [
   'dom'=>class_exists('DOMDocument'),
   'mbstring'=>function_exists('mb_strlen'),
   'curl'=>function_exists('curl_init'),
  ];
  $missing=[];
  foreach(['dom','mbstring','curl'] as $name){if(empty($capabilities[$name]))$missing[]=$name;}
  return $missing;
 }
 public static function assertReady(?array $capabilities=null):void {
  if(self::missing($capabilities)!==[])throw new \RuntimeException('SEO_RUNTIME_UNAVAILABLE');
 }
}
