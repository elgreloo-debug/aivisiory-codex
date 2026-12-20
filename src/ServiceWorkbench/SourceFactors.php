<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

/** Only normalized page exports and user-declared request metadata. No remote calls. */
final class SourceFactors
{
    private static function requireValid(bool $valid):void
    {
        if(!$valid)throw new \InvalidArgumentException('INVALID_SOURCE_CONTEXT');
    }

    private static function covers(string $property,string $url):bool
    {
        if(str_starts_with($property,'sc-domain:')){
            $domain=strtolower(substr($property,10));
            $host=strtolower((string)parse_url($url,PHP_URL_HOST));
            return str_contains($domain,'.')&&filter_var($domain,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)
                &&($domain===$host||str_ends_with($host,'.'.$domain));
        }
        return preg_match('~^https?://[^/?#]+/~D',$property)===1&&str_starts_with($url,$property);
    }

    private static function request(array $source,bool $ga,array $detail):?bool
    {
        if(!array_key_exists('request',$source))return null;
        $r=$source['request'];
        self::requireValid(is_array($r)&&!array_diff(array_keys($r),['endpoint','status','provider_error','row_count','fields'])
            &&($r['endpoint']??null)===($ga?'runReport':'searchAnalytics.query')
            &&is_int($r['status']??null)&&$r['status']>=100&&$r['status']<600
            &&is_bool($r['provider_error']??null)&&is_int($r['row_count']??null)&&$r['row_count']>=0);
        // Analytics already validated every row, including required dimensions and metric types.
        $fields=$r['fields']??null;
        $required=$ga?['date','pageLocation','sessionDefaultChannelGroup','sessions']:['date','query','page','clicks','impressions','position'];
        $schema=is_array($fields)&&array_is_list($fields)&&count(array_filter($fields,'is_string'))===count($fields)
            &&count(array_unique($fields))===count($fields)&&!array_diff($required,$fields);
        return $schema&&$r['status']>=200&&$r['status']<300&&!$r['provider_error']
            &&$r['row_count']===count($detail['rows']);
    }

