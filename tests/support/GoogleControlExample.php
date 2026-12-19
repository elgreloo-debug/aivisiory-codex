<?php
declare(strict_types=1);
/** Generated contract test only. Does not replace a private source check. */
function controlExample(int $offset):array {
    $days=$sample=$pages=[];
    $start=new DateTimeImmutable('2026-01-01',new DateTimeZone('UTC'));
    for ($i=0;$i<56;$i++) {
        $day=$start->modify("+$i days")->format('Y-m-d');
        $days[]=['date'=>$day,'clicks'=>5+$offset,'impressions'=>100,'position'=>2,
            'sessions'=>50,'views'=>100];
        foreach ([0,1] as $p) {
            $value=5-(($i+$offset+$p)%5);
            $pages[$p][]=['date'=>$day,'clicks'=>$value,'impressions'=>10*$value];
        }
    }
    for ($i=0;$i<300;$i++) $sample[]=[$days[$i%56]['date'],$i,$i%7,1,10,2.5];
    return ['range'=>['startDate'=>$days[0]['date'],'endDate'=>$day],
        'search'=>['clicks'=>56*(5+$offset),'impressions'=>5600,'ctr'=>5+$offset,'avgPosition'=>2],
        'analytics'=>['sessions'=>2800+$offset,'views'=>5600],'days'=>$days,'pages'=>$pages,'sample'=>$sample];
}
