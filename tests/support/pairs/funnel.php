<?php
declare(strict_types=1);
use AIVisiory\Analytics\FunnelSample;

const PAIR_FUNNEL=['I12'=>'Unique deep visits','I17'=>'Rejected attempts','H19'=>'Purchase pathway','H30'=>'Reviewed leads','P19'=>'Checkout cohort','H08'=>'Mobile purchases','H22'=>'Closed form window',
    'H29'=>'Cart drop','I11'=>'Defined engagement','I13'=>'Distinct activations'];

function pairFunnel(string $id,array $a):array
{
    if($id==='I12'||$id==='I17'){
        $events=[];
        foreach($a[0] as $i=>$event){
            $events[]=['event'=>(string)$i]+($id==='I12'?['visit'=>$event[0],'percent'=>$event[1]]:
                ['visit'=>'sample','action'=>$event]);
        }
        $row=['transition'=>$id==='I12'?'scroll_depth':'form_attempts','consented'=>true,'events'=>$events];
    }else $row=match($id){
        'P19'=>['transition'=>'checkout_purchase','checkouts'=>$a[0],'purchases'=>$a[1],'start_cohort'=>$a[2],'end_cohort'=>$a[3]],
        'H08'=>['transition'=>'mobile_purchase','orders'=>$a[0],'visits'=>$a[1],'device'=>$a[2]],
        'H22'=>['transition'=>'form_completion','starts'=>$a[0],'completions'=>$a[1],'closed'=>$a[2]],
        'H30'=>['transition'=>'lead_qualification','qualified'=>$a[0],'leads'=>$a[1],'pending'=>$a[2]],
        'H19'=>['transition'=>'purchase_path','views'=>$a[0],'carts'=>$a[1],'checkouts'=>$a[2],'purchases'=>$a[3]],
        'H29'=>['transition'=>'cart_checkout','carts'=>$a[0],'checkouts'=>$a[1]],
        'I11'=>['transition'=>'engagement','engaged'=>$a[0],'sessions'=>$a[1],'criterion'=>$a[2]],
        'I13'=>['transition'=>'cta','activation_ids'=>array_map('strval',$a[0]),'exposures'=>$a[1]],
    };
    $result=FunnelSample::transition($row+['start'=>'2026-01-01','end'=>'2026-01-02','closed'=>true,
        'start_cohort'=>'sample','end_cohort'=>'sample']);
    $key=match($id){'I12'=>'visits_reaching_75','I17'=>'rejected','H19'=>'consistent','P19','H22'=>'not_completed','H29'=>'not_completed_percent',default=>'completed_percent'};
    return [$result[$key],$result];
}
