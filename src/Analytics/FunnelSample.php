<?php
declare(strict_types=1);
namespace AIVisiory\Analytics;

use AIVisiory\ServiceWorkbench\Input;
require_once __DIR__.'/../ServiceWorkbench/Input.php';

/** Aggregate transitions from a single supplied observation window. No tracking or billing. */
final class FunnelSample
{
    private const STEPS=[
        'lead_qualification'=>['leads','qualified'],
        'purchase_path'=>['views','purchases'],
        'cart_checkout'=>['carts','checkouts'],
        'checkout_purchase'=>['checkouts','purchases'],
        'form_completion'=>['starts','completions'],
        'mobile_purchase'=>['visits','orders'],
        'engagement'=>['sessions','engaged'],
        'cta'=>['exposures','activation_ids'],
    ];

    public static function transition(array $data):array
    {
        $name=Input::text($data['transition']??null,40);
        [$start,$finish]=self::STEPS[$name]??throw new \InvalidArgumentException('INVALID_TRANSITION');
        $fields=['transition','start','end','closed','start_cohort','end_cohort',$start,$finish];
        if($name==='purchase_path')array_push($fields,'carts','checkouts');
        if($name==='lead_qualification')$fields[]='pending';
        if($name==='mobile_purchase')$fields[]='device';
        if($name==='engagement')$fields[]='criterion';
        if(array_diff(array_keys($data),$fields)||!is_bool($data['closed']??null))
            throw new \InvalidArgumentException('INVALID_WINDOW');
        $period=Input::period($data);
        $a=Input::text($data['start_cohort']??null,100);
        $b=Input::text($data['end_cohort']??null,100);
        $n=Input::integer($data[$start]??null);
        if($name==='cta'){
            $ids=$data[$finish]??null;
            if(!is_array($ids)||!array_is_list($ids)||count($ids)>10000)throw new \InvalidArgumentException('INVALID_ACTIVATIONS');
            $unique=[];
            foreach($ids as $id)$unique['id:'.Input::text($id,100)]=true;
            $m=count($unique);
        }else{
            $m=Input::integer($data[$finish]??null);
        }
        $result=['scope'=>'IMPORTED_SAMPLE_ONLY','provider_verified'=>false,'transition'=>$name,'period'=>$period,
            'completed_percent'=>null,'not_completed'=>null,'not_completed_percent'=>null];
        if($name==='purchase_path'){
            $cart=Input::integer($data['carts']??null);
            $checkout=Input::integer($data['checkouts']??null);
            $result['consistent']=null;
        }
        if($name==='lead_qualification'){
            $pending=Input::integer($data['pending']??null,0,$n);
            $result+=['leads'=>$n,'pending'=>$pending,'reviewed'=>$n-$pending];
            $n-=$pending;
            if($m>$n)throw new \InvalidArgumentException('INCONSISTENT_FUNNEL_COUNTS');
        }
        if(!$data['closed'])return $result+['reason'=>'OPEN_WINDOW'];
        if($a!==$b)return $result+['reason'=>'COHORT_MISMATCH'];
        if($name==='purchase_path'){
            $result['consistent']=$n>=$cart&&$cart>=$checkout&&$checkout>=$m;
            if(!$result['consistent'])return $result+['reason'=>'STAGE_COUNTS_OUT_OF_ORDER'];
            $result['drop_counts']=['view_to_cart'=>$n-$cart,'cart_to_checkout'=>$cart-$checkout,
                'checkout_to_purchase'=>$checkout-$m];
        }
        if($name==='mobile_purchase'&&($data['device']??null)!=='mobile')return $result+['reason'=>'MOBILE_SCOPE_REQUIRED'];
        if($name==='engagement'){
            if(($data['criterion']??null)===null)return $result+['reason'=>'ENGAGEMENT_CRITERION_REQUIRED'];
            Input::text($data['criterion'],200);
        }
        if($m>$n)throw new \InvalidArgumentException('INCONSISTENT_FUNNEL_COUNTS');
        if(!$n&&$name==='lead_qualification')return $result+['reason'=>'NO_REVIEWED_LEADS'];
        if(!$n)return $result+['reason'=>'EMPTY_COHORT'];
        $result['completed_percent']=round(100*$m/$n,4);
        $result['not_completed']=$n-$m;
        $result['not_completed_percent']=round(100*($n-$m)/$n,4);
        return $result+['reason'=>null,'started'=>$n,'completed'=>$m];
    }
}
