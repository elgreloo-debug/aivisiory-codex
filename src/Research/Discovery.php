<?php
declare(strict_types=1);
namespace AIVisiory\Research;

/** Pure calculations over a single market/device snapshot. */
final class Discovery {
    public static function ratio(?int $part,?int $total,bool $sameScope=true):?float {
        return $sameScope && $part!==null && $part>=0 && $total>0 ? round($part/$total,4) : null;
    }
    public static function trend(?array $series):?float {
        $months=MonthlyDemand::ordered($series??[]);
        if(count($months)<6)return null;
        $last=array_key_last($months);
        $before=$after=0;
        for($i=0;$i<6;$i++){
            $n=$months[$last-$i]['search_volume']??null;
            if($n===null)return null;
            if($i<3)$after+=$n; else $before+=$n;
        }
        return $before>=100?round(($after/$before-1)*100,1):null;
    }
    public static function seasons(array $series,int $year):array {
        $months=MonthlyDemand::ordered($series);
        $pairs=[];
        for($m=1;$m<=12;$m++){
            $k=$year*12+$m;
            $a=$months[$k-12]['search_volume']??null;
            $b=$months[$k]['search_volume']??null;
            if($a===null||$b===null)return [];
            $pairs[$m]=[$a,$b];
        }
        return $pairs;
    }
    public static function topics(Reports $s):array {
        $lists=$volume=[];
        foreach($s->ideas as $i=>$idea){
            $key=$idea['keyword'];
            $lists[$key]=array_column(Sample::serp($s->host,$i,$s->market,$s->device,6,10),'url');
            $volume[$key]=$idea['search_volume'];
        }
        $out=[];
        foreach(Insights::clusters($lists) as $group){
            $scores=[];
            foreach($group as $key){
                $matches=0;
                foreach($group as $peer)if($key!==$peer)$matches+=count(array_intersect($lists[$key],$lists[$peer]));
                $scores[$key]=[$matches,$volume[$key]??-1];
            }
            usort($group,static fn($a,$b)=>($scores[$b]<=>$scores[$a])?:strcmp($a,$b));
            $out[]=[$group,$scores[$group[0]][0],$volume[$group[0]]];
        }
        return $out;
    }

    /** Require an exact domain or a unique registered alias. */
    public static function entity(string $name,?string $domain,array $aliases):?string {
        $hits=[];
        foreach($aliases as $host=>$names){
            if($domain!==null&&strtolower($domain)!==$host)continue;
            if(in_array(strtolower(trim($name)),array_map('strtolower',$names),true))$hits[]=$host;
        }
        return count($hits)===1?$hits[0]:null;
    }

    /** Annotation IDs are resolved entities, never substring matches on a brand name. */
    public static function radar(array $answers,array $sites):array {
        $mentions=array_fill_keys($sites,0);
        $known=$cited=$count=$eligible=$recommended=0;
        $seen=$gaps=[];
        $scope=null;
        foreach($answers as $a){
            $slice=[$a['system'],$a['model'],$a['date'],$a['market'],$a['language'],$a['mode']];
            $scope??=$slice;
            if($slice!==$scope)throw new \InvalidArgumentException('Mixed GEO slices');
            $key=$a['prompt'].'@'.$a['version'];
            if(empty($a['text'])||isset($seen[$key]))continue;
            $seen[$key]=true;
            $count++;
            $brands=array_intersect($sites,$a['entities']);
            foreach($brands as $site)$mentions[$site]++;
            if($a['commercial']){
                $eligible++;
                if(in_array($sites[0],$brands,true)&&$a['recommended'])$recommended++;
            }
            if($a['links']===null)continue;
            $known++;
            $hosts=[];
            foreach($a['links'] as $url){
                if(filter_var($url,FILTER_VALIDATE_URL)&&in_array(parse_url($url,PHP_URL_SCHEME),['http','https'],true))
                    $hosts[]=strtolower((string)parse_url($url,PHP_URL_HOST));
            }
            if(in_array($sites[0],$hosts,true))$cited++;
            elseif(array_intersect($hosts,array_slice($sites,1)))$gaps[]=$key;
        }
        $keys=array_keys($seen);sort($keys);
        return ['mentions'=>[$mentions[$sites[0]],$count],'voice'=>[$mentions[$sites[0]],array_sum($mentions)],
            'citations'=>[$cited,$known],'recommendations'=>[$recommended,$eligible],
            'gaps'=>$gaps,'keys'=>$keys,'slice'=>$scope];
    }
    public static function delta(array $a,array $b):?int {
        if(!$a['keys']||$a['keys']!==$b['keys'])return null;
        foreach([0,1,3,4,5] as $i)if($a['slice'][$i]!==$b['slice'][$i])return null;
        if($a['slice'][2]>=$b['slice'][2])return null;
        return $b['mentions'][0]-$a['mentions'][0];
    }
}
