<?php
declare(strict_types=1);
namespace AIVisiory\Research;
require_once __DIR__.'/ResearchImport.php';

/** Imported observations with explicit units. Never fill missing facts with sample values. */
final class ProjectSignals
{
    public const FIELDS=[
        101=>'competitor,landing,query,visits,rank,ownRank',
        102=>'query,difficulty,cpc,currency,clicks',
        103=>'competitor,referrer,linked,topic',
        104=>'advertiser,query,ad,position',
        105=>'engine,query,mentioned,tone,evidence',
        106=>'provider,scope,score',
        107=>'query,rank,landing',
        108=>'revenue,cost,currency',
        109=>'visits'
    ];
    public static function fields(int $kind):array
    {
        if(!isset(self::FIELDS[$kind]))throw new \InvalidArgumentException();
        return explode(',','date,url,market,'.self::FIELDS[$kind]);
    }
    public static function validate(int $kind,string $host,array $rows):array
    {
        if(!$rows||count($rows)>1000||!array_is_list($rows))throw new \InvalidArgumentException('LIMIT');
        $schema=array_flip(self::fields($kind));
        $out=[];
        foreach($rows as $row){
            if(!is_array($row)||array_diff_key($schema,$row)||array_diff_key($row,$schema))throw new \InvalidArgumentException('FIELDS');
            $r=[];
            foreach($schema as $field=>$_){
                $raw=$row[$field];
                if(!is_string($raw)&&!is_int($raw)&&!is_float($raw))throw new \InvalidArgumentException('TYPE');
                $v=ResearchImport::text((string)$raw,2048);
                $valid=match($field){
                    'url','landing','referrer','evidence'=>ResearchImport::url($v,$field==='url'?$host:null)===$v&&!str_contains($v,'#'),
                    'date'=>preg_match('/^\d{4}-\d\d-\d\d$/D',$v)&&gmdate('Y-m-d',strtotime($v.' UTC')?:0)===$v,
                    'currency'=>preg_match('/^[A-Z]{3}$/D',$v),
                    'advertiser','competitor'=>filter_var($v,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)&&strtolower($v)!==$host,
                    'scope'=>in_array($v,['domain','page'],true),
                    'tone'=>in_array($v,['positive','neutral','negative','unknown'],true),
                    'mentioned','linked','topic'=>in_array($v,['0','1'],true),
                    'cpc','revenue','cost'=>preg_match('/^(0|[1-9]\d{0,7})(\.\d{1,4})?$/D',$v),
                    'score','difficulty'=>is_numeric($v)&&is_finite((float)$v)&&$v>=0&&$v<=100,
                    'position','rank','ownRank','visits','clicks'=>preg_match('/^(0|[1-9]\d{0,8})$/D',$v)
                        &&(!in_array($field,['position','rank','ownRank'],true)||((int)$v<=1000&&($field==='ownRank'||(int)$v>0))),
                    default=>strlen($v)<=512
                };
                if(!$valid)throw new \InvalidArgumentException('FIELD');
                $r[$field]=$v;
            }
            if($kind===101&&strtolower(parse_url($r['landing'],PHP_URL_HOST))!==strtolower($r['competitor']))throw new \InvalidArgumentException('HOST');
            $dimensions=match($kind){
                101=>['competitor','query','landing'],102=>['query','currency'],103=>['competitor','referrer'],
                104=>['advertiser','query','ad'],105=>['engine','query'],106=>['provider','scope'],
                107=>['query','landing'],108=>['currency'],109=>[]
            };
            $key=json_encode(array_intersect_key($r,array_flip(['date','url','market',...$dimensions])),JSON_THROW_ON_ERROR);
            if(isset($out[$key])&&$r!==$out[$key])throw new \InvalidArgumentException('CONFLICT');
            $out[$key]=$r;
        }
        return array_values($out);
    }
}
