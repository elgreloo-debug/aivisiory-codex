<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
/** Preserve JSON numeric literals until PHP/Analytics validation; no browser number reserialization. */
final class JsonDatasetChunk {
 public const MAX_BYTES=200000;
 public static function decode(mixed $text):array {
  if(!is_string($text)||$text===''||strlen($text)>self::MAX_BYTES)throw new \InvalidArgumentException('INVALID_BODY');
  // The outer array adds one container to the file reader's15-container row limit.
  $rows=json_decode($text,true,17,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);
  if(!is_array($rows)||!array_is_list($rows)||!$rows||count($rows)>500)throw new \InvalidArgumentException('INVALID_ROWS');
  foreach($rows as $row)if(!is_array($row)||array_is_list($row)||!$row)throw new \InvalidArgumentException('INVALID_ROWS');
  return $rows;
 }
}
