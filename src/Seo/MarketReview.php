<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\ServiceWorkbench\Input;

/** One imported snapshot per measurement, scoped to the selected page. */
final class MarketReview
{
    private static function requireValid(bool $ok):void
    {
        if(!$ok)throw new \InvalidArgumentException('INVALID_HTML_INPUT');
    }

    private static function host(mixed $url):string
    {
        return preg_replace('/^www\./','',strtolower(rtrim(parse_url(Input::url($url),PHP_URL_HOST),'.')));
    }

    private static function snapshot(array $s,string $url,callable $add):void
    {
        foreach(['query','language','city','market'] as $key)$info[$key]=Input::text($s[$key]??null,150);
        $info['date']=Input::date($s['date']??null);
        self::requireValid(in_array($s['device']??null,['mobile','desktop'],true)&&is_bool($s['complete']??null));
        $info['device']=$s['device'];
        $info['complete']=$s['complete'];
        $own=self::host($url);
        $rival=self::host($s['rival']??null);
        self::requireValid($own!==$rival);
        $hosts=[];$rank=null;$position=0;$pack=false;
        foreach(Input::rows($s['results']??null,100,true) as $row){
            $type=$row['type']??null;
            self::requireValid(in_array($type,['ad','local-pack','organic'],true)&&!array_diff(array_keys($row),['url','type']));
            if($type==='local-pack')$pack=true;
            if($type!=='organic')continue;
            ++$position;
            $host=self::host($row['url']??null);
            if($host!==$own)$hosts[$host]=true;
            if($host===$rival)$rank??=$position;
        }
        $info['organic_count']=$position;
        $add('J06',$s['complete']?count($hosts):null,$info,false);
        $add('J10',$s['complete']?$rank:null,$info+['rival'=>$rival],false);
        $add('J14',$s['complete']?$pack:null,$info,false);
    }

    private static function season(array $input,callable $add):void
    {
        foreach(['market','language','source','query'] as $k)$proof[$k]=Input::text($input[$k]??null,120);
        $years=[];
        foreach(Input::rows($input['months']??null,24,true) as $row){
            self::requireValid(count($row)===2);
            $date=Input::date(Input::text($row['month']??null,7).'-01');
            [$year,$month]=array_map('intval',explode('-',$date));
            self::requireValid(!isset($years[$year][$month]));
            $years[$year][$month]=Input::integer($row['volume']??null);
        }
        ksort($years);
        $peaks=[];
        foreach($years as $year=>$volumes){
            if(count($volumes)!==12)continue;
            $top=array_keys($volumes,max($volumes),true);
            if(count($top)===1)$peaks[$year]=$top[0];
        }
        $proof['peak_months']=$peaks;
        $known=count($peaks)===2&&array_key_last($peaks)===array_key_first($peaks)+1;
        $add('J16',$known?intdiv(reset($peaks)%12,3)===intdiv(end($peaks)%12,3):null,$proof,false);
    }

