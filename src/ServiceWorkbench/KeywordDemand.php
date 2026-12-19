<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/Input.php';

/** Observations supplied for one keyword. Do not infer market volume from site visits. */
final class KeywordDemand
{
    public static function analyze(array $years,int $endYear):array
    {
        $series=[];
        $scope=null;
        foreach(Input::rows($years,10) as $row){
            $year=Input::integer($row['year']??null,1900,$endYear);
            if(isset($series[$year]))throw new \InvalidArgumentException('DUPLICATE_DEMAND_YEAR');
            $context=[];
            foreach(['source','market','language','metric'] as $key)$context[$key]=Input::text($row[$key]??null,100);
            if($scope!==null&&$scope!==$context)throw new \InvalidArgumentException('DEMAND_SCOPE_MISMATCH');
            $scope=$context;
            $volume=isset($row['annual_total'])?Input::integer($row['annual_total']):null;
            $peak=null;
            if(array_key_exists('seasons',$row)){
                $seasons=$row['seasons'];
                if(!is_array($seasons)||count($seasons)!==4)throw new \InvalidArgumentException('INVALID_SEASON_SET');
                $counts=[];
                foreach(['winter','spring','summer','autumn'] as $name)
                    $counts[$name]=Input::integer($seasons[$name]??null);
                if($volume!==null&&$volume!==array_sum($counts))throw new \InvalidArgumentException('INCONSISTENT_DEMAND_TOTAL');
                $volume=array_sum($counts);
                $peaks=array_keys($counts,max($counts),true);
                $peak=count($peaks)===1?$peaks[0]:null;
            }
            $series[$year]=['volume'=>$volume,'peak'=>$peak];
        }
        ksort($series,SORT_NUMERIC);
        $year=array_key_last($series);
        $current=$series[$year];
        $previous=$series[$year-1]??null;
        $usable=$scope['metric']==='search-volume';
        $delta=$usable&&isset($current['volume'],$previous['volume'])?$current['volume']-$previous['volume']:null;
        $peak=$usable&&$previous&&$current['peak']===$previous['peak']?$current['peak']:null;
        return ['year'=>$year,'scope'=>$scope,'annual_change'=>$delta,'repeated_peak'=>$peak,
            'reason'=>!$usable?'NOT_SEARCH_VOLUME':($previous===null?'NO_ADJACENT_YEAR':($delta===null?'MISSING_TOTAL':null))];
    }
}
