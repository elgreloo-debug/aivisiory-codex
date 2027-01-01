<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

use AIVisiory\ServiceWorkbench\Input;
use AIVisiory\Crawl\RobotsPolicy;

require_once __DIR__.'/ObservationReview.php';
require_once __DIR__.'/VisitReview.php';
require_once __DIR__.'/AnswerReview.php';

/** Explicit page, time, origin and typed observations. No provider calls or inferred permissions. */
final class PageObservations
{
    private const SIMPLE='A33 G10 G12 G25 G26 G29 H03 H06 H09 H12 H14 H17 H21 H23 I08 I10 I14 I15 K13 N01 N02 N03 N07 N09 N13 N14 O07 P09 P10 P12 P15 P20';

    public static function valid(bool $condition):void
    {
        if(!$condition)throw new \InvalidArgumentException('INVALID_HTML_INPUT');
    }

    public static function strings(mixed $list,bool $optional=false):array
    {
        self::valid(is_array($list)&&array_is_list($list)&&count($list)<=200&&($optional||$list));
        return array_map(static fn($s)=>Input::text($s,200),$list);
    }

    public static function analyze(mixed $data,string $url,array $text,callable $add,?int $status,bool $noindex):void
    {
        self::valid(is_array($data)&&!array_diff(array_keys($data),['url','observed_at','origin','records']));
        self::valid(Input::url($data['url']??null)===$url);
        $time=Input::stamp($data['observed_at']??null);
        $origin=$data['origin']??null;
        self::valid(in_array($origin,['demo','user_export','manual_capture'],true));
        $records=$data['records']??null;
        self::valid(is_array($records)&&!array_is_list($records));
        // A single report cannot silently overwrite another cohort's G22–G24/G28.
        self::valid(!isset($records['answer_sample'],$records['answers']));
        $emit=static function(string $code,mixed $value,array $facts=[])use($add,$time,$origin){
            $add($code,$value,['observed_at'=>$time,'origin'=>$origin]+$facts,
                match($code){
                    'I18'=>is_int($value)&&$value>0,
                    'P18','H23','P15','P20'=>$value===true,
                    default=>$value===false,
                });
        };
        $simple=explode(' ',self::SIMPLE);
        foreach($records as $id=>$row){
            self::valid(is_string($id)&&is_array($row)&&!array_is_list($row));
            if(in_array($id,$simple,true)){
                if($id==='A33')self::valid(($row['url']??null)===$url);
                if($id==='I14')foreach(self::strings($row['days']??null) as $day)Input::date($day);
                if($id==='P12')self::valid(preg_match('/^[A-Z]{3}$/D',Input::text($row['currency']??null,3))===1);
                $proof=[];
                if($id==='P12'){$proof['currency']=$row['currency'];unset($row['currency']);}
                if($id==='H12'){
                    // Compare offline form fingerprints only. Never accept actual field contents.
                    foreach(['before','after'] as $key)self::valid(preg_match('/^[0-9a-f]{64}$/D',Input::text($row[$key]??null,64))===1);
                }
                if($id==='N03'){
                    foreach(['international_phone','local_phone'] as $key)
                        self::valid(preg_match('/^[+() 0-9.-]+$/D',Input::text($row[$key]??null,40))===1);
                }
                $result=ObservationReview::review($id,$row);
                $emit($id,$result['value'],$proof+['record_sha256'=>$result['input_sha256']]);
                continue;
            }
            if($id==='search'){
                self::search($row,$url,$emit);
            }elseif($id==='bot'){
                $agent=$row['agent']??null;
                $body=Input::text($row['robots']??null,32768,true);
                $rule=RobotsPolicy::evaluate($body,$url,Input::text($agent,64),Input::integer($row['http_status']??null,100,599));
                $decision=$rule['decision'];
                $known=!$rule['warnings']&&in_array(strtolower($agent),['oai-searchbot','perplexitybot'],true)&&$status===200&&in_array($decision,['ALLOWED','DISALLOWED'],true);
                $emit('G02',$known?$decision==='ALLOWED'&&!$noindex:null,compact('decision','agent','noindex'));
            }elseif($id==='annual'){
                $context=[];
                foreach(['market','language','source','query'] as $k)$context[$k]=Input::text($row[$k]??null,120);
                $years=[];
                foreach(Input::rows($row['series']??null,2) as $year){
                    $number=Input::integer($year['year']??null,1900,9999);
                    $months=$year['months']??null;
                    self::valid(count($year)===2&&!isset($years[$number])&&is_array($months)&&array_is_list($months)&&count($months)<=12);
                    $years[$number]=count($months)===12?array_sum(array_map(static fn($v)=>Input::integer($v),$months)):null;
                }
                $last=(int)substr($time,0,4)-1;
                $emit('K17',isset($years[$last],$years[$last-1])?$years[$last]-$years[$last-1]:null,$context+['years'=>$years]);
            }elseif(in_array($id,['N08','H01','H15'],true)){
                $fields=match($id){'N08'=>['address','hours'],'H01'=>['audience','problem'],'H15'=>['deadline','exceptions']};
                $body=$id==='H01'?preg_split('/[.!?\n]/u',trim($text['sentence_text']),2)[0]:$text['text'];
                $terms=[];$missing=[];
                foreach($fields as $key){
                    $term=Input::key(Input::text($row[$key]??null,160));
                    self::valid(!in_array($term,$terms,true)&&preg_match('/[\p{L}\p{N}]/u',$term)===1);
                    if(!QueryReview::contains(Input::key($body),$term))$missing[]=$key;
                    $terms[]=$term;
                }
                $emit($id,$text['ambiguous_main']?null:!$missing,['missing_fields'=>$missing]);
            }elseif($id==='visits'){
                VisitReview::run($row,$url,$emit);
            }elseif($id==='answer_sample'){
                AnswerReview::importedSample($row,$url,$time,$emit);
            }elseif($id==='answers'){
                AnswerReview::run($row,$url,$origin,$emit);
            }else self::valid(false);
        }
    }

    private static function search(array $input,string $url,callable $emit):void
    {
        $request=$input['request']??null;
        $result=$input['result']??null;
        self::valid(is_array($request)&&is_array($result));
        $same=true;
        foreach(['query','region','language','device'] as $k){
            $v=Input::text($request[$k]??null,160);
            if($v!==($result[$k]??null))$same=false;
        }
        self::valid(in_array($request['device'],['desktop','mobile'],true));
        $day=Input::date($request['date']??null);
        $ok=$same&&($result['date']??null)===$day&&($result['status_code']??null)===20000;
        $facts=['date'=>$day,'query'=>$request['query'],'region'=>$request['region']];
        $emit('O04',$ok,$facts);
        $features=$ok?self::strings($result['features']??null,true):[];
        $page=$ok&&($result['url']??null)===$url;
        $snippet=Input::text($result['snippet']??'',500,true);
        $description=Input::text($input['description']??null,500);
        $emit('K10',$page&&$snippet!==''?$snippet===$description:null,$facts);
        $emit('K11',$page?in_array('product-result',self::strings($result['page_features']??null,true),true):null,$facts);
        $emit('K12',$ok?in_array('carousel',$features,true):null,$facts);
        $emit('P17',$ok?in_array('featured_snippet',$features,true):null,$facts);
    }
}
