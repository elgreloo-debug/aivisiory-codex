<?php
declare(strict_types=1);
namespace AIVisiory\Operations;
/** Parse CLI retention before opening keys, database connections or archives. */
final class BackupArguments {
 public static function keep(string $value):int {
  if(!preg_match('/^[1-9][0-9]{0,2}$/D',$value)||(int)$value>365)throw new \InvalidArgumentException('INVALID_BACKUP_ROTATION');
  return (int)$value;
 }
}
