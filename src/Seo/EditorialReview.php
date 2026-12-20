<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\ServiceWorkbench\Input;

/** Evidence is supplied by the user. Never infer credentials, consent or customer identity. */
final class EditorialReview
{
    private const TEXT=[
        'B31'=>['parts','steps'],'D01'=>['setup','measurement'],'D04'=>['source','date','correction'],
        'D10'=>['source','method','sample'],'D16'=>['publisher','editor'],'D17'=>['corrections','dating']
    ];
    private const MATCH=[
        'B23'=>['claim','reference'],'D02'=>['specialty','topic'],'D11'=>['spec','reference'],
        'D14'=>['customer_id','consent_subject'],'D20'=>['checkout_id','return_id'],'P16'=>['current','cited']
    ];

    private static function check(bool $ok):void
    {
        if(!$ok)throw new \InvalidArgumentException('INVALID_HTML_INPUT');
    }

    private static function words(array $row,string $key):string
    {
        return Input::text($row[$key]??null,180);
    }

    private static function compute(string $id,array $row,array $text):array
    {
        if(isset(self::TEXT[$id])){
            $missing=[];$terms=[];
            foreach(self::TEXT[$id] as $field){
                $word=$field==='date'?Input::date($row[$field]??null):Input::key(self::words($row,$field));
                self::check(!in_array($word,$terms,true)&&preg_match('/[\p{L}\p{N}]/u',$word)===1);
                $terms[]=$word;
                if(!QueryReview::contains(Input::key($text['text']),$word))$missing[]=$field;
            }
            self::check(count($terms)===count($row));
            return [$text['ambiguous_main']?null:!$missing,['missing_fields'=>$missing]];
        }
        if(isset(self::MATCH[$id])){
            [$a,$b]=self::MATCH[$id];
            $first=self::words($row,$a);$second=self::words($row,$b);
            $scope=true;
            if($id==='D11'||$id==='B23'){
                $scope=self::words($row,'variant')===self::words($row,'reference_variant');
                if($id==='D11')Input::date($row['date']??null);
            }
            if($id==='D14'){
                self::check(is_bool($row['consent']??null));
                $scope=$row['consent'];
            }
            $match=in_array($id,['D14','D20'],true)?$first===$second:
                preg_replace('/[\p{Z}\s]+/u',' ',$first)===preg_replace('/[\p{Z}\s]+/u',' ',$second);
            return [$id==='P16'?!$match:$scope&&$match,['scope_match'=>$scope,'same_value'=>$match]];
        }
        switch($id){
            case 'B09':
                $sample=Input::key(Input::text($row['paragraph']??null,3000));
                $words=preg_match_all('/[\p{L}\p{N}]+/u',$sample);
                $paragraphs=array_map([Input::class,'key'],explode("\n",$text['sentence_text']));
                return [$text['ambiguous_main']||$words<5?null:in_array($sample,$paragraphs,true),['words'=>$words]];
            case 'B30':
                $minutes=Input::number($row['minutes']??null);
                self::check(is_bool($row['own']??null));
                $method=Input::text($row['method']??null,200,true);
                return [$row['own']&&$minutes>0&&$method!=='',['minutes'=>$minutes,'has_method'=>$method!=='']];
            case 'D03':
                $different=Input::key(self::words($row,'author'))!==Input::key(self::words($row,'publisher'));
                return [$different&&self::words($row,'kind')==='association',['distinct_names'=>$different]];
            case 'D13':
                $period=Input::period($row);
                self::check(is_bool($row['observed']??null));
                $missing=[];
                foreach(['baseline','result'] as $key){
                    if(!isset($row[$key]))$missing[]=$key;
                    else Input::number($row[$key]);
                }
                if(Input::text($row['change']??'',180,true)==='')$missing[]='change';
                return [$row['observed']&&!$missing,$period+['missing'=>$missing,'observed'=>$row['observed']]];
            case 'D15':
                $total=Input::integer($row['total']??null,0,500);
                $ids=$row['ids']??null;$bins=$row['bins']??null;
                self::check(is_array($ids)&&array_is_list($ids)&&count($ids)<=500&&is_array($bins)&&array_is_list($bins)&&count($bins)===5);
                $unique=[];
                foreach($ids as $key)$unique[Input::text($key,80)]=true;
                $sum=0;
                foreach($bins as $n)$sum+=Input::integer($n,0,500);
                return [$total===count($ids)&&$sum===$total&&count($unique)===$total,['total'=>$total,'distribution'=>$sum,'unique'=>count($unique)]];
            case 'D19':
                $entity=self::words($row,'entity_id');
                $sources=[];$match=true;
                foreach(Input::rows($row['records']??null,100,true) as $item){
                    $sources[Input::key(self::words($item,'source'))]=true;
                    if(self::words($item,'entity_id')!==$entity)$match=false;
                }
                return [$match&&count($sources)>=2,['sources'=>count($sources),'one_entity'=>$match]];
            case 'D21':
                $base=Input::integer($row['base_minor']??null,1);
                $now=Input::integer($row['price_minor']??null,0,$base);
                return [round(100*($base-$now)/$base,6),['unit'=>'%','base_minor'=>$base,'price_minor'=>$now]];
            default:throw new \InvalidArgumentException('INVALID_HTML_INPUT');
        }
    }

    public static function analyze(mixed $input,array $text,callable $add):void
    {
        self::check(is_array($input)&&!array_is_list($input));
        foreach($input as $id=>$row){
            self::check(is_string($id)&&is_array($row)&&!array_is_list($row));
            [$value,$proof]=self::compute($id,$row,$text);
            $add($id,$value,$proof,in_array($id,['P16','B09'],true)?$value===true:$value===false);
        }
    }
}
