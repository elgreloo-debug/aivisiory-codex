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

    /** Aggregate only explicitly consented, anonymized events. No identifiers in output. */
    private static function events(array $data,string $name):array
    {
        $fields=['transition','start','end','closed','start_cohort','end_cohort','consented','events'];
        if(array_diff(array_keys($data),$fields)||($data['consented']??null)!==true||!is_bool($data['closed']??null))
            throw new \InvalidArgumentException('INVALID_EVENT_WINDOW');
        $period=Input::period($data);
        $same=Input::text($data['start_cohort']??null,100)===Input::text($data['end_cohort']??null,100);
        $seen=$visits=$reached=[];
        $rejected=$done=0;
        foreach(Input::rows($data['events']??null,10000) as $row){
            $field=$name==='scroll_depth'?'percent':'action';
            if(array_diff(array_keys($row),['event','visit',$field]))throw new \InvalidArgumentException('INVALID_FIELDS');
            $id='e:'.Input::text($row['event']??null,100);
            $visit='v:'.Input::text($row['visit']??null,100);
            $value=$row[$field]??null;
            if($name==='scroll_depth')Input::integer($value,0,100);
            elseif(!in_array($value,['rejected','done','compare'],true))throw new \InvalidArgumentException('INVALID_ACTION');
            if(isset($seen[$id])){
                if($seen[$id]!==[$visit,$value])throw new \InvalidArgumentException('EVENT_CONFLICT');
                continue;
            }
            $seen[$id]=[$visit,$value];
            $visits[$visit]=true;
            if($name==='scroll_depth'&&$value>=75)$reached[$visit]=true;
            if($value==='rejected')++$rejected;
            if($value==='done')++$done;
        }
        $result=['scope'=>'IMPORTED_EVENTS_ONLY','provider_verified'=>false,'transition'=>$name,'period'=>$period];
        $reason=!$data['closed']?'OPEN_WINDOW':(!$same?'COHORT_MISMATCH':null);
        $metrics=$name==='scroll_depth'?['visits_reaching_75'=>count($reached)]:['rejected'=>$rejected,'submissions'=>$rejected+$done];
        $metrics['observed_visits']=count($visits);
        return $result+['reason'=>$reason]+($reason===null?$metrics:array_fill_keys(array_keys($metrics),null));
    }

    public static function transition(array $data):array
    {
        $name=Input::text($data['transition']??null,40);
        if(in_array($name,['scroll_depth','form_attempts'],true))return self::events($data,$name);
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
