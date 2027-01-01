<?php
declare(strict_types=1);
namespace AIVisiory\Google;

use AIVisiory\ServiceWorkbench\Input;
require_once __DIR__.'/../ServiceWorkbench/Input.php';

/** The date, page and query tabs have no common row key. Only an explicit
 * single-page web filter, corroborated by the page totals, can bind the tabs. */
final class SearchExportScope
{
    public const FILTERED='GSC_FILTERED_PREVIEW';
    public const UNREGISTERED='GSC_PAGE_NOT_REGISTERED';
    public const MIXED='GSC_MIXED_SCOPE';

    public static function filters(\Generator $rows):array
    {
        $out=[];
        foreach ($rows as $index=>$row) {
            if (!$index) continue;
            if (count($row)!==2 || $index>50) throw new \InvalidArgumentException('INVALID_GOOGLE_EXPORT');
            $key=match (Input::key(Input::text($row[0],128))) {
                'page','страница','сторінка'=>'page',
                'search type','тип поиска','тип пошуку'=>'type',
                'date','дата'=>'date',
                default=>'other'
            };
            $value=Input::text($row[1],4096);
            if (isset($out[$key]) || $key==='other') $out['other']=true;
            elseif ($key==='type') $out['web']=in_array(Input::key($value),[
                'web','web (text)','web search','веб-поиск','веб-поиск (текст)','веб-пошук','веб-пошук (текст)','веб'
            ],true);
            elseif ($key==='page') $out['page']=$value;
            $out[$key]??=true;
        }
        return $out;
    }

    public static function classify(?array $filters,array $pages,int $clicks,int $impressions,float $position):array
    {
        // Older archives without a Filters tab retain their project import path,
        // but provide no evidence that the export was unfiltered.
        if ($filters===null) return ['kind'=>'unspecified'];
        if (empty($filters['web']) || isset($filters['other'])) return ['kind'=>'filtered'];
        if (!isset($filters['page'])) return ['kind'=>'project'];
        $url=$filters['page'];
        if (count($pages)!==1 || !isset($pages[$url]) || strlen($url)>2048 ||
            preg_match('~[\p{C}\p{Z}#\\\\]|^https?://[^/]*@~iu',$url)) return ['kind'=>'filtered'];
        try {
            if (Input::url($url)!==$url) return ['kind'=>'filtered'];
        } catch (\InvalidArgumentException) { return ['kind'=>'filtered']; }
        $page=$pages[$url];
        // GSC rounds positions in the daily chart and page table independently.
        if ($page['clicks']!==$clicks || $page['impressions']!==$impressions ||
            abs($page['position']-$position)>0.05501) return ['kind'=>'filtered'];
        return ['kind'=>'page','url'=>$url];
    }

    /** Two adjacent completed calendar weeks in the export, Monday through Sunday. */
    public static function weeks(array $days):array
    {
        if (count($days)<14) return [];
        $last=new \DateTimeImmutable(array_key_last($days),new \DateTimeZone('UTC'));
        $end=$last->modify('-'.$last->format('w').' days');
        $weeks=[];
        foreach ([13,6] as $offset) {
            $start=$end->modify("-$offset days");
            $clicks=$impressions=0;
            $weighted=0.0;
            for ($i=0;$i<7;$i++) {
                $date=$start->modify("+$i days")->format('Y-m-d');
                $day=$days[$date]??null;
                if (!$day) return [];
                $clicks+=$day['clicks'];
                $impressions+=$day['impressions'];
                $weighted+=($day['position']??0)*$day['impressions'];
            }
            $weeks[]=['start'=>$start->format('Y-m-d'),'end'=>$date,'clicks'=>$clicks,'impressions'=>$impressions,
                'ctr'=>$impressions?100*$clicks/$impressions:null,'position'=>$impressions?$weighted/$impressions:null];
        }
        return $weeks;
    }
}
