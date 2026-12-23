<?php
declare(strict_types=1);
namespace AIVisiory\Research;

trait StudyRevenue {
    private static function split(int $cents,array $weights):array {
        $sum=array_sum($weights);
        if(!$sum)return ['—'=>$cents];
        $total=$paid=0;
        $parts=[];
        foreach($weights as $name=>$weight){
            $total+=$weight;
            $next=(int)round($cents*($total/$sum));
            $parts[$name]=$next-$paid;
            $paid=$next;
        }
        self::check($paid===$cents);
        return $parts;
    }
    public static function precision(string $currency):int {
        return match($currency){
            'BIF','CLP','DJF','GNF','ISK','JPY','KMF','KRW','PYG','RWF','UGX','VND','VUV','XAF','XOF','XPF'=>0,
            'BHD','IQD','JOD','KWD','LYD','OMR','TND'=>3,
            'CLF','UYW'=>4,
            default=>2
        };
    }
    private function sales(array $rows):array {
        $orders=$pages=$out=[];
        foreach($rows as $r){
            $key=self::key($r,'date url currency');
            $id=$r['transaction'];
            $digits=self::precision($r['currency']);
            $scale=10**$digits;
            self::check(round($r['amount'],$digits)===$r['amount']&&round($r['refund'],$digits)===$r['refund']);
            $signature=self::key($r,'date url currency amount refund channels');
            self::check($r['refund']<=$r['amount']&&(!isset($orders[$id])||$orders[$id]===$signature));
            if(!isset($orders[$id])){
                $orders[$id]=$signature;
                $value=(int)round($scale*$r['amount'])-(int)round($scale*$r['refund']);
                $channels=array_map('trim',explode('>',$r['channels']));
                self::check(count($channels)<=30&&!in_array('',$channels,true));
                $page=&$pages[$key];
                $page['total']=($page['total']??0)+$value;
                self::check($page['total']<=9007199254740991);
                $page['scale']=$scale;
                $page['meta']=['date'=>$r['date'],'url'=>$r['url'],'currency'=>$r['currency']];
                foreach(['first'=>[reset($channels)=>1],'last'=>[end($channels)=>1],'linear'=>array_count_values($channels)] as $model=>$weights){
                    foreach(self::split($value,$weights) as $channel=>$v)
                        $page[$model][$channel]=($page[$model][$channel]??0)+$v;
                }
                unset($page);
            }
            $prev=$pages[$key]['queries'][$r['query']]??null;
            self::check($prev===null||$prev===$r['clicks']);
            $pages[$key]['queries'][$r['query']]=$r['clicks'];
        }
        foreach($pages as $p){
            $out[]=$p['meta']+['model'=>'net','segment'=>'—','amount'=>$p['total']/$p['scale']];
            $p['GSC estimate']=self::split($p['total'],$p['queries']);
            foreach(['GSC estimate','first','last','linear'] as $model){
                self::check(array_sum($p[$model])===$p['total']);
                foreach($p[$model] as $name=>$value)
                    $out[]=$p['meta']+['model'=>$model,'segment'=>$name,'amount'=>$value/$p['scale']];
            }
        }
        return $out;
    }
    private function profit(array $rows):array {
        $out=[];
        foreach($rows as $r){
            self::check($r['lowVisits']<=$r['highVisits']&&$r['margin']<=1&&$r['conversion']<=1&&(!$r['complete']||$r['actual']!==null));
            $digits=self::precision($r['currency']);
            $unit=$r['conversion']*$r['average']*$r['margin'];
            $threshold=$unit>0?$r['cost']/$unit:null;
            // Keep an unreachable break-even distinct from zero visits.
            $breakEven=$r['cost']==0?0:($threshold!==null&&$threshold<PHP_INT_MAX?(int)ceil(round($threshold,10)):null);
            $diff=$r['complete']&&$r['seasonal']>0?round(100*($r['actual']/$r['seasonal']-1),2):null;
            $out[]=['date'=>$r['date'],'currency'=>$r['currency'],'forecast'=>round($unit*$r['visits']-$r['cost'],$digits),
                'breakEvenVisits'=>$breakEven,
                'extraVisits'=>$breakEven===null?null:max(0,$breakEven-$r['visits']),
                'lowProfit'=>round($unit*$r['lowVisits']-$r['cost'],$digits),
                'highProfit'=>round($unit*$r['highVisits']-$r['cost'],$digits),
                'low'=>round(max(0,$r['lowVisits']-$r['visits'])*$unit,$digits),'high'=>round(max(0,$r['highVisits']-$r['visits'])*$unit,$digits),
                'seasonal Δ %'=>$diff,'action'=>!$r['complete']?'check collection':($diff===null?'no baseline':(abs($diff)>=20?'review':'monitor'))]+$r;
        }
        return $out;
    }
    private function experiment(array $rows):array {
        $groups=$out=$seen=[];
        foreach($rows as $r){
            $key=self::key($r,'date metric');
            self::check(in_array($r['group'],['test','control'],true)&&!isset($seen[$key][$r['url']]));
            $seen[$key][$r['url']]=true;
            $groups[$key][$r['group']][]=$r['after']-$r['before'];
        }
        foreach($groups as $k=>$g){
            self::check(isset($g['test'],$g['control']));
            [$day,$metric]=json_decode($k,true);
            $test=array_sum($g['test'])/count($g['test']);
            $control=array_sum($g['control'])/count($g['control']);
            $out[]=['date'=>$day,'metric'=>$metric,'test n'=>count($g['test']),'control n'=>count($g['control']),
                'test Δ'=>round($test,3),'control Δ'=>round($control,3),'effect'=>round($test-$control,3)];
        }
        return $out;
    }
}
