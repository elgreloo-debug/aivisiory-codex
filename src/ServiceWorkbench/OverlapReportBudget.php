<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

require_once __DIR__.'/Analytics.php';

/** Validate only the native, non-billable projection of up to 1,000 GSC rows.
 * A page can contribute to a date-specific overlap and a cross-date summary.
 * Neither projection, on its own, is the complete input. */
final class OverlapReportBudget
{
    private const FACTORS=['B26','E12','P07'];
    private const DIMENSIONS=['K05'=>'query','K06'=>'url','K07'=>'device','K08'=>'country'];

    public static function accepts(array $report):bool
    {
        $detail=$report['detail']??null;
        $source=$report['source']??null;
        $origin=$report['input_provenance']??null;
        if(($report['service']??null)!=='cannibalization'||($report['parent_service']??null)!=='internal_links'||
            ($report['version']??null)!=='service-workbench-20261105-html'||($report['status']??null)!=='PARTIAL'||
            ($report['scope']??null)!=='SUPPLIED_DATASET'||!array_key_exists('url',$report)||$report['url']!==null||
            !is_int($report['project_id']??null)||!is_array($report['metric_provenance']??null)||
            array_diff(array_keys($report),['version','service','parent_service','project_id','url','scope','source','input_provenance',
                'status','observed_at','analyzed_at','metric_provenance','metrics','checks','recommendations','detail','billing_status','billing','limits'])||
            !in_array($source,['USER_SUPPLIED_DATA','USER_IMPORTED'],true)||($origin['origin']??null)!==$source||
            ($origin['fixture_is_demo']??null)!==false||($origin['independently_verified']??null)!==false||
            ($report['billing_status']??null)!=='NOT_BILLABLE'||($report['billing']['billable']??null)!==false||
            ($report['billing']['charged_cents']??null)!==0||!is_array($detail)||
            array_diff(array_keys($detail),['period','overlaps','query_page_summaries','metrics','method',
                'dataset_factor_observations','dataset_factor_counts'])||
            ($detail['method']??null)!=='Same query/date/device/country overlap plus descriptive cross-date URL aggregates from imported GSC rows; page impressions may represent multiple URLs per search; no ranking harm or canonical target inferred')
            return false;
        try{
            return self::tables($detail,$report['metrics']??[])&&self::evidence($report);
        }catch(\InvalidArgumentException|\TypeError|\JsonException){return false;}
    }

    /** The original URL can gain one slash when its path was empty. */
    private static function inputUrl(mixed $url):string
    {
        $input=preg_replace('~^(https?://[^/?]+)/(?=\\?|$)~','$1',Input::text($url,2049));
        if(Input::url($input)!==$url)throw new \InvalidArgumentException('INVALID_REFERENCE');
        return $input;
    }

    private static function tables(array $detail,array $metrics):bool
    {
        $period=Input::period($detail['period']??[]);
        $groups=Input::rows($detail['query_page_summaries']??null,500,true);
        $overlaps=Input::rows($detail['overlaps']??null,500,true);
        if(count($metrics)!==3||($detail['period']['kind']??null)!==$period['kind']||($detail['metrics']??null)!==$metrics||
            ($metrics['queries_with_multiple_pages']??null)!==count($groups)||
            ($metrics['overlap_contexts']??null)!==count($overlaps))return false;
        $summary=$flags=$matched=$raw=[];
        $days=0;
        foreach($groups as $group){
            $q=Input::key(Input::text($group['query']??null));
            $pages=Input::rows($group['pages']??null,1000);
            $total=Input::integer($group['total_page_impressions']??null,1,1000000000000000);
            if(count($group)!==4||count($pages)<2||isset($summary[$q])||!is_bool($group['same_context_overlap']??null))return false;
            $flags[$q]=$group['same_context_overlap'];
            $sum=0;
            foreach($pages as $page){
                self::inputUrl($page['url']??null);
                $url=$page['url'];
                $n=Input::integer($page['impressions']??null,1,$total);
                $clicks=Input::integer($page['clicks']??null,0,$n);
                $observed=Input::integer($page['observed_days']??null,1,1000);
                $days+=$observed;
                if($days>1000||count($page)!==6||isset($summary[$q][$url])||
                    Input::number($page['weighted_average_position']??null,1000)<1||
                    (float)Input::number($page['impression_share_percent']??null,100)!==round($n*100/$total,2))return false;
                $summary[$q][$url]=['impressions'=>$n,'clicks'=>$clicks,'days'=>$observed,'dates'=>[]];
                $sum+=$n;
            }
            if($sum!==$total)return false;
        }
        $contexts=[];
        foreach($overlaps as $row){
            $q=Input::key(Input::text($row['query']??null));
            $pages=Input::rows($row['pages']??null,1000);
            $date=Input::date($row['date']??null);
            $key=serialize([$q,$date,$row['device']??null,$row['country']??null]);
            if(count($row)!==5||count($pages)<2||isset($contexts[$key])||empty($flags[$q]))return false;
            $contexts[$key]=$matched[$q]=true;
            foreach($pages as $page){
                $inputUrl=self::inputUrl($page['url']??null);
                $url=$page['url'];
                if(count($page)!==8||!isset($summary[$q][$url])||Input::key(Input::text($page['query']??null))!==$q||
                    ($page['date']??null)!==$date||($page['device']??null)!==($row['device']??null)||
                    ($page['country']??null)!==($row['country']??null))return false;
                $item=&$summary[$q][$url];
                $item['impressions']-=Input::integer($page['impressions']??null,1);
                $item['clicks']-=Input::integer($page['clicks']??null);
                if(isset($item['dates'][$date]))$days++;
                $item['dates'][$date]=true;
                if($days>1000||count($item['dates'])>$item['days']||$item['clicks']<0||$item['clicks']>$item['impressions'])return false;
                unset($item);
                $raw[]=['url'=>$inputUrl]+$page;
            }
        }
        // Reuse the original scope, duplicate, numeric and time-range checks for the dated subset.
        if($raw)Analytics::gsc($period+['rows'=>$raw]);
        return count($matched)===count(array_filter($flags))&&($metrics['queries_with_same_context_overlap']??null)===count($matched);
    }

