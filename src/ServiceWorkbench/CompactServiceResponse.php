<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

require_once __DIR__.'/ReportDetailGrid.php';
require_once __DIR__.'/Input.php';

/** Optional workbench POST presentation. The immutable report and normal API stay complete. */
final class CompactServiceResponse
{
    /** MySQL may reorder object keys. Keep different values, including null versus zero. */
    private static function trimMap(array &$r,string $code,string $field,array $expected):void
    {
        ksort($expected,SORT_STRING);
        $matches=static function(mixed $map)use($expected):bool{
            if(!is_array($map)||count($map)!==count($expected))return false;
            ksort($map,SORT_STRING);
            return $map===$expected;
        };
        foreach($r['checks']??[] as $i=>$check){
            if(($check['code']??null)===$code&&$matches($check['evidence'][$field]??null))
                unset($r['checks'][$i]['evidence'][$field]);
        }
        if($matches($r['detail']['dataset_factor_observations'][$code]['evidence'][$field]??null))
            unset($r['detail']['dataset_factor_observations'][$code]['evidence'][$field]);
    }

    /** Rebuild only the duplicate lists, using the cluster IDs already assigned by the analyzer. */
    private static function trimKeywords(array &$r,array $rows):void
    {
        $volumes=$difficulty=$terms=$tokens=[];
        foreach($rows as $row){
            $word=$row['keyword']??null;
            $cluster=$row['cluster']??null;
            if(!is_string($word)||!is_int($cluster)||array_key_exists($word,$volumes)||
               !array_key_exists('volume',$row)||!array_key_exists('difficulty',$row))return;
            $volumes[$word]=$row['volume'];
            $difficulty[$word]=$row['difficulty'];
            $terms[$cluster][]=$word;
            $tokens[$cluster]??=[];
            foreach(preg_split('/[^\p{L}\p{N}]+/u',Input::key($word),-1,PREG_SPLIT_NO_EMPTY) as $token)
                $tokens[$cluster][$token]=$token;
        }
        self::trimMap($r,'J15','keyword_volumes',$volumes);
        self::trimMap($r,'J18','keyword_difficulties',$difficulty);
        $clusters=$r['detail']['clusters']??null;
        if(!is_array($clusters)||!array_is_list($clusters)||count($clusters)!==count($terms))return;
        foreach($clusters as $i=>$cluster){
            if(!is_array($cluster)||count($cluster)!==3||($cluster['id']??null)!==$i||!isset($terms[$i])||
                ($cluster['keywords']??null)!==$terms[$i]||($cluster['tokens']??null)!==array_values($tokens[$i]))return;
        }
        unset($r['detail']['clusters']);
    }

    private static function trimLinks(array &$r,array $rows):void
    {
        $hosts=$anchors=[];
        foreach($rows as $row){
            if(!is_string($row['source_url']??null)||!array_key_exists('anchor',$row))return;
            $host=strtolower((string)parse_url($row['source_url'],PHP_URL_HOST));
            if($host==='')return;
            $hosts[$host]=($hosts[$host]??0)+1;
            if($row['anchor']===null)continue;
            if(!is_string($row['anchor']))return;
            $anchor=Input::key($row['anchor']);
            $anchors[$anchor]=($anchors[$anchor]??0)+1;
        }
        self::trimMap($r,'F02','referring_hosts',$hosts);
        self::trimMap($r,'F05','anchor_counts',$anchors);
    }

    /** Validate the complete projection before removing any data from the UI copy.
     * MySQL may reorder page keys. The table is ranked, the input terms are not. */
    private static function trimGaps(array &$saved,array $rows):bool
    {
        $r=$saved['result'];
        $detail=$r['detail'];
        $pages=$detail['pages']??null;
        $own=$saved['page_url']??$r['url']??null;
        $gaps=$detail['gaps']??null;
        $method=$detail['method']??null;
        if(!is_string($own)||!is_array($pages)||!isset($pages[$own])||count($pages)<2||count($pages)>25||
            !is_string($method)||$method===''||!is_array($gaps)||!array_is_list($gaps)||!$rows||
            count($gaps)!==count($rows))return false;
        $rivals=count($pages)-1;
        foreach(['pages'=>count($pages),'competitor_pages'=>$rivals,'missing_terms'=>count($rows)] as $key=>$n){
            if(($r['metrics'][$key]??null)!==$n||($detail['metrics'][$key]??null)!==$n)return false;
        }
        $terms=[];
        foreach($pages as $url=>$phrases){
            if(!is_string($url)||!is_array($phrases)||!array_is_list($phrases)||!$phrases||count($phrases)>500)return false;
            foreach($phrases as $word){
                if(!is_string($word)||$word===''||isset($terms['q:'.$word][$url]))return false;
                $terms['q:'.$word][$url]=true;
            }
        }
        foreach($pages[$own] as $word)unset($terms['q:'.$word]);
        if(count($terms)!==count($gaps))return false;
        $missing=[];
        foreach($gaps as $word){
            if(!is_string($word)||!isset($terms['q:'.$word])||isset($missing['q:'.$word]))return false;
            $missing['q:'.$word]=true;
        }
        foreach($rows as $row){
            $word=$row['keyword']??null;
            $urls=$row['evidence_urls']??null;
            $percent=$row['competitor_coverage_percent']??null;
            if(!is_array($row)||count($row)!==4||!is_string($word)||!isset($terms['q:'.$word])||
                !is_array($urls)||!array_is_list($urls)||count($urls)!==count($terms['q:'.$word])||
                ($row['competitor_pages']??null)!==count($urls)||(!is_int($percent)&&!is_float($percent))||
                (float)$percent!==round(count($urls)*100/$rivals,2))return false;
            foreach($urls as $url){
                if(!is_string($url)||!isset($terms['q:'.$word][$url]))return false;
                unset($terms['q:'.$word][$url]);
            }
            unset($terms['q:'.$word]);
        }
        // Preserve annotated evidence as well as any independently supplied list.
        $matches=static fn($e)=>is_array($e)&&count($e)===2&&($e['method']??null)===$method&&
            ($e['missing_terms']??null)===$gaps;
        $summary=['method'=>$method,'missing_terms_count'=>count($gaps)];
        foreach($r['checks']??[] as $i=>$check){
            if(($check['code']??null)==='CONTENT_GAP'&&$matches($check['evidence']??null))
                $r['checks'][$i]['evidence']=$summary;
        }
        foreach($r['recommendations']??[] as $i=>$rec){
            if(($rec['service']??null)===$r['service']&&($rec['evidence']['rule']??null)==='CONTENT_GAP'&&
                $matches($rec['evidence']['observations']??null))$r['recommendations'][$i]['evidence']['observations']=$summary;
        }
        unset($r['detail']['pages'],$r['detail']['gaps']);
        $saved['result']=$r;
        return true;
    }

