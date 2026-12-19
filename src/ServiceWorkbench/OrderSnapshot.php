<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/Analytics.php';

/** One supplied order snapshot, amounts in cents. Never reads or modifies a wallet. */
final class OrderSnapshot
{
    public static function review(array $data):array
    {
        if(array_diff(array_keys($data),['start','end','currency','model','orders']))
            throw new \InvalidArgumentException('INVALID_ORDER_SNAPSHOT');
        if(!in_array($data['currency']??null,['USD','EUR','UAH','GBP','CAD','AUD','CHF','CNY'],true))
            throw new \InvalidArgumentException('UNSUPPORTED_CURRENCY_MINOR_UNIT');
        $orders=[];
        $retries=0;
        foreach(Input::rows($data['orders']??null,500,true) as $row){
            if(array_diff(array_keys($row),['id','paid_cents','refund_cents','currency','occurred_at','touchpoints']))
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
            $key='order:'.$id;
            if(isset($orders[$key])){
                // Equal net revenue alone does not prove an identical retry.
                if($orders[$key]!==[$paid,$refund,$order])throw new \InvalidArgumentException('CONFLICTING_ORDER');
                ++$retries;
                continue;
            }
            $orders[$key]=[$paid,$refund,$order];
        }
        $data['orders']=array_column($orders,2);
        $result=Analytics::attribution($data);
        $n=$result['metrics']['orders'];
        $net=$result['metrics']['revenue_cents'];
        return ['scope'=>'IMPORTED_SNAPSHOT_ONLY','provider_verified'=>false,'currency'=>$result['currency'],
            'period'=>$result['period'],'model'=>$result['model'],'orders'=>$n,'duplicates'=>$retries,
            'net_cents'=>$net,'average_net_cents'=>$n?round($net/$n,2):null];
    }
}
