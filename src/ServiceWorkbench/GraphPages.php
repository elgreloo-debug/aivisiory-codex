<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

use AIVisiory\Seo\SiteGraphEvidence;
use AIVisiory\Crawl\UrlReference;
require_once __DIR__.'/../Seo/SiteGraphEvidence.php';

/** Searchable projection of the supplied graph. No assumption of a complete crawl. */
final class GraphPages
{
    public const VERSION='technical-graph-pages-v1';

    /** Keep bytewise URL order for MySQL ordinality, including long common prefixes.
     * Tuples contain URL, incoming pages, outgoing targets, depth, other matches, group. */
    public static function rows(array $detail):array
    {
        $f=$detail['site_graph_factor_observations'];
        $map=$f['E10']['evidence']['link_distribution'];
        $groups=$f['B20']['evidence']['equal_hash_groups'];
        $matches=[];
        $index=0;
        if($groups!==null){
            ksort($groups,SORT_STRING);
            foreach($groups as $hash=>$urls){
                if(!preg_match('/^[0-9a-f]{64}$/D',(string)$hash)||!is_array($urls)||!array_is_list($urls)||count($urls)<2)
                    throw new \InvalidArgumentException('INVALID_GRAPH_GROUP');
                $index++;
                foreach($urls as $url){
                    if(!is_string($url)||!isset($map[$url])||isset($matches[$url]))
                        throw new \InvalidArgumentException('INVALID_GRAPH_MEMBER');
                    $matches[$url]=[count($urls)-1,$index];
                }
            }
        }
        ksort($map,SORT_STRING);
        $rows=[];
        foreach($map as $url=>$page){
            [$count,$group]=$matches[$url]??[$groups===null?null:0,null];
            $rows[]=[$url,$page['incoming_unique_pages'],$page['outgoing_unique_targets'],$page['shortest_depth'],$count,$group];
        }
        return $rows;
    }

    private const FIELDS=[
        'A18'=>['shortest_depth_by_url','unreachable_urls'],
        'E07'=>['shortest_depth_by_url','unreachable_urls'],
        'A19'=>['zero_inlink_nonroot_urls','unreachable_urls'],
        'E06'=>['zero_inlink_nonroot_urls','unreachable_urls'],
        'A30'=>['equal_hash_groups'],'B20'=>['equal_hash_groups'],'E10'=>['link_distribution'],
    ];

    private static function address(mixed $value):string
    {
        $raw=is_string($value)&&strlen($value)===2049?preg_replace('~^(https?://[^/?]+)/(?=\?)~','$1',$value):$value;
        if(Input::url($raw)!==$value)throw new \InvalidArgumentException('INVALID_GRAPH_ADDRESS');
        return $value;
    }

