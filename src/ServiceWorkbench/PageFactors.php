<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

require_once __DIR__.'/../Growth/OpportunityEngine.php';
use AIVisiory\Growth\OpportunityEngine;

/** Optional, page-scoped measurements. Never fetches a supplied URL. */
final class PageFactors
{
    public const VERSION='page-factors-20261220-v2';

    private static function check(bool $ok):void
    {
        if(!$ok)throw new \InvalidArgumentException('INVALID_SOURCE_CONTEXT');
    }

    private static function page(array $rows,string $url):void
    {
        foreach($rows as $row)self::check($row['url']===$url);
    }

    private static function reliable(array $input):bool
    {
        foreach([$input,$input['_source_context']??[]] as $c){
            if(!is_array($c)||($c['complete']??true)!==true||($c['sampled']??false)!==false)return false;
        }
        return true;
    }

    private static function comparable(array $a,array $b):bool
    {
        foreach(['property','timezone','search_type'] as $key)if(!is_string($a[$key]??null)||trim($a[$key])==='')return false;
        if(!is_array($a['filters']??null)||($a['complete']??null)!==true||($a['sampled']??null)!==false)return false;
        if(isset($a['provider'])&&$a['provider']!=='google_gsc')return false;
        return $a===$b;
    }

    private static function slice(array $rows):array
    {
        $keys=[];
        foreach($rows as $r)$keys[json_encode([Input::key($r['query']),$r['device'],$r['country']],JSON_THROW_ON_ERROR)]=true;
        ksort($keys);
        return array_keys($keys);
    }

    private static function search(array $data,array $detail,array $config,string $url,bool $ok,callable $emit):void
    {
        $m=$detail['metrics'];
        $current=$detail['period'];
        $prior=null;
        if(isset($config['baseline'])){
            $base=$config['baseline'];
            if(is_array($base)&&($base['provider']??null)==='google_gsc'){
                self::check(!array_diff(array_keys($base),['provider','period','request_context','response']));
                $base=NativeImport::normalize('gsc',$base);
                unset($base['_input_origin']);
            }
            self::check(is_array($base)&&!array_diff(array_keys($base),['start','end','rows','_source_context']));
            $b=Analytics::gsc($base);
            self::page($b['rows'],$url);
            $zone=new \DateTimeZone('UTC');
            $day=static fn($s)=>new \DateTimeImmutable($s,$zone);
            $span=static fn($p)=>$day($p['start'])->diff($day($p['end']))->days;
            $scope=$base['_source_context']??[];
            self::check(is_array($scope));
            if($ok&&$b['metrics']['impressions']>0&&$m['impressions']>0
                &&self::comparable($data['_source_context']??[],NativeImport::context($scope))
                &&$day($b['period']['end'])->modify('+1 day')==$day($current['start'])
                &&$span($current)===$span($b['period'])
                &&self::slice($detail['rows'])===self::slice($b['rows'])){
                $prior=$b['metrics'];
            }
        }
        $ctr=$prior===null?null:round(100*($prior['ctr']-$m['ctr']),8);
        $delta=$prior===null?null:round($m['position']-$prior['position'],8);
        $proof=['current'=>$m,'baseline'=>$prior,'baseline_period'=>$b['period']??null,'comparable'=>$prior!==null];
        $emit('K15',$ctr,'pp',$proof,$ctr>0);
        $emit('K16',$delta,'positions',$proof,$delta>0);
        $candidate=$ok?OpportunityEngine::fromGscPages([['url'=>$url]+$m]):[];
        $type=$candidate[0]['type']??null;
        $canRank=$ok&&$m['position']!==null&&$m['impressions']>=100;
        $rank=$canRank?$type==='NEAR_PAGE_ONE':null;
        $stable=$delta===null?null:abs($delta)<=1;
        $snippet=$type==='CTR_REVIEW'&&$stable===true;
        $proof+=['minimum_impressions'=>100,'position_stable'=>$stable,'stable_max_delta'=>1,'ctr_review'=>$snippet];
        $emit('J19',$rank,'flag',$proof,$rank===true);
        $emit('K18',$snippet?round(100*$m['ctr'],8):null,'%',$proof,$snippet);
    }

