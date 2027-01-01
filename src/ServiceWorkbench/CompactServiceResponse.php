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

    public static function prepare(array $saved,?string $preference,bool $inlineGrid=false):array
    {
        if($preference!=='compact')return $saved;
        $service=$saved['service_id']??null;
        if(!is_string($service)||($saved['result']['service']??null)!==$service)return $saved;
        $key=ReportDetailGrid::rowKey($service);
        if($key===null)return $saved;
        $rows=$saved['result']['detail'][$key]??null;
        if(!is_array($rows)||!array_is_list($rows))return $saved;
        if($service==='ai_mentions'&&(($saved['result']['source']??null)!=='USER_IMPORTED_AI_OBSERVATIONS'
            ||isset($saved['result']['detail']['groq_import_receipt'])))return $saved;
        if($key==='keywords'||$key==='links'){
            if((!$inlineGrid&&count($rows)<=20)||!ReportDetailGrid::eligible($saved))return $saved;
            if($key==='keywords')self::trimKeywords($saved['result'],$rows);
            else self::trimLinks($saved['result'],$rows);
        }elseif($key==='opportunities'){
            require_once __DIR__.'/OpportunityRows.php';
            if(!$rows)return OpportunityRows::trimSuppressed($saved);
        }elseif(count($rows)<=20)return $saved;
        $original=$saved;
        $saved['detail_grid']=['key'=>$key,'count'=>count($rows)];
        unset($saved['result']['detail'][$key]);
        if($key==='opportunities'){
            $saved=OpportunityRows::collapse($saved,$rows);
            if(count($rows)<=20&&!isset($saved['detail_grid']['recommendations_count']))return $original;
        }
        return $saved;
    }
}
