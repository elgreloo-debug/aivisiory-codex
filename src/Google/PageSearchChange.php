<?php
declare(strict_types=1);
namespace AIVisiory\Google;
use AIVisiory\Impact\ImpactCalculator;
require_once __DIR__.'/../ImpactCalculator.php';

/** Only a parsed single-URL web search export. This preview never creates a verified change. */
final class PageSearchChange
{
    public static function preview(array $report,mixed $edit,mixed $width):array
    {
        if($edit===null || $edit==='')return [];
        $url=$report['scope']['url']??null;
        if(($report['scope']['kind']??null)!=='page'||!is_string($url)||array_keys($report['pages']??[])!==[$url])
            return ['state'=>'scope'];
        $zone=new \DateTimeZone('America/Los_Angeles');
        $today=new \DateTimeImmutable('today',$zone);
        if(!is_string($edit)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$edit)||$edit<'2015-08-22'
            ||$edit>$today->format('Y-m-d')||!in_array($width,['1','7','14','28'],true))
            return ['state'=>'invalid'];
        $day=\DateTimeImmutable::createFromFormat('!Y-m-d',$edit,$zone);
        if(!$day||$day->format('Y-m-d')!==$edit)return ['state'=>'invalid'];

        $result=['state'=>'ready','url'=>$url,'day'=>$edit,'width'=>(int)$width];
        $samples=[];
        foreach(['before'=>-(int)$width,'after'=>1] as $key=>$first){
            $rows=[];$missing=[];
            for($i=0;$i<(int)$width;$i++){
                $date=$day->modify(($first+$i).' days');
                $iso=$date->format('Y-m-d');
                if(!$i)$start=$iso;
                $row=$report['days'][$iso]??null;
                if(!$row||$date>=$today){
                    $missing[]=$iso;
                    continue;
                }
                $rows[]=['source'=>'gsc','clicks'=>$row['clicks'],'impressions'=>$row['impressions'],
                    'position_weighted_sum'=>$row['impressions']>0?$row['position']*$row['impressions']:0];
            }
            $result[$key]=['start'=>$start,'end'=>$iso,'count'=>count($rows),'missing'=>$missing];
            if($missing)$result['state']='incomplete';
            $samples[$key]=$rows;
        }
        if($result['state']!=='ready')return $result;
        foreach(['clicks','impressions','ctr','average_position'] as $metric){
            $a=ImpactCalculator::summarize($samples['before'],'gsc',$metric)['value'];
            $b=ImpactCalculator::summarize($samples['after'],'gsc',$metric)['value'];
            $result['metrics'][$metric]=$a===null||$b===null
                ?['before'=>$a,'after'=>$b,'delta'=>null]:ImpactCalculator::change($a,$b,$metric);
        }
        return $result;
    }
}
