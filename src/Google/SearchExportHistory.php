<?php
declare(strict_types=1);
namespace AIVisiory\Google;

use AIVisiory\Security\Security;
use AIVisiory\ServiceWorkbench\Store;

require_once __DIR__.'/../ServiceWorkbench/Store.php';
require_once __DIR__.'/SearchExportScope.php';
require_once __DIR__.'/ConfirmedPageDays.php';

/** Save only the project analyses an authenticated user requested, never the archive or GA4 titles. */
final class SearchExportHistory
{
    /** Bind both projections to a URL only after validating the page filter and the stored address. */
    private static function pageInputs(array $search,string $url,?ConfirmedPageDays $decline): \Generator
    {
        $period=['start'=>$search['start'],'end'=>$search['end'],'factor_context'=>[]];
        foreach (['date'=>'gsc','query'=>'gsc_queries'] as $field=>$service) {
            $rows=[];
            foreach ($search[$field==='date'?'days':'queries'] as $label=>$row)
                $rows[]=['url'=>$url,$field=>(string)$label]+$row;
            yield [$service,$period+['gsc_export'=>$field,'rows'=>$rows]];
        }
        // Append only the confirmed series, keeping the two existing replay keys stable.
        if ($decline!==null) yield ['decline_detection',$decline->input];
    }

    private static function inputs(array $search): \Generator
    {
        $metrics=[];
        foreach ($search['queries'] as $term=>$row) {
            $metrics[]=['query'=>(string)$term]+$row;
        }
        foreach (['ctr_opportunities','ranking_opportunities'] as $service) {
            yield [$service,['start'=>$search['start'],'end'=>$search['end'],'gsc_metrics'=>$metrics]];
        }
        $history=[];
        foreach ($search['days'] as $date=>$row) {
            $history[]=['date'=>$date,'value'=>$row['clicks']];
        }
        // Keep the boundary comparison when splitting long histories just as in the preview.
        for ($i=0;$i<count($history)-1;$i+=364) {
            yield ['decline_detection',['history'=>array_slice($history,$i,365)]];
        }
        if (isset($search['windows'])) {
            $series=[];
            foreach ($search['windows'] as $week) {
                $series[]=['date'=>$week['end'],'value'=>$week['clicks']];
            }
            yield ['growth_opportunities',['history'=>$series,'keywords'=>[]]];
        }
        // Append both projections after the existing checks to keep prior replay keys stable.
        $period=['start'=>$search['start'],'end'=>$search['end']];
        $daily=[];
        foreach ($search['days'] as $date=>$row) $daily[]=['date'=>$date]+$row;
        $dailyData=$period+['gsc_export'=>'project_date','rows'=>$daily];
        if (!empty($search['projections'])) $dailyData['projections']=$search['projections'];
        yield ['gsc',$dailyData];
        yield ['gsc_queries',$period+['gsc_export'=>'project_query','rows'=>$metrics]];
    }