    public static function evaluate(bool $ga,array $data,array $detail,string $url,string $now,bool $ok,callable $emit):bool
    {
        $config=$data['factor_context'];
        if(!array_key_exists('source',$config))return $ok;
        $source=$config['source'];
        self::requireValid(is_array($source)&&!array_diff(array_keys($source),
            ['property','timezone','request','change_date','title_before','title_after']));
        $scope=$data['_source_context']??[];
        $property=Input::text($source['property']??null,500);
        $tz=Input::text($source['timezone']??null,80);
        self::requireValid(($scope['provider']??null)===($ga?'google_ga4':'google_gsc')
            &&($scope['property']??null)===$property&&($scope['timezone']??null)===$tz
            &&in_array($tz,\DateTimeZone::listIdentifiers(),true)
            &&($ga?preg_match('~^properties/[1-9][0-9]*$~D',$property)===1:self::covers($property,$url)));
        $dims=$scope['dimensions']??[];
        if($ga){
            if(isset($scope['metrics']))self::requireValid(is_array($scope['metrics'])&&in_array('sessions',$scope['metrics'],true));
        }else{
            self::requireValid(!array_diff(['date','page','query'],$dims)
                &&!array_diff($dims,['date','page','query','device','country']));
            foreach($data['rows'] as $row)foreach(['device','country'] as $key)
                self::requireValid(in_array($key,$dims,true)===(isset($row[$key])&&$row[$key]!=='all'));
        }
        $available=self::request($source,$ga,$detail);
        if(isset($data['error']))$available=false;
        $proof=['property'=>$property,'timezone'=>$tz,'dimensions'=>$dims,'request'=>$source['request']??null];
        $emit('O17',$available,'flag',$proof,$available===false);
        $ok=$ok&&$available!==false;
        $complete=($scope['complete']??null)===true&&($scope['sampled']??null)===false;
        if($ga)$emit('O02',$ok&&$complete?$detail['metrics']['sessions']:null,'sessions',$proof);
        else $emit('O01',$ok?true:null,'flag',$proof);
        $base=$config['baseline']??null;
        if($base===null){
            $emit('O14',null,'flag',$proof);
            $emit($ga?'P14':'K09',null,'pp',$proof);
            return $ok;
        }
        self::requireValid(is_array($base));
        if(isset($base['provider'])){
            self::requireValid(!array_diff(array_keys($base),['provider','period','request_context','response']));
            $base=NativeImport::normalize($ga?'ga4':'gsc',$base);
            unset($base['_input_origin']);
        }
        $allowed=['start','end','rows','_source_context'];
        if($ga)$allowed[]='currency';
        self::requireValid(!array_diff(array_keys($base),$allowed)&&is_array($base['_source_context']??[]));
        $previous=$ga?Analytics::ga4($base):Analytics::gsc($base);
        foreach($previous['rows'] as $row)self::requireValid($row['url']===$url);
        $other=NativeImport::context($base['_source_context']??[]);
        $a=$previous['period'];$b=$detail['period'];
        $day=static fn($date)=>new \DateTimeImmutable($date,new \DateTimeZone('UTC'));
        $span=static fn($window)=>$day($window['start'])->diff($day($window['end']))->days;
        $cutoff=new \DateTimeImmutable($now);
        if(isset($config['captured_at']))$cutoff=min($cutoff,new \DateTimeImmutable($config['captured_at']));
        $closed=$b['end']<$cutoff->setTimezone(new \DateTimeZone($tz))->format('Y-m-d');
        $segments=static function(array $rows)use($ga):array{
            $set=[];
            foreach($rows as $row)$set[$ga?$row['channel']:json_encode([Input::key($row['query']),$row['device'],$row['country']],JSON_THROW_ON_ERROR)]=true;
            ksort($set);
            return $set;
        };
        $matched=$ok&&$complete&&$closed&&isset($scope['filters'])&&$scope===$other
            &&($ga?$detail['currency']===$previous['currency']:!empty($scope['search_type']))
            &&$a['end']<$b['start']&&$span($a)===$span($b)
            &&$segments($previous['rows'])===$segments($detail['rows']);
        $before=$previous['metrics'];$after=$detail['metrics'];
        $matched=$matched&&($ga?($before['conversion_rate']!==null&&$after['conversion_rate']!==null)
            :($before['impressions']>0&&$after['impressions']>0));
        $proof+=['previous_period'=>$a,'closed'=>$closed,'matched'=>$matched,
            'same_scope'=>$scope===$other,'metric'=>$ga?'session_conversion':'ctr'];
        $emit('O14',$matched,'flag',$proof,!$matched);
        $changed=isset($source['change_date'])&&Input::date($source['change_date'])>$a['end']
            &&$source['change_date']<=$b['start'];
        $delta=null;
        if($ga){
            $campaign=$scope['filters']['campaign']??null;
            $goal=$scope['filters']['goal']??null;
            $eligible=$matched&&$changed&&($config['landing']??false)===true&&($scope['filters']['landing']??false)===true
                &&is_string($campaign)&&trim($campaign)!==''&&is_string($goal)&&$goal===($config['goal']??null)
                &&$before['conversion_rate']!==null&&$after['conversion_rate']!==null;
            if($eligible)$delta=round(100*($after['conversion_rate']-$before['conversion_rate']),8);
            $proof+=['baseline_rate'=>$matched?$before['conversion_rate']:null,'current_rate'=>$matched?$after['conversion_rate']:null];
        }else{
            $title=static fn($key)=>isset($source[$key])?Input::text($source[$key],500):null;
            $old=$title('title_before');$new=$title('title_after');
            $stable=$matched&&$before['impressions']>0&&$after['impressions']>0
                &&abs($after['position']-$before['position'])<=1;
            if($stable&&$changed&&$old!==null&&$new!==null&&$old!==$new)
                $delta=round(100*($after['ctr']-$before['ctr']),8);
            $proof+=['stable'=>$stable,'baseline_ctr'=>$matched?$before['ctr']:null,'current_ctr'=>$matched?$after['ctr']:null];
        }
        $emit($ga?'P14':'K09',$delta,'pp',$proof+['change_in_gap'=>$changed],$delta!==null&&$delta<0);
        return $ga?$ok:($ok&&$matched);
    }
}
