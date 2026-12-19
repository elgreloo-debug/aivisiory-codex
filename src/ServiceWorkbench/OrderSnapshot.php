<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/Analytics.php';

/** One supplied order snapshot, amounts in cents. Never reads or modifies a wallet. */
final class OrderSnapshot
{
    /** An absent or incomplete breakdown cannot establish a zero cost. */
    private static function breakdown(mixed $parts):?int
    {
        if($parts===null)return null;
        if(!is_array($parts)||!array_is_list($parts)||!$parts||count($parts)>100)
            throw new \InvalidArgumentException('INVALID_BREAKDOWN');
        $sum=0;
        $complete=true;
        foreach($parts as $part){
            if($part===null)$complete=false;
            else $sum+=Input::integer($part);
        }
        return $complete?$sum:null;
    }

    public static function review(array $data):array
    {
        if(array_diff(array_keys($data),['start','end','currency','model','orders']))
            throw new \InvalidArgumentException('INVALID_ORDER_SNAPSHOT');
        if(!in_array($data['currency']??null,['USD','EUR','UAH','GBP','CAD','AUD','CHF','CNY'],true))
            throw new \InvalidArgumentException('UNSUPPORTED_CURRENCY_MINOR_UNIT');
        $orders=[];
        $retries=0;
        foreach(Input::rows($data['orders']??null,500,true) as $row){
            if(array_diff(array_keys($row),['id','paid_cents','refund_cents','currency','occurred_at','touchpoints','price_parts_cents','costs_cents']))
                throw new \InvalidArgumentException('AMBIGUOUS_ORDER_FIELDS');
            $id=Input::text($row['id']??null,100);
            $paid=Input::integer($row['paid_cents']??null);
            $refund=Input::integer($row['refund_cents']??null,0,$paid);
            $currency=Input::text($row['currency']??null,3);
            if($currency!==($data['currency']??null))throw new \InvalidArgumentException('MIXED_CURRENCY');
            $order=['id'=>$id,'currency'=>$currency,'occurred_at'=>Input::stamp($row['occurred_at']??null),
                'touchpoints'=>Input::rows($row['touchpoints']??null,50),'revenue_cents'=>$paid-$refund];
            foreach($order['touchpoints'] as $i=>$touch){
                if(array_diff(array_keys($touch),['id','occurred_at','url','channel']))
                    throw new \InvalidArgumentException('AMBIGUOUS_TOUCH_FIELDS');
                ksort($order['touchpoints'][$i],SORT_STRING);
            }
            $parts=$row['price_parts_cents']??null;
            $costs=$row['costs_cents']??null;
            $breakdowns=[$parts,$costs];
            $key='order:'.$id;
            if(isset($orders[$key])){
                // Equal net revenue alone does not prove an identical retry.
                if($orders[$key]!==[$paid,$refund,$order,$breakdowns])throw new \InvalidArgumentException('CONFLICTING_ORDER');
                ++$retries;
                continue;
            }
            $orders[$key]=[$paid,$refund,$order,$breakdowns];
        }
        $reconciled=0;
        $priced=0;
        $costTotal=0;
        $costed=0;
        foreach($orders as [$paid,,,$breakdowns]){
            [$parts,$costs]=$breakdowns;
            $price=self::breakdown($parts);
            if($price!==null){
                ++$priced;
                if($price===$paid)++$reconciled;
            }
            $cost=self::breakdown($costs);
            if($cost!==null){
                ++$costed;
                $costTotal+=$cost;
            }
        }
        $data['orders']=array_column($orders,2);
        $result=Analytics::attribution($data);
        $n=$result['metrics']['orders'];
        $net=$result['metrics']['revenue_cents'];
        return ['scope'=>'IMPORTED_SNAPSHOT_ONLY','provider_verified'=>false,'currency'=>$result['currency'],
            'period'=>$result['period'],'model'=>$result['model'],'orders'=>$n,'duplicates'=>$retries,
            'price_reconciled'=>$reconciled,'price_mismatch'=>$priced-$reconciled,'price_incomplete'=>$n-$priced,
            'orders_with_costs'=>$costed,'net_less_costs_cents'=>$n&&$costed===$n?$net-$costTotal:null,
            'net_cents'=>$net,'average_net_cents'=>$n?round($net/$n,2):null];
    }
}