    public static function save(\PDO $db,int $tenant,int $user,int $project,string $host,
        string $lang,?array $search,string $nonce,?array $ga=null,?array $conversion=null,?array $links=null,
        bool $confirmPageDays=false,bool $saveLinkSources=false): array
    {
        if (($search===null && $ga===null && $conversion===null && $links===null) || !preg_match('/^[a-f0-9]{32}$/D',$nonce)) throw new \InvalidArgumentException('INVALID_EXPORT_KEY');
        if($saveLinkSources&&($links['project_host']??null)!==$host)throw new \InvalidArgumentException('INVALID_LINKING_PAGES');
        $inventory=null;
        if($saveLinkSources){
            require_once __DIR__.'/LinkInventory.php';
            $inventory=LinkInventory::fromParsed($links);
        }
        $saved=[];
        $identity=$search===null?'':hash('sha256',json_encode([$nonce,$search['days'],$search['queries']],JSON_THROW_ON_ERROR));
        $db->beginTransaction();
        try {
            Security::lockProjectAccess($db,$tenant,$user,$project,activeOnly:true);
            $query=$db->prepare('SELECT hostname FROM projects WHERE tenant_id=? AND id=? FOR UPDATE');
            $query->execute([$tenant,$project]);
            if ($query->fetchColumn()!==$host) throw new \RuntimeException('FORBIDDEN');
            $scope=$search['scope']['kind']??'unspecified';
            $urlId=null;
            $inputs=[];
            if ($conversion!==null && ($confirmPageDays || !in_array($conversion['search']['scope']['kind']??'unspecified',['project','unspecified'],true)))
                throw new \InvalidArgumentException(SearchExportScope::MIXED);
            $decline=$confirmPageDays?ConfirmedPageDays::fromExport($search??[],$host):null;
            if ($search!==null && $scope==='page') {
                $url=$search['scope']['url'];
                $registered=$db->prepare('SELECT id FROM project_urls WHERE tenant_id=? AND project_id=? AND url_hash=? AND BINARY url=? FOR UPDATE');
                $registered->execute([$tenant,$project,hash('sha256',$url,true),$url]);
                $urlId=(int)$registered->fetchColumn();
                if (!$urlId) throw new \InvalidArgumentException(SearchExportScope::UNREGISTERED);
                $identity=hash('sha256','page/'.$urlId.'/'.$identity);
                $inputs=self::pageInputs($search,$url,$decline);
            } elseif ($search!==null) {
                if (!in_array($scope,['project','unspecified'],true)) throw new \InvalidArgumentException(SearchExportScope::FILTERED);
                $inputs=self::inputs($search);
            }
            foreach ($inputs as $index=>[$service,$data]) {
                $suffix=isset($data['projections'])?'/'.hash('sha256',json_encode($data['projections'],JSON_THROW_ON_ERROR)):'';
                $key=substr(hash('sha256',"gsc-export/$identity/$index/$service".$suffix),0,32);
                $data['_input_origin']='USER_IMPORTED';
                $result=Store::saveWithinTransaction($db,$tenant,$user,$project,$service,$data,$key,$lang,
                    urlId:$urlId,pageDays:$service==='decline_detection'?$decline:null);
                $saved[]=['service'=>$service,'id'=>$result['report_id'],'replayed'=>$result['replayed']];
            }
            if ($ga!==null) {
                $data=['ga4_export'=>'title_totals','start'=>$ga['start'],'end'=>$ga['end'],
                    'views'=>$ga['views'],'event_count'=>$ga['events'],'key_events'=>$ga['keys'],
                    'title_count'=>count($ga['titles']),'_input_origin'=>'USER_IMPORTED'];
                $key=substr(hash('sha256','ga4-export/'.$nonce.'/'.json_encode($data,JSON_THROW_ON_ERROR)),0,32);
                $result=Store::saveWithinTransaction($db,$tenant,$user,$project,'ga4',$data,$key,$lang);
                $saved[]=['service'=>'ga4','id'=>$result['report_id'],'replayed'=>$result['replayed']];
            }
            if ($conversion!==null) {
                $g=$conversion['search'];
                $a=$conversion['landing'];
                if ($g['start']!==$a['start'] || $g['end']!==$a['end']) throw new \InvalidArgumentException('SOURCE_PERIOD_MISMATCH');
                $data=['start'=>$a['start'],'end'=>$a['end'],'_input_origin'=>'USER_IMPORTED',
                    'gsc'=>['clicks'=>$g['clicks'],'impressions'=>$g['impressions']],
                    'ga4'=>['sessions'=>$a['sessions'],'conversions'=>$a['events']]];
                if ($a['converted']!==null) $data['ga4']['converted_sessions']=$a['converted'];
                $key=substr(hash('sha256','conversion-export/'.$nonce.'/'.json_encode($data,JSON_THROW_ON_ERROR)),0,32);
                $service='conversion_opportunities';
                $result=Store::saveWithinTransaction($db,$tenant,$user,$project,$service,$data,$key,$lang);
                $saved[]=['service'=>$service,'id'=>$result['report_id'],'replayed'=>$result['replayed']];
            }
            if ($links!==null) {
                require_once __DIR__.'/LinkSummary.php';
                $data=LinkSummary::input($links);
                $key=substr(hash('sha256','gsc-links/'.$nonce.'/'.json_encode($data,JSON_THROW_ON_ERROR)
                    .($inventory===null?'':'/'.LinkInventory::VERSION.'/'.$inventory->digest)),0,32);
                $result=Store::saveWithinTransaction($db,$tenant,$user,$project,'backlinks',$data,$key,$lang,linkInventory:$inventory);
                $saved[]=['service'=>'backlinks','id'=>$result['report_id'],'replayed'=>$result['replayed']];
            }
            $db->commit();
            return $saved;
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }
}
