<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;

/** Copy only dashboard filter values. Destination, project and locale stay under local control. */
final class HistoryReturn {
 private const KEYS=['report_url','report_status','report_from','report_to','report_sort','report_page',
  'service_q','service_kind','service_state','service_number','service_from','service_to','service_order','service_page','service_blocks','report_blocks'];
 public static function filters(array $input):array {
  $out=[];
  foreach(self::KEYS as $key){
   $v=$input[$key]??null;
   if(is_string($v)&&$v!==''&&strlen($v)<=(in_array($key,['report_url','service_q'],true)?800:64)&&mb_check_encoding($v,'UTF-8'))$out[$key]=$v;
  }
  return $out;
 }
}
