<?php
declare(strict_types=1);
namespace AIVisiory\Google;

use AIVisiory\ServiceWorkbench\Input;
require_once __DIR__.'/LinkSummary.php';

/** Separate, explicit opt-in. A GSC source never establishes a target URL or anchor. */
final class LinkInventory
{
    public const VERSION='gsc-source-lists-v1';
    private const MAX_BYTES=16777216;

    private function __construct(
        public readonly array $summary,
        public readonly array $lists,
        public readonly string $digest,
        public readonly int $bytes
    ) {}

    private static function check(bool $ok):void
    {
        if(!$ok)throw new \InvalidArgumentException('INVALID_LINKING_PAGES');
    }

    /** Called only on the server after file validation, independently of generic JSON imports.
     * Ordinals preserve full bytewise order for addresses with >1024 common characters. */
    public static function fromParsed(array $links):self
    {
        $pages=$links['pages']??null;
        $presence=$links['presence']??null;
        self::check(is_array($pages)&&count($pages)>0&&count($pages)<=20000
            &&is_array($presence)&&count($presence)===count($pages));
        ksort($pages,SORT_STRING);
        $hosts=$sources=[];
        $counts=[1=>0,2=>0];
        $both=0;
        foreach($pages as $url=>$date){
            $mask=$presence[$url]??0;
            self::check(is_string($url)&&Input::url($url)===$url&&in_array($mask,[1,2,3],true));
            if($mask&1)$counts[1]++;
            if($mask&2){
                self::check(is_string($date)&&Input::date($date)===$date);
                $counts[2]++;
            }else self::check($date===null);
            if($mask===3)$both++;
            $host=parse_url($url,PHP_URL_HOST);
            self::check(is_string($host)&&str_contains($host,'.')&&(bool)filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME));
            $hosts[$host]??=[$host,0,0,null];
            $hosts[$host][1]++;
            if($date!==null){
                $hosts[$host][2]++;
                if($date>$hosts[$host][3])$hosts[$host][3]=$date;
            }
            $sources[]=[$url,$date,$mask];
        }
        self::check(max($counts)<=10000&&$counts[2]===($links['dated']??null)
            &&$both===($links['overlap']??null)&&is_int($links['rows']??null)
            &&$links['rows']>=array_sum($counts)&&$links['rows']<=20000);
        ksort($hosts,SORT_STRING);
        $bySize=array_column($hosts,1,0);
        arsort($bySize,SORT_NUMERIC);
        self::check($bySize===($links['hosts']??null));
        $lists=['version'=>self::VERSION,'hosts'=>array_values($hosts),'pages'=>$sources];
        $json=json_encode($lists,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        self::check(strlen($json)<=self::MAX_BYTES);
        return new self(LinkSummary::input($links),$lists,hash('sha256',$json),strlen($json));
    }

    public static function eligible(array $r):bool
    {
        $d=$r['detail']??null;
        $lists=$d['source_inventory']??null;
        $m=$r['metrics']??null;
        if(($r['service']??null)!=='backlinks'||($r['version']??null)!=='gsc-link-sources-v1'
            ||($r['source']??null)!=='USER_IMPORTED'||($r['scope']??null)!=='SUPPLIED_DATASET'
            ||($r['status']??null)!=='PARTIAL'||($r['billing_status']??null)!=='NOT_BILLABLE'
            ||($r['input_provenance']['fixture_is_demo']??null)!==false||($r['url']??null)!==null
            ||($r['checks']??null)!==[]||($r['recommendations']??null)!==[]
            ||!is_array($d)||array_diff(array_keys($d),['metrics','method','top_hosts','sampled','source_inventory'])
            ||($d['method']??null)!=='GSC_LINKING_PAGES'||($d['sampled']??null)!==true
            ||!is_array($m)||($d['metrics']??null)!==$m
            ||!is_array($lists)||count($lists)!==3||($lists['version']??null)!==self::VERSION)return false;
        foreach(['hosts','pages'] as $field){
            $rows=$lists[$field]??null;
            if(!is_array($rows)||!array_is_list($rows)||!$rows||count($rows)>20000
                ||count($rows)!==($m['source_'.$field]??null))return false;
        }
        return true;
    }

    public static function compact(array $saved):array
    {
        if(!self::eligible($saved['result']))return $saved;
        $m=$saved['result']['metrics'];
        $saved['detail_grid']=['key'=>'source_inventory','count'=>$m['source_pages'],'hosts_count'=>$m['source_hosts']];
        unset($saved['result']['detail']['source_inventory']);
        return $saved;
    }
}
