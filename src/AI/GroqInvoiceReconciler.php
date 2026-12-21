<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/GroqModelPolicy.php';
/** Matches supplied canonical invoice rows to server receipt exports; no origin attestation or charge. */
final class GroqInvoiceReconciler {
 private static function rows(array $rows):array {
  if(PHP_INT_SIZE<8||!array_is_list($rows)||count($rows)>10000)throw new \InvalidArgumentException('INVALID_INVOICE_ROWS');$out=[];
  foreach($rows as $r){$hashed=is_array($r)&&array_key_exists('request_id_sha256',$r);$idKey=$hashed?'request_id_sha256':'provider_request_id';$keys=[$idKey,'model','currency','prompt_tokens','completion_tokens','amount_micro_usd'];
   if(!is_array($r)||count($r)!==6||array_diff(array_keys($r),$keys)||!is_string($r[$idKey]??null)||!preg_match($hashed?'/^[a-f0-9]{64}$/D':'/^[A-Za-z0-9_-]{1,128}$/D',$r[$idKey])||!in_array($r['model']??null,[GroqModelPolicy::FULL,GroqModelPolicy::SMALL],true)||($r['currency']??null)!=='USD')throw new \InvalidArgumentException('INVALID_INVOICE_ROW');
   foreach(['prompt_tokens','completion_tokens','amount_micro_usd'] as $key)if(!is_int($r[$key])||$r[$key]<0||$r[$key]>1000000000)throw new \InvalidArgumentException('INVALID_INVOICE_AMOUNT');
   $key=$hashed?$r[$idKey]:hash('sha256',$r[$idKey]);if(isset($out[$key]))throw new \InvalidArgumentException('DUPLICATE_PROVIDER_REQUEST');$out[$key]=[];foreach(array_slice($keys,1) as $field)$out[$key][$field]=$r[$field];
  }return $out;
 }
 public static function compare(array $receipts,array $invoice):array {
  $a=self::rows($receipts);$b=self::rows($invoice);$diff=[];$matched=0;$receiptTotal=0;$invoiceTotal=0;
  foreach($a as $r)$receiptTotal+=$r['amount_micro_usd'];foreach($b as $r)$invoiceTotal+=$r['amount_micro_usd'];
  foreach(array_unique(array_merge(array_keys($a),array_keys($b))) as $id){$reason=!isset($a[$id])?'INVOICE_WITHOUT_RECEIPT':(!isset($b[$id])?'RECEIPT_WITHOUT_INVOICE':($a[$id]!==$b[$id]?'ROW_MISMATCH':null));if($reason)$diff[]=['request_id_sha256'=>$id,'reason'=>$reason];else $matched++;}
  return ['status'=>$diff?'MISMATCH':(!$a?'NO_DATA':'MATCHED_UNVERIFIED_INPUTS'),'matched'=>$matched,'differences'=>$diff,'receipt_total_micro_usd'=>$receiptTotal,'invoice_total_micro_usd'=>$invoiceTotal,'delta_micro_usd'=>$invoiceTotal-$receiptTotal,'invoice_origin_verified'=>false,'customer_charge_allowed'=>false,'scope'=>'Canonical supplied rows only; provider invoice authenticity and accounting-period completeness require operator verification.'];
 }
}
