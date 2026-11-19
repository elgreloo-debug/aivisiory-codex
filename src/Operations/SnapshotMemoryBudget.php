<?php
declare(strict_types=1);
namespace AIVisiory\Operations;
final class SnapshotMemoryBudget {
 public static function bytes(string $setting):int {
  $s=trim($setting);if($s==='-1')return PHP_INT_MAX;if(!preg_match('/^([0-9]+)\s*([KMG]?)$/iD',$s,$m))throw new \RuntimeException('UNKNOWN_MEMORY_LIMIT');
  $factor=1024**match(strtoupper($m[2])){'K'=>1,'M'=>2,'G'=>3,default=>0};if((float)$m[1]>PHP_INT_MAX/$factor)return PHP_INT_MAX;return (int)$m[1]*$factor;
 }
 public static function assertCapacity(int $bytes,int $copies=4):void {
  if($bytes<0||$copies<1||$copies>64)throw new \InvalidArgumentException('INVALID_MEMORY_BUDGET');$limit=self::bytes((string)ini_get('memory_limit'));$available=$limit-memory_get_usage(true);
  foreach(['/sys/fs/cgroup/memory.max'=>'/sys/fs/cgroup/memory.current','/sys/fs/cgroup/memory/memory.limit_in_bytes'=>'/sys/fs/cgroup/memory/memory.usage_in_bytes'] as $maximum=>$current)if(is_readable($maximum)&&is_readable($current)){$max=trim((string)file_get_contents($maximum));$used=trim((string)file_get_contents($current));if(ctype_digit($max)&&ctype_digit($used))$available=min($available,max(0,(int)$max-(int)$used));}
  if(is_readable('/proc/meminfo')&&preg_match('/^MemAvailable:\s*([0-9]+)\s+kB/m',(string)file_get_contents('/proc/meminfo'),$ram))$available=min($available,(int)$ram[1]*1024);
  if($bytes>(PHP_INT_MAX-16777216)/$copies||$bytes*$copies+16777216>$available)throw new \LengthException('BACKUP_MEMORY_BUDGET_EXCEEDED');
 }
}
