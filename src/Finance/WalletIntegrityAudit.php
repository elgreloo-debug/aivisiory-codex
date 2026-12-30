<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
/** Read-only consistency check. Does not authorize charges or reconciliation. */
final class WalletIntegrityAudit {
 public static function verifyOperation(array $operation,array $events):array {
  $issues=[];$id=(int)($operation['id']??0);$state=(string)($operation['state']??'');
  $quote=(int)($operation['quote_cents']??-1);$reserved=(int)($operation['reserved_cents']??-1);$charged=(int)($operation['charged_cents']??-1);
  if($id<1||$quote<1||$reserved<0||$charged<0||$charged>$quote)$issues[]='INVALID_OPERATION_AMOUNTS';
  $seen=[];$reserve=0;$resolution=0;$sumReserved=0;$refunded=0;
  // Reject malformed numeric data instead of silently coercing it to zero.
  foreach (['id','quote_cents','reserved_cents','charged_cents'] as $field) {
   if (!self::integerField($operation[$field]??null)) $issues[]='INVALID_NUMERIC_FIELD';
  }
  foreach($events as $e){
   if(!is_array($e)){$issues[]='INVALID_LEDGER_EVENT_SHAPE';continue;}
   $eventNumericValid=true;
   foreach (['operation_id','available_delta_cents','reserved_delta_cents'] as $field) {
    if (!self::integerField($e[$field]??null)) { $issues[]='INVALID_NUMERIC_FIELD'; $eventNumericValid=false; }
   }
   // Do not cast or perform ledger arithmetic on malformed amounts.
   if (!$eventNumericValid) continue;
   if(!self::integerField($e['operation_id']??null) || (int)$e['operation_id']!==$id){$issues[]='FOREIGN_LEDGER_EVENT';continue;}
   $rawKey=$e['event_key']??null;
   if(!is_string($rawKey)||strlen($rawKey)>128||preg_match('/[\x00-\x1F\x7F]/',$rawKey)){$issues[]='INVALID_LEDGER_EVENT_KEY';$key='';}else{$key=$rawKey;}
   if($key===''||isset($seen[$key]))$issues[]='DUPLICATE_OR_EMPTY_EVENT_KEY';
   if($key!=='')$seen[$key]=true;
   $rawType=$e['event_type']??null;
   if(!is_string($rawType)){$issues[]='INVALID_LEDGER_EVENT_TYPE';$type='';}else{$type=$rawType;}$ad=(int)($e['available_delta_cents']??0);$rd=(int)($e['reserved_delta_cents']??0);if (($rd>0 && $sumReserved>PHP_INT_MAX-$rd)||($rd<0 && $sumReserved<PHP_INT_MIN-$rd)) { $issues[]='LEDGER_SUM_OVERFLOW'; } else { $sumReserved+=$rd; }
   // inspect() supplies immutable ledger order by id. A balanced sum alone is insufficient.
   if (in_array($type,['RELEASE','CHARGE_AND_RELEASE'],true) && $reserve!==1)
    $issues[]='RESOLUTION_BEFORE_RESERVE';
   if ($type==='REFUND' && ($resolution!==1 || (!isset($seen['settle:'.$id])&&!isset($seen['reconcile:'.$id]))))
    $issues[]='REFUND_BEFORE_CHARGE';
   if($type==='RESERVE') { $reserve++;if($key!=='reserve:'.$id||$ad!==-$quote||$rd!==$quote)$issues[]='INVALID_RESERVE_LEDGER'; }
   elseif($type==='RELEASE'){ $resolution++;if(!in_array($key,['cancel:'.$id,'failed-job-release:'.$id],true)||$ad!==$quote||$rd!==-$quote)$issues[]='INVALID_RELEASE_LEDGER'; }
   elseif($type==='CHARGE_AND_RELEASE'){ $resolution++;if(!in_array($key,['settle:'.$id,'reconcile:'.$id],true)||$rd!==-$quote||$ad!==$quote-$charged)$issues[]='INVALID_CHARGE_LEDGER'; }
   elseif($type==='REFUND'){
    if(!preg_match('/^refund:'.$id.':[a-zA-Z0-9_-]{16,64}$/D',$key)||$ad<1||$rd!==0)$issues[]='INVALID_REFUND_LEDGER';
    elseif($charged<0||$ad>$charged-$refunded)$issues[]='REFUND_EXCEEDS_CHARGE';
    else $refunded+=$ad;
   }
   else $issues[]='UNEXPECTED_LEDGER_EVENT';
  }
  if($reserve!==1)$issues[]='RESERVATION_EVENT_COUNT';
  if(in_array($state,['RESERVED','RUNNING','REVIEW_REQUIRED'],true)){
   if($resolution!==0||$reserved!==$quote||$charged!==0)$issues[]='OPEN_OPERATION_MISMATCH';
  }elseif($state==='CANCELLED'){
   if($resolution!==1||$reserved!==0||$charged!==0||(!isset($seen['cancel:'.$id])&&!isset($seen['failed-job-release:'.$id])))$issues[]='CANCELLED_OPERATION_MISMATCH';
  }elseif($state==='CHARGED'){
   if($resolution!==1||$reserved!==0||(!isset($seen['settle:'.$id])&&!isset($seen['reconcile:'.$id])))$issues[]='CHARGED_OPERATION_MISMATCH';
  }else $issues[]='UNRECOGNIZED_OPERATION_STATE';
  if($refunded>$charged||($refunded>0&&$state!=='CHARGED'))$issues[]='REFUND_EXCEEDS_CHARGE';
  if($sumReserved!==$reserved)$issues[]='RESERVED_LEDGER_SUM_MISMATCH';
  return ['ok'=>$issues===[],'operation_id'=>$id,'issues'=>array_values(array_unique($issues))];
 }
 private static function integerField(mixed $value):bool {
  if (is_int($value)) return true;
  return is_string($value) && preg_match('/^-?(?:0|[1-9][0-9]*)$/D',$value)===1
   && filter_var($value,FILTER_VALIDATE_INT)!==false;
 }
 /** Read-only snapshot audit; uses a single operation scan and a single ledger scan. */
 public static function inspect(\PDO $db,int $walletId):array {
  if($walletId<1)throw new \InvalidArgumentException('INVALID_WALLET_ID');
  if($db->inTransaction())throw new \DomainException('AUDIT_REQUIRES_OWN_TRANSACTION');
  $db->beginTransaction();
  try {
   $w=$db->prepare('SELECT id,available_cents,reserved_cents FROM wallet_accounts WHERE id=?');$w->execute([$walletId]);$wallet=$w->fetch(\PDO::FETCH_ASSOC);
   if(!$wallet)throw new \DomainException('WALLET_NOT_FOUND');
   $q=$db->prepare('SELECT id,state,quote_cents,reserved_cents,charged_cents FROM billable_operations WHERE wallet_id=? ORDER BY id');$q->execute([$walletId]);
   $ops=$q->fetchAll(\PDO::FETCH_ASSOC);
   $q=$db->prepare('SELECT operation_id,event_key,event_type,available_delta_cents,reserved_delta_cents,external_reference FROM wallet_ledger WHERE wallet_id=? ORDER BY id');$q->execute([$walletId]);
   $byOperation=[];$ledgerAvailable=0;$ledgerAvailableValid=true;$issues=[];
   foreach($q->fetchAll(\PDO::FETCH_ASSOC) as $event){
    $byOperation[(int)$event['operation_id']][]=$event;
    $rawDelta=$event['available_delta_cents']??null;
    if(!self::integerField($rawDelta)){$issues[]='INVALID_LEDGER_AVAILABLE_AMOUNT';$ledgerAvailableValid=false;continue;}
    $delta=(int)$rawDelta;
    if(($delta>0&&$ledgerAvailable>PHP_INT_MAX-$delta)||($delta<0&&$ledgerAvailable<PHP_INT_MIN-$delta)){$issues[]='LEDGER_AVAILABLE_SUM_OVERFLOW';$ledgerAvailableValid=false;continue;}
    $ledgerAvailable+=$delta;
   }
   $results=[];$expected=0;
   // Credits are not billable operations: reconcile them to their own payment records.
   $q=$db->prepare("SELECT id,amount_cents,provider_capture_id FROM wallet_topups WHERE wallet_id=? AND state='COMPLETED'");$q->execute([$walletId]);
   $credits=[];foreach($q->fetchAll(\PDO::FETCH_ASSOC) as $topup)$credits['topup:'.$topup['id']]=$topup;
   $originals=$credits;
   $returned=[];
   foreach($byOperation[0]??[] as $credit){
    if($credit['event_type']==='TOPUP_RETURN'){
     $key=$credit['event_key']??'';
     if(!preg_match('/^return:([1-9][0-9]*):([1-9][0-9]*)$/D',$key,$match)){
      $issues[]='INVALID_TOPUP_RETURN';continue;
     }
     $id=$match[1];$topup=$originals['topup:'.$id]??null;
     $delta=(int)$credit['available_delta_cents'];
     if(!$topup||isset($credits['topup:'.$id])||$delta>=0||(int)$credit['reserved_delta_cents']!==0
       ||$credit['external_reference']!==$topup['provider_capture_id']
       ||(int)$match[2]>(int)$topup['amount_cents']||($returned[$id]??0)-$delta!==(int)$match[2])
       $issues[]='INVALID_TOPUP_RETURN';
     $returned[$id]=(int)$match[2];
     continue;
    }
    $key=$credit['event_key']??'';$topup=$credits[$key]??null;
    if(!$topup||$credit['event_type']!=='TOPUP'||($credit['external_reference']??null)!==$topup['provider_capture_id']||!self::integerField($credit['available_delta_cents'])||!self::integerField($credit['reserved_delta_cents'])||(int)$credit['available_delta_cents']!==(int)$topup['amount_cents']||(int)$credit['reserved_delta_cents']!==0)$issues[]='INVALID_TOPUP_LEDGER';
    unset($credits[$key]);
   }
   if($credits)$issues[]='MISSING_TOPUP_LEDGER';
   unset($byOperation[0]);
   foreach($ops as $op){
    $id=(int)$op['id'];
    $rawReserved=$op['reserved_cents']??null;
    if (!self::integerField($rawReserved)) {
     $issues[]='INVALID_OPERATION_RESERVED_AMOUNT';
    } else {
     $amount=(int)$rawReserved;
     if ($amount<0 || $expected>PHP_INT_MAX-$amount) $issues[]='WALLET_RESERVED_SUM_OVERFLOW';
     else $expected+=$amount;
    }
    $results[]=self::verifyOperation($op,$byOperation[$id]??[]);
    unset($byOperation[$id]);
   }
   if($byOperation)$issues[]='ORPHAN_WALLET_LEDGER_EVENTS';
   if (!self::integerField($wallet['reserved_cents']??null)) {
    $issues[]='INVALID_WALLET_RESERVED_AMOUNT';
   } else {
    $walletReserved=(int)$wallet['reserved_cents'];
    if ($walletReserved<0) $issues[]='INVALID_WALLET_RESERVED_AMOUNT';
    elseif ($expected!==$walletReserved) $issues[]='WALLET_RESERVED_TOTAL_MISMATCH';
   }
   if(!self::integerField($wallet['available_cents']??null))$issues[]='INVALID_WALLET_AVAILABLE_AMOUNT';
   elseif($ledgerAvailableValid&&(int)$wallet['available_cents']!==$ledgerAvailable)$issues[]='WALLET_AVAILABLE_TOTAL_MISMATCH';
   $bad=array_filter($results,static fn($r)=>!$r['ok']);
   $db->commit();
   return ['ok'=>$issues===[] && !$bad,'wallet_id'=>$walletId,'available_cents'=>(int)$wallet['available_cents'],'ledger_available_cents'=>$ledgerAvailable,'operations'=>$results,'issues'=>array_values(array_unique($issues))];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