    public static function build(string $service,array $data,array $detail,?string $selected,string $now,string $lang):array
    {
        $config=$data['factor_context']??null;
        $keys=match($service){
            'ga4'=>['goal','landing','source','baseline'],
            'gsc','gsc_queries'=>['baseline','source'],
            'backlinks'=>['competitor'],
            default=>throw new \InvalidArgumentException('INVALID_SOURCE_CONTEXT')
        };
        self::check($selected!==null&&is_array($config)&&!array_diff(array_keys($config),
            [...$keys,'captured_at','max_age_seconds','expected_rows']));
        $url=Input::url($selected);
        if($service==='backlinks')self::check($detail['target_url']===$url);
        else self::page($detail['rows'],$url);
        $count=count($data['rows']);
        $declared=isset($config['expected_rows'])?Input::integer($config['expected_rows']):null;
        $missing=$declared===null?null:$declared-$count;
        $captured=$service==='backlinks'?$detail['observed_at']:($config['captured_at']??null);
        if($service==='backlinks'&&isset($config['captured_at']))self::check($config['captured_at']===$captured);
        $age=$captured===null?null:strtotime(Input::stamp($now))-strtotime(Input::stamp($captured));
        $ttl=isset($config['max_age_seconds'])?Input::integer($config['max_age_seconds'],0):null;
        $fresh=$age===null||$ttl===null?null:($age>=0&&$age<=$ttl);
        $ok=$count>0&&self::reliable($data)&&($missing===null||$missing===0)&&$fresh!==false&&($age===null||$age>=0);
        $proof=['page'=>$url,'period'=>$detail['period']??null,'captured_at'=>$captured,'checked_at'=>$now,
            'input_sha256'=>hash('sha256',json_encode($data,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION)),
            'scope_usable'=>$ok,'independently_verified'=>false];
        $checks=[];
        $emit=static function(string $id,mixed $value,string $unit,array $facts,bool $review=false)use(&$checks,$proof,$lang){
            $checks[]=PageFactorText::row($id,$value,$unit,$proof+$facts,$review,$lang);
        };
        $emit('O15',$fresh,'flag',['age_seconds'=>$age,'max_age_seconds'=>$ttl],$fresh===false);
        $emit('O16',$missing,'rows',['expected_rows'=>$declared,'received_rows'=>$count],$missing!==null&&$missing!==0);
        if($service==='ga4'&&isset($config['baseline']))self::check(isset($config['source']));
        if(array_key_exists('source',$config)){
            require_once __DIR__.'/SourceFactors.php';
            $ok=SourceFactors::evaluate($service==='ga4',$data,$detail,$url,$now,$ok,$emit);
        }
        if($service==='ga4'){
            $m=$detail['metrics'];
            $goal=$config['goal']??null;
            self::check(in_array($goal,[null,'lead','purchase','other'],true)&&is_bool($config['landing']??false));
            $cs=$count?$m['converted_sessions']:null;
            $rate=$ok&&$goal!==null&&$cs!==null&&$m['sessions']>0?round(100*$cs/$m['sessions'],8):null;
            $basis=['sessions'=>$m['sessions'],'converted_sessions'=>$cs,'goal'=>$goal,'landing'=>$config['landing']??false];
            $emit('O18',$cs,'sessions',$basis);
            $emit('P03',$rate,'%',$basis);
            $emit('H20',$basis['landing']?$rate:null,'%',$basis);
            $emit('H26',$goal==='lead'?$rate:null,'%',$basis);
        }elseif($service==='backlinks'){
            $emit('O05',$ok?true:null,'flag',['matching_links'=>$count]);
            $rival=$config['competitor']??null;
            $domains=null;$target=null;
            if($rival!==null){
                self::check(is_array($rival)&&!array_diff(array_keys($rival),['target_url','observed_at','rows','complete','sampled']));
                $links=Analyses::run('backlinks',$rival);
                $target=$links['target_url'];
                self::check(strtolower(parse_url($target,PHP_URL_HOST))!==strtolower(parse_url($url,PHP_URL_HOST)));
                if($ok&&$links['links']&&self::reliable($rival)&&$links['observed_at']===$captured)
                    $domains=$links['metrics']['referring_domains'];
            }
            $emit('J13',$domains,'hosts',['competitor_target'=>$target,'competitor_rows'=>count($rival['rows']??[])]);
        }else self::search($data,$detail,$config,$url,$ok,$emit);
        return $checks;
    }
}
require_once __DIR__.'/PageFactorText.php';
