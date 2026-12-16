<?php
declare(strict_types=1);
namespace AIVisiory\Services;
require_once __DIR__.'/../ServiceWorkbench/PilotLimits.php';
/** Trusted local PHP child policy, not an OS/container RSS/CPU limit. */
final class OfflineWorkerLimits {
 public const MAX_SECONDS=300,MEMORY_MIB=256;
 public static function seconds(int $requested):int {
  if($requested<1||$requested>3600)throw new \InvalidArgumentException('INVALID_PROCESS_LIMIT');
  return \AIVisiory\ServiceWorkbench\PilotLimits::enabled()?min($requested,self::MAX_SECONDS):$requested;
 }
 /** Script/arguments are server-owned; never accepts a browser command. */
 public static function command(string $script,array $arguments=[]):array {
  if(!is_file($script)||is_link($script))throw new \InvalidArgumentException('INVALID_WORKER_SCRIPT');
  foreach($arguments as $arg)if(!is_string($arg)||str_contains($arg,"\0"))throw new \InvalidArgumentException('INVALID_WORKER_ARGUMENT');
  $binary=in_array(PHP_SAPI,['cli','cli-server'],true)?PHP_BINARY:'/usr/local/bin/php';
  $options=\AIVisiory\ServiceWorkbench\PilotLimits::enabled()?['-d','memory_limit='.self::MEMORY_MIB.'M']:[];
  return [$binary,...$options,$script,...$arguments];
 }
}
