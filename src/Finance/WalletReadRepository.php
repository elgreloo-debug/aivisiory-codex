<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/SpendingLimit.php';
final class WalletReadRepository {
 /** One consistent snapshot, keyset pagination, and user identity supplied only by the session. */
 public static function read(\PDO $db,int $userId,int $before=0): array {
  if($userId<1||$before<0)throw new \InvalidArgumentException('INVALID_WALLET_QUERY');
  if($db->inTransaction())throw new \DomainException('NESTED_WALLET_TRANSACTION');
  $db->beginTransaction();try{
   $q=$db->prepare("SELECT id,available_cents,reserved_cents,monthly_limit_cents,version FROM wallet_accounts WHERE user_id=? AND currency='USD'");$q->execute([$userId]);$w=$q->fetch(\PDO::FETCH_ASSOC);
   $rows=[];$topups=[];
   if($w){
    $q=$db->prepare('SELECT id,event_type,available_delta_cents,reserved_delta_cents,created_at FROM wallet_ledger WHERE wallet_id=?'.($before>0?' AND id<?':'').' ORDER BY id DESC LIMIT 21');$q->execute($before>0?[$w['id'],$before]:[$w['id']]);$rows=$q->fetchAll(\PDO::FETCH_ASSOC);
    $q=$db->prepare('SELECT id,amount_cents,state,created_at FROM wallet_topups WHERE wallet_id=? ORDER BY id DESC LIMIT 20');$q->execute([$w['id']]);$topups=$q->fetchAll(\PDO::FETCH_ASSOC);
   }
   $more=count($rows)>20;if($more)array_pop($rows);
   $budget=$w?['limit'=>$w['monthly_limit_cents']===null?null:(int)$w['monthly_limit_cents'],'version'=>$w['version'],
    'used'=>SpendingLimit::used($db,(int)$w['id']),'reserved'=>(int)$w['reserved_cents']]:null;
   $db->commit();return ['budget'=>$budget,'available_cents'=>(int)($w['available_cents']??0),'reserved_cents'=>(int)($w['reserved_cents']??0),'rows'=>$rows,'topups'=>$topups,'next'=>$more?(int)$rows[19]['id']:0];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
