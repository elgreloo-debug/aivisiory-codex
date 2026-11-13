<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
/** Opt-in pilot row ceiling and client source-file policy. No server source-byte or time enforcement; queue caps apply only to GroqJobService. */
final class PilotLimits {
 public const MAX_ROWS=10000,MAX_SOURCE_FILE_BYTES=16777216,MAX_ACTIVE_JOBS=1,MAX_QUEUED_JOBS=2;
 public static function enabled():bool{
  $flag=getenv('AIVISIORY_PILOT_LIMITS');
  if($flag===false||$flag===''||$flag==='NO')return false;
  if($flag!=='YES')throw new \RuntimeException('PILOT_LIMITS_CONFIGURATION');
  return true;
 }
 /** Client File.size policy only; normalized server byte budgets remain independent. */
 public static function sourceFileBytes(int $technicalMaximum):int{
  if($technicalMaximum<1)throw new \InvalidArgumentException('INVALID_SOURCE_FILE_LIMIT');
  return self::enabled()?min($technicalMaximum,self::MAX_SOURCE_FILE_BYTES):$technicalMaximum;
 }
 public static function rows(int $count):void{
  if($count<0)throw new \InvalidArgumentException('INVALID_ROWS');
  if(self::enabled()&&$count>self::MAX_ROWS)throw new \InvalidArgumentException('PILOT_ROW_LIMIT');
 }
}
