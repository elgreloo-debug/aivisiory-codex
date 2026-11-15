<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
/** Opt-in import row/source-file policy. Queue admission and worker deadlines have separate enforcement. */
final class PilotLimits {
 public const MAX_ROWS=10000,MAX_SOURCE_FILE_BYTES=16777216,MAX_ACTIVE_JOBS=1,MAX_QUEUED_JOBS=2;
 public static function enabled():bool{
  $flag=getenv('AIVISIORY_PILOT_LIMITS');
  if($flag===false||$flag===''||$flag==='NO')return false;
  if($flag!=='YES')throw new \RuntimeException('PILOT_LIMITS_CONFIGURATION');
  return true;
 }
 /** Source-file ceiling; normalized chunk budgets remain independent. */
 public static function sourceFileBytes(int $technicalMaximum):int{
  if($technicalMaximum<1)throw new \InvalidArgumentException('INVALID_SOURCE_FILE_LIMIT');
  return self::enabled()?min($technicalMaximum,self::MAX_SOURCE_FILE_BYTES):$technicalMaximum;
 }
 /** Use only for bytes actually measured from the source, never client-declared sizes. */
 public static function sourceBytes(int $count):void{
  if($count<0)throw new \InvalidArgumentException('INVALID_SOURCE_FILE_SIZE');
  if(self::enabled()&&$count>self::MAX_SOURCE_FILE_BYTES)throw new \InvalidArgumentException('PILOT_SOURCE_FILE_LIMIT');
 }
 public static function rows(int $count):void{
  if($count<0)throw new \InvalidArgumentException('INVALID_ROWS');
  if(self::enabled()&&$count>self::MAX_ROWS)throw new \InvalidArgumentException('PILOT_ROW_LIMIT');
 }
}
