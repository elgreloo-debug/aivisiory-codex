<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
/** Opt-in pilot row ceiling. Does not claim source-byte, queue or time limits. */
final class PilotLimits {
 public const MAX_ROWS=10000;
 public static function enabled():bool{
  $flag=getenv('AIVISIORY_PILOT_LIMITS');
  if($flag===false||$flag===''||$flag==='NO')return false;
  if($flag!=='YES')throw new \RuntimeException('PILOT_LIMITS_CONFIGURATION');
  return true;
 }
 public static function rows(int $count):void{
  if($count<0)throw new \InvalidArgumentException('INVALID_ROWS');
  if(self::enabled()&&$count>self::MAX_ROWS)throw new \InvalidArgumentException('PILOT_ROW_LIMIT');
 }
}