    private static function performance(array $p,string $url,callable $add):void
    {
        self::requireValid(Input::url($p['url']??null)===$url);
        $proof=['observed_at'=>Input::stamp($p['observed_at']??null)];
        if(isset($p['psi'])){
            $psi=$p['psi'];
            $device=$psi['strategy']??null;
            self::requireValid(in_array($device,['mobile','desktop'],true));
            $lab=$psi['lighthouseResult']??[];
            $success=!isset($psi['error'])&&!isset($lab['runtimeError'])&&($lab['finalUrl']??null)===$url
                &&($lab['configSettings']['formFactor']??null)===$device;
            $score=$lab['categories']['performance']['score']??null;
            $audit=$lab['audits']['largest-contentful-paint']??[];
            $lcp=$audit['numericValue']??null;
            $add('O03',$success&&$score!==null?round(100*Input::number($score,1),4):null,$proof+['strategy'=>$device,'unit'=>'points'],false);
            $mobile=$success&&$device==='mobile'&&($audit['numericUnit']??null)==='millisecond'&&$lcp!==null;
            $add('C17',$mobile?Input::number($lcp):null,$proof+['strategy'=>$device,'unit'=>'ms','source_type'=>'lab'],false);
        }
        if(isset($p['field'])){
            $field=$p['field'];
            $valid=($field['device']??null)==='desktop'&&($field['source']??null)==='field'
                &&($field['scope']??null)==='url'&&($field['unit']??null)==='ms';
            $add('C18',$valid?Input::number($field['lcp_p75']??null):null,$proof+['unit'=>'ms','scope'=>'url','source_type'=>'field'],false);
        }
        if(isset($p['image'])){
            $img=$p['image'];
            $a=Input::integer($img['before_bytes']??null,1);
            $b=Input::integer($img['after_bytes']??null,1);
            $add('C10',($img['readable']??null)===true?$a-$b:null,$proof+['unit'=>'bytes','before'=>$a,'after'=>$b],$a<$b);
        }
        if(isset($p['cache_status'])){
            $status=Input::text($p['cache_status'],2048);
            $clean=preg_replace('~"[^"]*"~','""',$status);
            $hit=preg_match('/;\s*hit\s*(?:;|,|$)/i',$clean)===1;
            $add('C14',str_contains($status,'"')?null:$hit,$proof,false);
        }
        if(isset($p['trace'])){
            $trace=$p['trace'];
            $start=Input::number($trace['start_ms']??null);
            $end=Input::number($trace['end_ms']??null);
            self::requireValid($end>$start);
            $sum=0;$last=$start;
            foreach(Input::rows($trace['main_tasks']??null,500,true) as $row){
                $at=Input::number($row['at_ms']??null);
                $duration=Input::number($row['duration_ms']??null);
                self::requireValid($at>=$last&&$at+$duration<=$end);
                $last=$at+$duration;
                $sum+=max(0,$duration-50);
            }
            $add('C21',round($sum,6),$proof+['start_ms'=>$start,'end_ms'=>$end,'unit'=>'ms'],$sum>0);
        }
    }

    public static function analyze(mixed $data,string $url,array $text,callable $add):void
    {
        self::requireValid(is_array($data)&&$data&&!array_diff(array_keys($data),['serp','demand','performance','offer','competitor']));
        foreach($data as $row)self::requireValid(is_array($row)&&!array_is_list($row));
        if(isset($data['serp']))self::snapshot($data['serp'],$url,$add);
        if(isset($data['demand']))self::season($data['demand'],$add);
        if(isset($data['performance']))self::performance($data['performance'],$url,$add);
        if(isset($data['offer'])){
            $o=$data['offer'];
            $query=Input::key(Input::text($o['query']??null,240));
            $hasPrice=$hasDelivery=false;
            foreach(['price','cost','цена','стоимость','ціна','вартість'] as $cue)$hasPrice=$hasPrice||QueryReview::contains($query,$cue);
            foreach(['delivery','shipping','доставка','доставкой','доставкою'] as $cue)$hasDelivery=$hasDelivery||QueryReview::contains($query,$cue);
            $body=Input::key($text['text']);
            $terms=Input::key(Input::text($o['terms']??null,120));
            $offer=Input::key(Input::text($o['offer']??null,120));
            self::requireValid($terms!==$offer);
            $aligned=QueryReview::contains($body,$terms)&&QueryReview::contains($body,$offer);
            $add('B24',$hasPrice&&!$text['ambiguous_main']?$aligned:null,compact('query','terms','offer'),!$aligned);
            $add('J17',$hasPrice&&$hasDelivery,compact('query','hasPrice','hasDelivery'),false);
        }
        if(isset($data['competitor'])){
            $c=$data['competitor'];
            $host=self::host($c['url']??null);
            self::requireValid($host!==self::host($url));
            $excerpt=Input::key(Input::text($c['excerpt']??null,5000));
            $date=Input::date($c['test_date']??null);
            $model=Input::key(Input::text($c['model']??null,80));
            $method=Input::key(Input::text($c['test_phrase']??null,120));
            self::requireValid($model!==$method);
            $found=QueryReview::contains($excerpt,$model)&&QueryReview::contains($excerpt,$date)&&QueryReview::contains($excerpt,$method);
            $add('J11',$found,compact('host','date','model','method'),!$found);
        }
    }
}
