<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

require_once __DIR__.'/ReportDetailGrid.php';
require_once __DIR__.'/GrowthPresentation.php';
require_once __DIR__.'/ReportLocale.php';

/** Rejoin a visible query to its own evidence. Array order, query text and position are not unique. */
final class OpportunityRows
{
    private const FACTORS=['ctr_opportunities'=>'P01','ranking_opportunities'=>'P02'];

    private static function index(array $rows):?array
    {
        $index=[];
        foreach($rows as $row){
            $key=$row['source_index']??null;
            if(!is_int($key)||$key<0||isset($index[$key])||!is_string($row['query']??null))return null;
            $index[$key]=$row;
        }
        return $index;
    }

    private static function matches(array $rec,array $index,string $service):bool
    {
        $obs=$rec['evidence']['observations']??null;
        $key=$obs['source_index']??null;
        return is_int($key)&&isset($index[$key])&&$obs===$index[$key]
            &&($rec['service']??null)===$service&&($rec['factor']??null)===[self::FACTORS[$service]]
            &&($rec['evidence']['rule']??null)==='SERVICE_OPPORTUNITY';
    }

    /** A flagged sample has no advice table. Keep counts and warnings, and offer the original export. */
    public static function trimSuppressed(array $saved):array
    {
        $r=$saved['result'];
        $factor=self::FACTORS[$r['service']]??null;
        $rows=$r['detail']['suppressed_candidates']??null;
        if(!$factor||!empty($r['recommendations'])||($r['detail']['data_quality']['recommendations_suppressed']??null)!==true
            ||!is_array($rows)||!array_is_list($rows)||count($rows)<=20)return $saved;
        unset($r['detail']['suppressed_candidates']);
        self::trimCandidates($r,$factor,$rows);
        $saved['result']=$r;
        $saved['suppressed_count']=count($rows);
        return $saved;
    }

    private static function trimCandidates(array &$r,string $factor,array $rows):void
    {
        foreach($r['checks']??[] as $i=>$check){
            if(($check['code']??null)===$factor&&($check['evidence']['candidates']??null)===$rows)
                unset($r['checks'][$i]['evidence']['candidates']);
        }
        if(($r['detail']['dataset_factor_observations'][$factor]['evidence']['candidates']??null)===$rows)
            unset($r['detail']['dataset_factor_observations'][$factor]['evidence']['candidates']);
    }

    /** Remove only verified duplicate projections from an opt-in UI copy. Never mutate storage or exports. */
    public static function collapse(array $saved,array $rows):array
    {
        $r=$saved['result'];
        $service=$r['service'];
        $factor=self::FACTORS[$service]??null;
        if(!$factor||($r['status']??null)!=='PARTIAL'
            ||!in_array($r['source']??'',['USER_IMPORTED','USER_SUPPLIED_DATA'],true)
            ||($r['detail']['method']??null)!=='HEURISTIC_NOT_FORECAST'
            ||($r['detail']['data_quality']['recommendations_suppressed']??null)!==false
            ||!is_array($r['recommendations']??null)||count($r['recommendations'])!==count($rows)
            ||!is_array($r['checks']??null)||!($index=self::index($rows)))return $saved;
        $remaining=$signals=$index;
        foreach($r['recommendations'] as $rec){
            if(!is_array($rec)||!self::matches($rec,$remaining,$service))return $saved;
            unset($remaining[$rec['evidence']['observations']['source_index']]);
        }
        $kept=[];
        foreach($r['checks'] as $check){
            if(($check['code']??null)==='SERVICE_OPPORTUNITY'){
                $key=$check['evidence']['source_index']??null;
                if(!is_int($key)||!isset($signals[$key])||$check['evidence']!==$signals[$key])return $saved;
                unset($signals[$key]);
                continue;
            }
            $kept[]=$check;
        }
        if($remaining||$signals)return $saved;
        $saved['detail_grid']['checks_count']=count($r['checks']);
        $saved['detail_grid']['recommendations_count']=count($r['recommendations']);
        $r['checks']=$kept;
        self::trimCandidates($r,$factor,$rows);
        $r['recommendations']=[];
        $saved['result']=$r;
        unset($saved['presentation']['recommendations']);
        return $saved;
    }

    /** Return only the original recommendations that belong to the current MySQL window. */
    public static function recommendations(\PDO $db,int $tenant,int $user,int $project,int $id,string $lang,array $rows):array
    {
        if(!$rows||!($index=self::index($rows)))return [];
        $slots=implode(',',array_fill(0,count($rows),'?'));
        $sql="SELECT r.service_id,r.source,JSON_EXTRACT(r.report_json,CONCAT('$.recommendations[',j.seq-1,']')) AS rec
            FROM service_runs r".ReportDetailGrid::SCOPE."
            CROSS JOIN JSON_TABLE(r.report_json,'$.recommendations[*]' COLUMNS(
                seq FOR ORDINALITY, source_index INT PATH '$.evidence.observations.source_index' NULL ON ERROR)) j".
            ReportDetailGrid::WHERE." AND r.service_id IN ('ctr_opportunities','ranking_opportunities')
            AND r.source IN ('USER_IMPORTED','USER_SUPPLIED_DATA') AND r.state='PARTIAL'
            AND r.report_json->>'$.detail.data_quality.recommendations_suppressed'='false'
            AND j.source_index IN ($slots)";
        $q=$db->prepare($sql);
        $q->execute([$tenant,$user,$project,$id,...array_keys($index)]);
        $out=[];$seen=[];
        while($entry=$q->fetch(\PDO::FETCH_ASSOC)){
            $rec=json_decode($entry['rec'],true,32,JSON_THROW_ON_ERROR);
            $service=$entry['service_id'];
            if(!isset(self::FACTORS[$service])||!is_array($rec)||!self::matches($rec,$index,$service))continue;
            $obs=$rec['evidence']['observations'];
            $key=$obs['source_index'];
            if(isset($seen[$key])){unset($out[$key]);continue;}
            $seen[$key]=true;
            $check=RecommendationPolicy::signal($service,'SERVICE_OPPORTUNITY',$obs,$entry['source'],
                (string)($rec['evidence']['observed_at']??''));
            $rec=ReportLocale::recommendation($rec,$lang,$check);
            $item=GrowthPresentation::localize(['service'=>$service,'recommendations'=>[$rec]],$lang,true);
            $out[$key]=self::render($item['recommendations'][0],$project,$id,$key,$lang);
        }
        return $out;
    }

    private static function render(array $rec,int $project,int $id,int $key,string $lang):string
    {
        require_once __DIR__.'/View.php';
        $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        [$label,$plan]=match($lang){
            'ru'=>['Что исправить','План проекта'],
            'uk','ua'=>['Що виправити','План проєкту'],
            default=>['What to fix','Project plan']
        };
        $link=ServicePageCopy::planUrl($project,$lang,$id);
        return '<details class="query-advice" data-source-index="'.$key.'"><summary>'.$label.'</summary>'
            .'<div><strong>'.$e($rec['problem']).'</strong>'.View::recommendationBody($rec,$lang,true)
            .'<p><a href="'.$e($link).'">'.$plan.' →</a></p></div></details>';
    }
}
