<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

require_once __DIR__.'/RecommendationPolicy.php';

/** A finding can occur more than once. Use the input row, not the code or the advice rank. */
final class ActionPlanRows
{
    public const VERSION='action-plan-rules-v3';
    private const LEVELS=['critical'=>'P0','high'=>'P1','medium'=>'P2','low'=>'P3'];

    private static function valid(array $row,int $count):bool
    {
        $key=$row['source_index']??null;
        $code=$row['finding_code']??null;
        $level=$row['severity']??null;
        return count($row)===5 && is_int($key)&&$key>=0&&$key<$count&&is_string($code)
            &&preg_match('/^[A-Z][A-Z0-9_]{1,63}$/D',$code)&&is_string($level)&&isset(self::LEVELS[$level])
            &&($row['priority']??null)===self::LEVELS[$level]&&($row['action_code']??null)==='REVIEW_'.$code;
    }

    private static function matched(array $rec,array $row,string $source,string $at,string $version):?array
    {
        $check=RecommendationPolicy::signal('action_plan','SERVICE_OPPORTUNITY',$row,$source,$at,$version===self::VERSION);
        if(($rec['service']??null)!=='action_plan'||($rec['data_source']??null)!==$source||
            ($rec['severity']??null)!==$row['severity']||($rec['factor']??null)!==$check['factors']||
            ($rec['evidence']['rule']??null)!==$check['code']||($rec['evidence']['observed_at']??null)!==$at||
            ($rec['evidence']['observations']??null)!==$row)return null;
        return $check;
    }

    /** Only complete, native projections can get an increased budget or a collapsed UI copy. */
    public static function eligible(array $r):bool
    {
        $d=$r['detail']??[];
        $rows=$d['actions']??null;
        $source=$r['source']??null;
        $at=$r['observed_at']??null;
        if(($r['service']??null)!=='action_plan'||($r['status']??null)!=='PARTIAL'||
            !in_array($r['version']??null,[self::VERSION,'action-plan-priority-v2','service-workbench-20261105-html'],true)||
            !in_array($source,['USER_SUPPLIED_DATA','USER_IMPORTED'],true)||!is_string($at)||
            ($r['scope']??null)!=='SUPPLIED_DATASET'||($r['billing_status']??null)!=='NOT_BILLABLE'||
            ($r['input_provenance']['fixture_is_demo']??null)!==false||
            !is_array($d)||array_diff(array_keys($d),['actions','count','metrics','method_version'])||
            ($d['method_version']??null)!=='local-data-series-20261104'||
            !is_array($rows)||!array_is_list($rows)||!$rows||count($rows)>500)return false;
        $n=count($rows);
        if(($d['count']??null)!==$n||($r['metrics']['actions_count']??null)!==$n||
            ($r['metrics']['findings_count']??null)!==$n||($d['metrics']??null)!==$r['metrics'])return false;
        foreach(['checks','recommendations'] as $list){
            if(!is_array($r[$list]??null)||!array_is_list($r[$list])||count($r[$list])!==$n)return false;
        }
        $index=[];
        foreach($rows as $i=>$row){
            if(!is_array($row)||!self::valid($row,$n)||isset($index[$row['source_index']]))return false;
            $signal=RecommendationPolicy::signal('action_plan','SERVICE_OPPORTUNITY',$row,$source,$at,$r['version']===self::VERSION);
            $check=$r['checks'][$i];
            if(!is_array($check)||count($signal)!==count($check))return false;
            foreach($signal as $field=>$value)if(($check[$field]??null)!==$value)return false;
            $index[$row['source_index']]=$row;
        }
        foreach($r['recommendations'] as $rec){
            $key=$rec['evidence']['observations']['source_index']??null;
            if(!is_int($key)||!isset($index[$key])||!self::matched($rec,$index[$key],$source,$at,$r['version']))return false;
            if($r['version']===self::VERSION&&($rec['priority']??null)!==$index[$key]['priority'])return false;
            unset($index[$key]);
        }
        return !$index;
    }

    public static function compact(array $saved):array
    {
        if(!self::eligible($saved['result']))return $saved;
        $n=count($saved['result']['detail']['actions']);
        $saved['detail_grid']=['key'=>'actions','count'=>$n,'checks_count'=>$n,'recommendations_count'=>$n];
        $saved['result']['checks']=$saved['result']['recommendations']=[];
        unset($saved['result']['detail']['actions'],$saved['presentation']['recommendations']);
        return $saved;
    }

    public static function recommendations(\PDO $db,array $scope,string $lang,array $window):array
    {
        require_once __DIR__.'/OpportunityRows.php';
        $index=[];
        foreach($window as $row){
            if(!is_array($row)||!self::valid($row,500)||isset($index[$row['source_index']]))return [];
            $index[$row['source_index']]=$row;
        }
        if(!$index||count($index)>20)return [];
        $slots=implode(',',array_fill(0,count($index),'?'));
        $q=$db->prepare("SELECT r.source,r.report_json->>'$.version' AS version,r.report_json->>'$.observed_at' AS measured,
            JSON_EXTRACT(r.report_json,CONCAT('$.recommendations[',j.seq-1,']')) AS advice
            FROM service_runs r".ReportDetailGrid::SCOPE."
            CROSS JOIN JSON_TABLE(r.report_json,'$.recommendations[*]' COLUMNS(
                seq FOR ORDINALITY, idx INT PATH '$.evidence.observations.source_index' NULL ON ERROR)) j"
            .ReportDetailGrid::WHERE." AND r.service_id='action_plan' AND j.idx IN ($slots)");
        $q->execute([...$scope,...array_keys($index)]);
        $out=$seen=[];
        while($item=$q->fetch(\PDO::FETCH_ASSOC)){
            $rec=json_decode($item['advice'],true,32,JSON_THROW_ON_ERROR);
            $k=$rec['evidence']['observations']['source_index']??null;
            if(!is_int($k)||!isset($index[$k]))continue;
            if(isset($seen[$k])){unset($out[$k]);continue;}
            $seen[$k]=true;
            $check=self::matched($rec,$index[$k],$item['source'],(string)$item['measured'],$item['version']);
            if($check)$out[$k]=OpportunityRows::render(ReportLocale::recommendation($rec,$lang,$check),$scope[2],$scope[3],$k,$lang);
        }
        return $out;
    }
}
