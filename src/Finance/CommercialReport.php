<?php
declare(strict_types=1);
namespace AIVisiory\Finance;

/** Operator-only monthly accrual by charge cohort. Costs are reconciled externally, never assumed zero. */
final class CommercialReport
{
    public static function month(\PDO $db,string $month,array $costs=[]):array
    {
        if(!preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])$/D',$month))throw new \InvalidArgumentException('INVALID_MONTH');
        $start=$month.'-01';
        $end=(new \DateTimeImmutable($start))->modify('+1 month')->format('Y-m-d');
        $query=$db->prepare("SELECT o.service_id, COUNT(*) AS orders, COUNT(DISTINCT l.wallet_id) AS buyers,
            SUM(-l.available_delta_cents-l.reserved_delta_cents) AS gross,
            SUM(COALESCE((SELECT SUM(f.available_delta_cents) FROM wallet_ledger f
             WHERE f.wallet_id=l.wallet_id AND f.operation_id=o.id AND f.event_type='REFUND'),0)) AS refunds
            FROM wallet_ledger l JOIN billable_operations o ON o.id=l.operation_id AND o.wallet_id=l.wallet_id
            WHERE l.event_type='CHARGE_AND_RELEASE' AND l.created_at>=? AND l.created_at<?
            AND l.available_delta_cents+l.reserved_delta_cents<0 GROUP BY o.service_id ORDER BY gross DESC,o.service_id");
        $query->execute([$start,$end]);
        $services=[];
        foreach($query->fetchAll(\PDO::FETCH_ASSOC) as $r){
            $id=$r['service_id'];
            $services[$id]=['orders'=>(int)$r['orders'],'buyers'=>(int)$r['buyers'],
                'gross_cents'=>(int)$r['gross'],'refunds_to_date_cents'=>(int)$r['refunds']];
        }
        // Include work that cost money but did not generate a sale.
        foreach($costs as $id=>$amount){
            if(!is_string($id)||!preg_match('/^[a-z][a-z0-9_]{0,99}$/D',$id)||!is_int($amount)||$amount<0||$amount>1000000000000)
                throw new \InvalidArgumentException('INVALID_COST');
            $services[$id]??=['orders'=>0,'buyers'=>0,'gross_cents'=>0,'refunds_to_date_cents'=>0];
        }
        foreach($services as $id=>&$item){
            $net=$item['gross_cents']-$item['refunds_to_date_cents'];
            if($net<0||$net>900000000000)throw new \DomainException('RECONCILE_CHARGES');
            $cost=$costs[$id]??null;
            $item['net_cents']=$net;
            $item['cost_micro_usd']=$cost;
            $item['contribution_micro_usd']=$cost===null?null:10000*$net-$cost;
            $item['margin_percent']=$net>0&&$cost!==null?round(100-$cost/($net*100),2):null;
            $item['meets_target']=$cost===null?null:($net>0&&$cost<=3000*$net);
        }
        unset($item);
        $query=$db->prepare("SELECT COUNT(*) AS payments,COUNT(DISTINCT a.wallet_id) AS wallets,
            COALESCE(SUM(a.amount_cents),0) AS deposits,
            COALESCE(SUM(EXISTS(SELECT 1 FROM wallet_topups b WHERE b.wallet_id=a.wallet_id AND b.state='COMPLETED'
              AND (b.completed_at<a.completed_at OR (b.completed_at=a.completed_at AND b.id<a.id)))),0) AS repeat_payments
            FROM wallet_topups a WHERE a.state='COMPLETED' AND a.completed_at>=? AND a.completed_at<?");
        $query->execute([$start,$end]);
        return ['month'=>$month,'currency'=>'USD','services'=>$services,
            'funding_not_revenue'=>array_map('intval',$query->fetch(\PDO::FETCH_ASSOC))];
    }
}
