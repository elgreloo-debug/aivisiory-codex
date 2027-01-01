<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/SpendingLimit.php';
use AIVisiory\Ui\Grid;
final class WalletReadRepository {
 /** One consistent snapshot, keyset pagination, and user identity supplied only by the session. */
 public static function read(\PDO $db,int $userId,int $before=0,?Grid $grid=null,int $through=0,array $operations=[]): array {
  if($userId<1||$before<0||$through<0)throw new \InvalidArgumentException('INVALID_WALLET_QUERY');
  if($db->inTransaction())throw new \DomainException('NESTED_WALLET_TRANSACTION');
  if($grid)$db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
  $db->beginTransaction();try{
   $q=$db->prepare("SELECT id,available_cents,reserved_cents,monthly_limit_cents,version FROM wallet_accounts WHERE user_id=? AND currency='USD'");$q->execute([$userId]);$w=$q->fetch(\PDO::FETCH_ASSOC);
   $rows=[];$topups=[];$paging=[];
   if(!$w&&$grid?->fragment){
    $db->commit();
    return ['rows'=>[],'through'=>0,'total'=>0,'reset'=>false,'newer'=>false];
   }
   if($w){
    if($grid){
     // Keep the history cut stable across requests, even for non-date sorts.
     // The balance and budget always describe the current account snapshot.
     $where='wallet_id=?'; $args=[$w['id']];
     if($before>0){$where.=' AND id<?';$args[]=$before;}
     $q=$db->prepare("SELECT MAX(id) FROM wallet_ledger WHERE $where");
     $q->execute($args);$latest=(int)$q->fetchColumn();
     $cut=$through>0?min($through,$latest):$latest;
     $where.=' AND id<=?';$args[]=$cut;
     $type=Grid::eventLabels($db,'event_type',$operations);
     // Search the same decimal representation shown in WalletPage::money, without float casts.
     $money=static fn(string $field)=>"CONCAT(IF($field<0,'-',''),'$',CAST(ABS(CAST($field AS DECIMAL(20,0)))/100 AS DECIMAL(20,2)))";
     $where.=$grid->filter(['created_at',$type,$money('available_delta_cents'),$money('reserved_delta_cents')],$args);
     $q=$db->prepare("SELECT COUNT(*) FROM wallet_ledger WHERE $where");
     $q->execute($args);$total=(int)$q->fetchColumn();
     $reset=$grid->offset>0&&$grid->offset>=$total;
     $offset=$reset?0:$grid->offset;
     $order=$grid->order(['date'=>'created_at','type'=>$type,'change'=>'available_delta_cents','reserve'=>'reserved_delta_cents'],'id DESC');
     $q=$db->prepare("SELECT id,event_type,available_delta_cents,reserved_delta_cents,created_at
       FROM wallet_ledger WHERE $where ORDER BY $order LIMIT $grid->limit OFFSET $offset");
     $q->execute($args);$rows=$q->fetchAll(\PDO::FETCH_ASSOC);
     $paging=['total'=>$total,'through'=>$cut,'newer'=>$latest>$cut||$before>0,'reset'=>$reset];
     if($grid->fragment){
      $db->commit();
      return $paging+['rows'=>$rows];
     }
    }else{
    $q=$db->prepare('SELECT id,event_type,available_delta_cents,reserved_delta_cents,created_at FROM wallet_ledger WHERE wallet_id=?'.($before>0?' AND id<?':'').' ORDER BY id DESC LIMIT 21');$q->execute($before>0?[$w['id'],$before]:[$w['id']]);$rows=$q->fetchAll(\PDO::FETCH_ASSOC);
    }
    // Only posted wallet returns change the amount displayed as refunded.
    // A later successful capture supersedes a previously declined attempt.
    $q=$db->prepare("SELECT t.id,t.amount_cents,t.state,t.created_at,
        COALESCE(r.returned_cents,0) AS returned_cents,
        (t.state='PENDING' AND EXISTS (
          SELECT 1 FROM payment_webhook_events e
          WHERE e.provider=CONCAT(IF(t.idempotency_key LIKE 'live:%','pp-live:','pp-sb:'),t.id)
            AND e.verification_state='DECLINED'
        )) AS declined
      FROM wallet_topups t LEFT JOIN (
        SELECT CAST(external_reference AS BINARY) AS capture_id,-SUM(available_delta_cents) AS returned_cents
        FROM wallet_ledger WHERE wallet_id=? AND event_type='TOPUP_RETURN'
        GROUP BY CAST(external_reference AS BINARY)
      ) r ON r.capture_id=t.provider_capture_id
      WHERE t.wallet_id=? ORDER BY t.id DESC LIMIT 20");
    $q->execute([$w['id'],$w['id']]);
    $topups=$q->fetchAll(\PDO::FETCH_ASSOC);
   }
   $more=!$grid&&count($rows)>20;if($more)array_pop($rows);
   $budget=$w?['limit'=>$w['monthly_limit_cents']===null?null:(int)$w['monthly_limit_cents'],'version'=>$w['version'],
    'used'=>SpendingLimit::used($db,(int)$w['id']),'reserved'=>(int)$w['reserved_cents']]:null;
   $db->commit();return $paging+['budget'=>$budget,'available_cents'=>(int)($w['available_cents']??0),'reserved_cents'=>(int)($w['reserved_cents']??0),'rows'=>$rows,'topups'=>$topups,'next'=>$more?(int)$rows[19]['id']:0];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
