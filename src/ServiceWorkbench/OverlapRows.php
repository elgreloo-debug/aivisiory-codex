<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

/** UI projection of a saved cannibalization report. Each SQL table expands groups into URL rows. */
final class OverlapRows
{
    private const FACTORS=['B26','E12','P07'];
    private const DIMENSIONS=['K05'=>'query','K06'=>'url','K07'=>'device','K08'=>'country'];

    private static function pageCount(mixed $groups):?int
    {
        if(!is_array($groups)||!array_is_list($groups))return null;
        $count=0;
        foreach($groups as $group){
            $pages=$group['pages']??null;
            if(!is_array($pages)||!array_is_list($pages)||count($pages)<2)return null;
            $count+=count($pages);
        }
        return $count;
    }

    /** Remove repeated projections only when they match the report's other copy.
     * Search Console dimensions can include additional URLs with no overlap. Keep
     * their actual group counts and leave the full breakdown in the JSON export. */
    private static function factors(array &$r,array $overlaps):void
    {
        $detail=$r['detail'];
        foreach($r['checks']??[] as $i=>$check){
            $code=$check['code']??null;
            if(!is_string($code))continue;
            $e=$check['evidence']??null;
            $factor=$detail['dataset_factor_observations'][$code]??null;
            if(!is_array($e)||($factor['evidence']??null)!==$e)continue;
            if(in_array($code,self::FACTORS,true)){
                if(($e['same_context_overlaps']??null)!==$overlaps||($e['overlap_contexts']??null)!==count($overlaps))continue;
                unset($e['same_context_overlaps']);
            }elseif(isset(self::DIMENSIONS[$code])){
                if(($e['dimension']??null)!==self::DIMENSIONS[$code]||!is_array($e['groups']??null)||
                    array_key_exists('groups_count',$e))continue;
                foreach($e['groups'] as $group){
                    if(!is_array($group)||count($group)!==4||array_diff(['clicks','impressions','ctr','position'],array_keys($group)))continue 2;
                }
                $e['groups_count']=count($e['groups']);
                unset($e['groups']);
            }else continue;
            $r['checks'][$i]['evidence']=$e;
            $r['detail']['dataset_factor_observations'][$code]['evidence']=$e;
        }
        $metrics=['overlap_contexts','queries_with_multiple_pages','queries_with_same_context_overlap'];
        foreach(['url','country','device'] as $dimension){
            $values=$r['metric_provenance'][$metrics[0]]['sample_scope'][$dimension]??null;
            if(!is_array($values)||!array_is_list($values)||!$values||count(array_filter($values,'is_string'))!==count($values))continue;
            if($dimension!=='url'&&count($values)<=20)continue;
            foreach($metrics as $key){
                $scope=$r['metric_provenance'][$key]['sample_scope']??[];
                if(($scope[$dimension]??null)!==$values||isset($scope[$dimension.'_count']))continue 2;
            }
            foreach($metrics as $key){
                $r['metric_provenance'][$key]['sample_scope'][$dimension.'_count']=count($values);
                unset($r['metric_provenance'][$key]['sample_scope'][$dimension]);
            }
        }
    }

    /** Recommendations have their own sort order. Match the full dated observation,
     * verify one check and one task per context, and compare all advice and translations.
     * Different or annotated results keep their own cards. */
    private static function advice(array &$saved,array $overlaps,int $pageRows):void
    {
        $r=$saved['result'];
        $recs=$r['recommendations']??[];
        $patch=$saved['presentation']['recommendations']??[];
        if(!$overlaps||!array_is_list($recs)||count($recs)!==count($overlaps)||
            !is_array($patch)||($patch&&(!array_is_list($patch)||count($patch)!==count($recs))))return;
        $signature=static fn($row)=>hash('sha256',serialize($row));
        $index=[];
        foreach($overlaps as $row){
            $hash=$signature($row);
            if(isset($index[$hash]))return;
            $index[$hash]=$row;
        }
        $checks=[];
        $signal=null;
        $remaining=$index;
        foreach($r['checks']??[] as $check){
            if(($check['code']??null)!=='QUERY_OVERLAP'){
                $checks[]=$check;
                continue;
            }
            $obs=$check['evidence']??null;
            $hash=$signature($obs);
            if(!isset($remaining[$hash])||$remaining[$hash]!==$obs||($check['factors']??null)!==self::FACTORS)return;
            unset($remaining[$hash],$check['evidence']);
            $signal??=$check;
            if($check!==$signal)return;
        }
        if($remaining||!$signal)return;
        $common=null;
        $ids=[];
        foreach($recs as $i=>$rec){
            $id=$rec['recommendation_id']??null;
            $obs=$rec['evidence']['observations']??null;
            $hash=$signature($obs);
            if(!is_string($id)||$id===''||isset($ids[$id])||!isset($index[$hash])||$index[$hash]!==$obs||
                ($rec['service']??null)!=='internal_links'||($rec['factor']??null)!==self::FACTORS||
                ($rec['evidence']['rule']??null)!=='QUERY_OVERLAP'||($patch[$i]??null)!==($patch[0]??null))return;
            $ids[$id]=true;
            unset($index[$hash],$rec['recommendation_id'],$rec['evidence']['observations']);
            $common??=$rec;
            if($rec!==$common)return;
        }
        $summary=['period'=>$r['detail']['period'],'overlap_contexts'=>count($overlaps),'page_rows'=>$pageRows];
        $checks[]=$signal+['evidence'=>$summary];
        $r['checks']=$checks;
        $r['recommendations']=[$recs[0]];
        $r['recommendations'][0]['evidence']['observations']=$summary;
        $saved['result']=$r;
        if($patch)$saved['presentation']['recommendations']=[$patch[0]];
    }

    public static function compact(array $saved):array
    {
        $r=$saved['result'];
        $rows=self::pageCount($r['detail']['query_page_summaries']??null);
        $overlaps=$r['detail']['overlaps']??null;
        $pageRows=self::pageCount($overlaps);
        if(!$rows||$pageRows===null||!is_array($r['checks']??[])||!is_array($r['recommendations']??[]))return $saved;
        $saved['detail_grid']=['key'=>'query_page_summaries','count'=>$rows,'overlap_count'=>$pageRows,
            'checks_count'=>count($r['checks']??[]),'recommendations_count'=>count($r['recommendations']??[])];
        unset($r['detail']['query_page_summaries'],$r['detail']['overlaps']);
        self::factors($r,$overlaps);
        $saved['result']=$r;
        self::advice($saved,$overlaps,$pageRows);
        return $saved;
    }
}
