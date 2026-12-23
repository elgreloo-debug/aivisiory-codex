<?php
declare(strict_types=1);
namespace AIVisiory\Research;

/** Compare a previously saved plan with completed observations. No inferred traffic or revenue. */
final class TrafficBacktest
{
    public static function compare(array $plan,array $current):array
    {
        $groups=[];
        foreach([$plan,$current] as $side=>$rows){
            foreach($rows as $r)$groups[$r['date'].'/'.$r['currency']][$side][]=$r;
        }
        $n=$absolute=$error=$total=$inside=$excluded=0;
        foreach($groups as $pair){
            if(count($pair[0]??[])!==1 || count($pair[1]??[])!==1){
                $excluded++;
                continue;
            }
            $a=$pair[0][0];
            $b=$pair[1][0];
            if($a['complete'] || $a['actual']!==null || !$b['complete'] || $b['actual']===null
                || floor($b['actual'])!=(float)$b['actual']){
                $excluded++;
                continue;
            }
            $actual=(int)$b['actual'];
            $difference=$a['visits']-$actual;
            $absolute+=abs($difference);
            $error+=$difference;
            $total+=$actual;
            $inside+=(int)($actual>=$a['lowVisits'] && $actual<=$a['highVisits']);
            $n++;
        }
        return ['pairs'=>$n,'excluded'=>$excluded,'inside'=>$inside,
            'mae'=>$n?round($absolute/$n,2):null,'bias'=>$n?round($error/$n,2):null,
            'wape'=>$total?round(100*$absolute/$total,2):null];
    }
}