    /** K05–K08 can also include one-page queries and rows with zero impressions. */
    private static function groups(string $code,array $e,array $facts):bool
    {
        $groups=$e['groups']??null;
        if(($e['dimension']??null)!==self::DIMENSIONS[$code]||!is_array($groups)||count($groups)>1000)return false;
        if(!$groups)return in_array($code,['K07','K08'],true);
        $clicks=$impressions=0;
        foreach($groups as $label=>$g){
            if(!is_array($g)||count($g)!==4||!array_key_exists('ctr',$g)||!array_key_exists('position',$g))return false;
            Input::text((string)$label,match($code){'K05'=>500,'K06'=>2049,default=>64});
            if($code==='K06')self::inputUrl($label);
            $n=Input::integer($g['impressions']??null,0,1000000000000000);
            $c=Input::integer($g['clicks']??null,0,$n);
            if($n){
                if(abs(Input::number($g['ctr'],1)-$c/$n)>1e-12||Input::number($g['position'],1000)<1)return false;
            }elseif($g['ctr']!==null||$g['position']!==null)return false;
            $impressions+=$n;
            $clicks+=$c;
        }
        return ($facts['K01']['evidence']['impressions']??null)===$impressions&&
            ($facts['K02']['evidence']['clicks']??null)===$clicks;
    }

    private static function evidence(array $report):bool
    {
        $d=$report['detail'];
        $facts=$d['dataset_factor_observations']??null;
        $checks=$report['checks']??null;
        $tasks=$report['recommendations']??null;
        $n=count($d['overlaps']);
        if(!is_array($facts)||count($facts)!==11||!is_array($checks)||!array_is_list($checks)||count($checks)!==11+$n||
            !is_array($tasks)||!array_is_list($tasks)||count($tasks)!==$n)return false;
        foreach($report['metrics'] as $metric=>$value){
            $provenance=$report['metric_provenance'][$metric]??null;
            if(($provenance['value']??null)!==$value||($provenance['period']??null)!==$d['period']||
                ($provenance['source']??null)!==$report['source'])return false;
        }
        $index=[];
        foreach($d['overlaps'] as $row)$index[hash('sha256',serialize($row))]=$row;
        $pending=$index;
        foreach($checks as $check){
            $code=$check['code']??null;
            $e=$check['evidence']??null;
            if(!is_string($code)||!is_array($e))return false;
            if($code==='QUERY_OVERLAP'){
                $key=hash('sha256',serialize($e));
                if(($pending[$key]??null)!==$e||($check['factors']??null)!==self::FACTORS||
                    ($check['source']??null)!==$report['source'])return false;
                unset($pending[$key]);
                continue;
            }
            if(($facts[$code]['evidence']??null)!==$e||($e['period']??null)!==$d['period']||
                ($check['source']??null)!=='USER_IMPORTED_DATA')return false;
            unset($facts[$code]);
            if(in_array($code,self::FACTORS,true)){
                if(($e['same_context_overlaps']??null)!==$d['overlaps']||($e['overlap_contexts']??null)!==$n||
                    ($e['queries_with_multiple_pages']??null)!==count($d['query_page_summaries']))return false;
            }elseif(isset(self::DIMENSIONS[$code])){
                if(!self::groups($code,$e,$d['dataset_factor_observations']))return false;
            }elseif(!in_array($code,['K01','K02','K03','K04'],true))return false;
        }
        $ids=[];
        foreach($tasks as $task){
            $obs=$task['evidence']['observations']??null;
            $key=hash('sha256',serialize($obs));
            $id=$task['recommendation_id']??null;
            if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id)||isset($ids[$id])||($task['project_id']??null)!==$report['project_id']||
                !isset($index[$key])||$index[$key]!==$obs||($task['evidence']['rule']??null)!=='QUERY_OVERLAP'||
                ($task['service']??null)!=='internal_links'||($task['factor']??null)!==self::FACTORS||
                ($task['data_source']??null)!==$report['source']||($task['analysis_version']??null)!==$report['version'])return false;
            $ids[$id]=true;
            unset($index[$key]);
        }
        return !$index&&!$pending&&!$facts;
    }
}
