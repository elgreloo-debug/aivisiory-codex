<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\OrderSnapshot;
use AIVisiory\Analytics\FunnelEvents;

function pairOrders(string $id,array $args):array
{
    $orders=[];
    foreach($args[0] as $i=>$row){
        [$order,$paid,$refund,$currency]=match($id){
            'H28'=>[(string)$i,$row,0,$args[1][$i]],
            'H24'=>[$row,1,0,'USD'],
            'O08'=>[(string)$row['id'],$row['paid'],$row['refund'],'USD'],
        };
        $orders[]=['id'=>$order,'currency'=>$currency,'paid_cents'=>$paid*100,'refund_cents'=>$refund*100,
            'occurred_at'=>'2026-01-01T12:00:00Z','touchpoints'=>[['id'=>'t'.$order,'channel'=>'organic',
            'url'=>'https://shop.test/p','occurred_at'=>'2026-01-01T11:00:00Z']]];
    }
    try{
        $result=OrderSnapshot::review(['start'=>'2026-01-01','end'=>'2026-01-01','currency'=>'USD','orders'=>$orders]);
    }catch(InvalidArgumentException $e){
        if($id==='H28'&&$e->getMessage()==='MIXED_CURRENCY')return [null,$e->getMessage()];
        throw $e;
    }
    return [match($id){
        'H28'=>$result['average_net_cents']/100,'H24'=>$result['orders'],'O08'=>$result['net_cents']/100,
    },$result];
}

function pairRegistration(string $id,array $args):array
{
    $received=[];
    $events=new FunnelEvents(static function(array $event)use(&$received){$received[]=$event['event'];});
    $events->setConsent(true);
    foreach($args[0] as $row){
        if($id==='O12'){
            if(!is_int($row['time']??null))throw new InvalidArgumentException('Missing event time');
            $key=$row['key'];
            $type=$row['type'];
        }else{
            $key=(string)$row['account'];
            $type=$row['event'];
        }
        $event=match($type){'signup'=>'registration_completed','click'=>'tool_open'};
        $events->record($event,substr(hash('sha256',$key),0,32),'en');
    }
    return [count(array_keys($received,'registration_completed',true)),['request_local_events'=>$received]];
}
