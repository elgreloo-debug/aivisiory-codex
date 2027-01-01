<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

require_once __DIR__.'/DeclineMethods.php';
require_once __DIR__.'/ReportDetailGrid.php';
require_once __DIR__.'/ReportLocale.php';

/** The series is chronological. Recommendations are sorted by priority, independently of observations. */
final class DeclineRows
{
    private static function matches(array $row,array $check,array $rec,string $source):bool
    {
        $obs=$rec['evidence']['observations']??null;
        if(!is_array($obs)||($rec['service']??null)!=='decline_detection'
            ||($rec['evidence']['rule']??null)!=='SERVICE_OPPORTUNITY'
            ||($check['code']??null)!=='SERVICE_OPPORTUNITY'||($check['source']??null)!==$source
            ||($check['evidence']??null)!==$obs
            ||($check['factors']??null)!==(isset($row['content_context'])?['P05']:[])
            ||($rec['factor']??null)!==$check['factors']
            ||!is_string($rec['problem']??null)||!is_string($rec['recommended_fix']??null))return false;
        // The executor attaches the same source digest to the check and its recommendation.
        // It is not a field of the raw alert, and key order changes after MySQL serialization.
        if(array_key_exists('declared_source_context_sha256',$obs)){
            $digest=$obs['declared_source_context_sha256'];
            if(!is_string($digest)||!preg_match('/^[0-9a-f]{64}$/D',$digest))return false;
            unset($obs['declared_source_context_sha256']);
        }
        return $obs===$row;
    }

    /** The generic compact path has already moved alerts into the live MySQL grid.
     * Keep independent checks (e.g. Google's page-day P05 evidence) in the summary. */
    public static function collapse(array $saved,array $rows):array
    {
        $r=$saved['result'];
        $source=$r['source']??null;
        if(($r['service']??null)!=='decline_detection'||($r['status']??null)!=='PARTIAL'
            ||!in_array($source,['USER_IMPORTED','USER_SUPPLIED_DATA'],true)
            ||!in_array($r['version']??null,[DeclineMethods::GENERIC,DeclineMethods::CONTENT],true)
            ||isset($r['detail']['provider_execution'])||isset($r['detail']['groq_import_receipt'])
            ||($r['detail']['data_quality']['recommendations_suppressed']??null)!==false
            ||!is_array($r['checks']??null)||!array_is_list($r['checks'])
            ||!is_array($r['recommendations']??null)||!array_is_list($r['recommendations'])
            ||count($rows)<=20||count($rows)!==count($r['recommendations']))return $saved;
        $dates=[];
        foreach($rows as $i=>$row){
            $date=$row['date']??null;
            if(!is_string($date)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)||isset($dates[$date])
                ||!is_array($r['checks'][$i]??null))return $saved;
            $dates[$date]=$i;
        }
        foreach($r['recommendations'] as $rec){
            $date=$rec['evidence']['observations']['date']??null;
            if(!is_string($date)||!isset($dates[$date]))return $saved;
            $i=$dates[$date];
            if(!self::matches($rows[$i],$r['checks'][$i],$rec,$source))return $saved;
            unset($dates[$date]);
        }
        $other=array_slice($r['checks'],count($rows));
        foreach($other as $check)if(($check['code']??null)==='SERVICE_OPPORTUNITY')return $saved;
        $saved['detail_grid']['checks_count']=count($r['checks']);
        $saved['detail_grid']['recommendations_count']=count($rows);
        $saved['result']['checks']=$other;
        $saved['result']['recommendations']=[];
        unset($saved['presentation']['recommendations']);
        return $saved;
    }

    /** Fetch the matching advice only for dates visible in this scoped and filtered window. */
    public static function recommendations(\PDO $db,array $scope,string $lang,array $window):array
    {
        if(!$window)return [];
        $dates=[];
        foreach($window as $seq=>$row){
            $date=$row['date']??null;
            if(!is_string($date)||isset($dates[$date]))return [];
            $dates[$date]=$seq;
        }
        // Use both the original ordinal and date. No OFFSET into the priority-sorted recommendations.
        $pairs=json_encode(array_map(static fn($date,$seq)=>['stamp'=>$date,'pos'=>$seq-1],
            array_keys($dates),array_values($dates)),JSON_THROW_ON_ERROR);
        $sql="SELECT r.source,w.pos,
            JSON_EXTRACT(r.report_json,CONCAT('$.checks[',w.pos,']')) AS diagnostic,
            JSON_EXTRACT(r.report_json,CONCAT('$.recommendations[',j.seq-1,']')) AS rec
            FROM service_runs r".ReportDetailGrid::SCOPE."
            CROSS JOIN JSON_TABLE(r.report_json,'$.recommendations[*]' COLUMNS(
                seq FOR ORDINALITY,stamp VARCHAR(32) PATH '$.evidence.observations.date' NULL ON ERROR)) j
            JOIN JSON_TABLE(?,'$[*]' COLUMNS(stamp VARCHAR(32) PATH '$.stamp',pos INT PATH '$.pos')) w
                ON w.stamp=j.stamp".ReportDetailGrid::WHERE."
            AND r.service_id='decline_detection' AND r.state='PARTIAL'
            AND r.source IN ('USER_IMPORTED','USER_SUPPLIED_DATA')
            AND r.report_json->>'$.version' IN (?,?)
            AND r.report_json->>'$.status'='PARTIAL'
            AND JSON_LENGTH(r.report_json,'$.detail.alerts')>20
            AND JSON_LENGTH(r.report_json,'$.detail.alerts')=JSON_LENGTH(r.report_json,'$.recommendations')
            AND JSON_CONTAINS_PATH(r.report_json,'one','$.detail.provider_execution','$.detail.groq_import_receipt')=0
            AND r.report_json->'$.detail.data_quality.recommendations_suppressed'=CAST('false' AS JSON)";
        $q=$db->prepare($sql);
        $q->execute([$pairs,...$scope,DeclineMethods::GENERIC,DeclineMethods::CONTENT]);
        $out=$seen=[];
        while($entry=$q->fetch(\PDO::FETCH_ASSOC)){
            $seq=(int)$entry['pos']+1;
            if(isset($seen[$seq])){unset($out[$seq]);continue;}
            $seen[$seq]=true;
            $rec=json_decode($entry['rec'],true,32,JSON_THROW_ON_ERROR);
            $check=json_decode($entry['diagnostic']??'null',true,32,JSON_THROW_ON_ERROR);
            if(!is_array($check)||!is_array($rec)||!self::matches($window[$seq],$check,$rec,$entry['source']))continue;
            $rec=ReportLocale::recommendation($rec,$lang,$check);
            $out[$seq]=self::render($rec,$scope[2],$scope[3],$lang);
        }
        return $out;
    }

    private static function render(array $rec,int $project,int $id,string $lang):string
    {
        require_once __DIR__.'/View.php';
        $e=static fn($s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        [$label,$plan]=match($lang){
            'ru'=>['Что проверить','План проекта'],
            'uk','ua'=>['Що перевірити','План проєкту'],
            default=>['What to check','Project plan']
        };
        $date=$e($rec['evidence']['observations']['date']);
        $url=$e(ServicePageCopy::planUrl($project,$lang,$id));
        return '<details class="query-advice" data-decline-date="'.$date.'"><summary aria-label="'.$label.' · '.$date.'">'.$label.'</summary>'
            .'<div><strong>'.$e($rec['problem']).'</strong>'.View::recommendationBody($rec,$lang,true)
            .'<p><a href="'.$url.'">'.$plan.' →</a></p></div></details>';
    }
}
