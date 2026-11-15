<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
/** Server-owned receipt. Client metadata cannot set this reserved field. */
final class SourceFileReceipt {
 public static function attach(array $metadata,?array $receipt):array {
  if($receipt===null)return $metadata;
  if(array_keys($receipt)!==['sha256','bytes','format','request_key']||!is_string($receipt['sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$receipt['sha256'])||!is_int($receipt['bytes'])||$receipt['bytes']<1||!in_array($receipt['format'],['csv','ndjson','jsonl','json'],true)||!is_string($receipt['request_key'])||!preg_match('/^[a-f0-9]{32}$/D',$receipt['request_key']))throw new \InvalidArgumentException('INVALID_SOURCE_RECEIPT');
  PilotLimits::sourceBytes($receipt['bytes']);$metadata['_source_file']=$receipt;return $metadata;
 }
}