    public static function prepare(array $saved,?string $preference,bool $inlineGrid=false):array
    {
        if($preference!=='compact')return $saved;
        $service=$saved['service_id']??null;
        if(!is_string($service)||($saved['result']['service']??null)!==$service)return $saved;
        if($service==='technical_seo'&&isset($saved['result']['detail']['graph_pages'])){
            require_once __DIR__.'/GraphPages.php';
            return GraphPages::compact($saved);
        }
        if($service==='gsc'&&isset($saved['result']['detail']['gsc_table'])){
            if(!ReportDetailGrid::eligible($saved))return $saved;
            $saved['detail_grid']=['key'=>'gsc_table','count'=>count($saved['result']['detail']['gsc_table']['sets']['pages'])];
            unset($saved['result']['detail']['gsc_table'],$saved['result']['detail']['rows']);
            return $saved;
        }
        if($service==='ga4'&&isset($saved['result']['detail']['ga_table'])){
            if(!ReportDetailGrid::eligible($saved))return $saved;
            $saved['detail_grid']=['key'=>'ga_table','count'=>count($saved['result']['detail']['ga_table']['rows'])];
            unset($saved['result']['detail']['ga_table']);
            return $saved;
        }
        if($service==='backlinks'&&isset($saved['result']['detail']['source_inventory'])){
            require_once __DIR__.'/../Google/LinkInventory.php';
            return \AIVisiory\Google\LinkInventory::compact($saved);
        }
        $key=ReportDetailGrid::rowKey($service);
        if($key===null)return $saved;
        if($key==='duplicate_addresses'){
            require_once __DIR__.'/InventoryGrid.php';
            return InventoryGrid::compact($saved);
        }
        if($key==='actions'){
            require_once __DIR__.'/ActionPlanRows.php';
            return ActionPlanRows::compact($saved);
        }
        if($key==='link_responses'){
            require_once __DIR__.'/LinkResponseGrid.php';
            return LinkResponseGrid::compact($saved);
        }
        $rows=$saved['result']['detail'][$key]??null;
        if(!is_array($rows)||!array_is_list($rows))return $saved;
        if($service==='cannibalization'&&$key==='query_page_summaries'){
            if(!ReportDetailGrid::eligible($saved))return $saved;
            require_once __DIR__.'/OverlapRows.php';
            return OverlapRows::compact($saved);
        }
        if($service==='ai_mentions'&&(($saved['result']['source']??null)!=='USER_IMPORTED_AI_OBSERVATIONS'
            ||isset($saved['result']['detail']['groq_import_receipt'])))return $saved;
        if($key==='keywords'||$key==='links'){
            if((!$inlineGrid&&count($rows)<=20)||!ReportDetailGrid::eligible($saved))return $saved;
            if($key==='keywords')self::trimKeywords($saved['result'],$rows);
            else self::trimLinks($saved['result'],$rows);
        }elseif($key==='gap_evidence'){
            if((!$inlineGrid&&count($rows)<=20)||!ReportDetailGrid::eligible($saved)||!self::trimGaps($saved,$rows))return $saved;
        }elseif($key==='opportunities'){
            require_once __DIR__.'/OpportunityRows.php';
            if(!$rows)return OpportunityRows::trimSuppressed($saved);
        }elseif(count($rows)<=20)return $saved;
        $original=$saved;
        $saved['detail_grid']=['key'=>$key,'count'=>count($rows)];
        unset($saved['result']['detail'][$key]);
        if($key==='alerts'){
            require_once __DIR__.'/DeclineRows.php';
            return DeclineRows::collapse($saved,$rows);
        }
        if($key==='opportunities'){
            $saved=OpportunityRows::collapse($saved,$rows);
            if(count($rows)<=20&&!isset($saved['detail_grid']['recommendations_count']))return $original;
        }
        return $saved;
    }
}