    /** Only remove arrays represented by the table, after checking every copy. */
    public static function eligible(array $r):bool
    {
        $d=$r['detail']??null;
        $inv=$d['inventory']??null;
        $f=$d['site_graph_factor_observations']??null;
        $rows=$d['graph_pages']??null;
        $n=$inv['provided_pages']??null;
        if(($r['service']??null)!=='technical_seo'||($r['version']??null)!==self::VERSION
            ||($r['source']??null)!=='USER_IMPORTED'||($r['status']??null)!=='PARTIAL'
            ||($r['scope']??null)!=='SUPPLIED_DATASET'||($r['billing_status']??null)!=='NOT_BILLABLE'
            ||($r['input_provenance']['fixture_is_demo']??null)!==false||($r['recommendations']??null)!==[]
            ||!is_array($d)||array_diff(array_keys($d),['observed_at','method','scope','metrics','site_graph_factor_observations','inventory','graph_pages'])
            ||($d['scope']??null)!=='SUPPLIED_SITE_GRAPH'||($d['method']??null)!==SiteGraphEvidence::VERSION
            ||($inv['measurement_version']??null)!==SiteGraphEvidence::VERSION||!is_bool($inv['closed_inventory']??null)
            ||!is_int($n)||$n<1||$n>SiteGraphEvidence::MAX_PAGES||!is_array($rows)||!array_is_list($rows)||count($rows)!==$n
            ||!is_array($r['checks']??null)||!array_is_list($r['checks'])||count($r['checks'])!==7||!is_array($f)||count($f)!==7)return false;
        $seen=[];
        foreach($r['checks'] as $check){
            $id=$check['code']??null;
            if(!is_string($id)||!isset(self::FIELDS[$id])||isset($seen[$id])||!is_array($check['evidence']??null)
                ||$check['evidence']!==($f[$id]['evidence']??null))return false;
            $seen[$id]=true;
        }
        $dist=$f['E10']['evidence']['link_distribution']??null;
        $groups=$f['B20']['evidence']['equal_hash_groups']??null;
        if(!is_array($dist)||count($dist)!==$n||($groups!==null&&!is_array($groups))
            ||!is_array($r['metrics']??null)||!is_array($d['metrics']??null))return false;
        foreach(['B20','A30'] as $id){
            $count=$f[$id]['evidence']['hash_coverage_pages']??null;
            if(!is_int($count)||$count<0||$count>$n||($count===$n)!==($groups!==null))return false;
        }
        $depth=$missing=$orphans=[];
        try{
            $root=self::address($inv['root']??null);
            $origin=UrlReference::origin($root);
            if(!isset($dist[$root]))return false;
            ksort($dist,SORT_STRING);
            foreach($dist as $url=>$page){
                if(UrlReference::origin(self::address($url))!==$origin||!is_array($page)||count($page)!==3
                    ||!array_key_exists('shortest_depth',$page))return false;
                $in=$page['incoming_unique_pages']??null;
                $out=$page['outgoing_unique_targets']??null;
                $level=$page['shortest_depth'];
                if(!is_int($in)||$in<0||$in>=$n||!is_int($out)||$out<0||$out>$n
                    ||($level!==null&&(!is_int($level)||$level<0||$level>=$n))||($url===$root)!==($level===0))return false;
                if($level===null)$missing[]=$url;
                else $depth[$url]=$level;
                if($in===0&&$url!==$root)$orphans[]=$url;
            }
            if(self::rows($d)!==$rows)return false;
        }catch(\InvalidArgumentException){return false;}
        if(!$inv['closed_inventory'])$orphans=null;
        foreach(self::FIELDS as $id=>$fields){
            $ev=$f[$id]['evidence'];
            foreach($fields as $field){
                if(!array_key_exists($field,$ev))return false;
                $expect=match($field){
                    'shortest_depth_by_url'=>$depth,'unreachable_urls'=>$missing,
                    'zero_inlink_nonroot_urls'=>$orphans,'equal_hash_groups'=>$groups,'link_distribution'=>$dist,
                };
                $actual=$ev[$field];
                if(is_array($actual)&&!array_is_list($actual))ksort($actual,SORT_STRING);
                if($actual!==$expect)return false;
            }
        }
        foreach(['provided_pages'=>$n,'reachable_pages'=>count($depth),'unreachable_pages'=>count($missing),
            'zero_inlink_pages'=>$orphans===null?null:count($orphans),'equal_hash_groups'=>$groups===null?null:count($groups)] as $key=>$value){
            if(!array_key_exists($key,$r['metrics'])||!array_key_exists($key,$d['metrics'])
                ||$r['metrics'][$key]!==$value||$d['metrics'][$key]!==$value)return false;
        }
        return true;
    }

    public static function compact(array $saved):array
    {
        if(!self::eligible($saved['result']))return $saved;
        $r=&$saved['result'];
        $saved['detail_grid']=['key'=>'graph_pages','count'=>count($r['detail']['graph_pages'])];
        unset($r['detail']['graph_pages']);
        foreach($r['checks'] as $i=>$check){
            $id=$check['code'];
            foreach(self::FIELDS[$id] as $field){
                unset($r['checks'][$i]['evidence'][$field],$r['detail']['site_graph_factor_observations'][$id]['evidence'][$field]);
            }
        }
        return $saved;
    }

    public static function storageLimit(array $r):int
    {
        if(!self::eligible($r))return ReportBudget::DEFAULT_BYTES;
        $bytes=static fn($v)=>strlen(json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        $extra=$bytes($r['detail']['graph_pages']);
        foreach(self::FIELDS as $id=>$fields)foreach($fields as $field)
            $extra+=2*$bytes($r['detail']['site_graph_factor_observations'][$id]['evidence'][$field]);
        return min(16*1048576,ReportBudget::DEFAULT_BYTES+$extra);
    }
}
