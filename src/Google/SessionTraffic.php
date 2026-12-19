<?php
declare(strict_types=1);
namespace AIVisiory\Google;
use AIVisiory\ServiceWorkbench\Input;
require_once __DIR__.'/../ServiceWorkbench/Input.php';
require_once __DIR__.'/../Platform/ProviderResponseNormalizer.php';

/** One GA4 runReport export grouped solely by session source and medium. */
final class SessionTraffic
{
    private const AI_HOSTS=['chatgpt.com','chat.openai.com','perplexity.ai','www.perplexity.ai',
        'gemini.google.com','copilot.microsoft.com','claude.ai'];

    public static function channel(?string $source,?string $medium):?string
    {
        $medium=strtolower(trim($medium??''));
        $host=strtolower(trim($source??''));
        if(in_array($medium,['cpc','ppc','paidsearch','paid_social','paid-social','cpm'],true))return 'paid';
        if($medium==='referral'&&in_array($host,self::AI_HOSTS,true))return 'ai_referral';
        if($host==='(direct)'&&$medium==='(none)')return 'direct';
        if(in_array($medium,['organic','email','referral','social'],true))return 'other';
        return null;
    }

    public static function read(string $json):array
    {
        if(strlen($json)>4194304)throw new \InvalidArgumentException('SOURCE_TOO_LARGE');
        $parsed=\AIVisiory\Platform\ProviderResponseNormalizer::normalize('google_ga4',200,$json);
        if(!$parsed['ok'])throw new \UnexpectedValueException('GA4_ERROR');
        $data=$parsed['data'];
        $object=json_decode($json,false,64,JSON_THROW_ON_ERROR);
        $headers=['dimensionHeaders'=>['sessionSource','sessionMedium'],'metricHeaders'=>['sessions']];
        foreach($headers as $key=>$names){
            $fields=$object->$key??null;
            if(!is_array($fields)||count($fields)!==count($names))throw new \UnexpectedValueException('INVALID_TRAFFIC_HEADERS');
            foreach($names as $i=>$name)if(($fields[$i]->name??null)!==$name)
                throw new \UnexpectedValueException('INVALID_TRAFFIC_HEADERS');
        }
        if(property_exists($object->metricHeaders[0],'type')&&$object->metricHeaders[0]->type!=='TYPE_INTEGER')
            throw new \UnexpectedValueException('INVALID_TRAFFIC_METRIC');
        if(($data['rowCount']??null)!==count($data['rows'])||count($data['rows'])>10000)
            throw new \UnexpectedValueException('INCOMPLETE_TRAFFIC');
        if(property_exists($object,'metadata')&&!is_object($object->metadata))
            throw new \UnexpectedValueException('INVALID_METADATA');
        $meta=$data['metadata']??[];
        foreach(['subjectToThresholding','dataLossFromOtherRow'] as $flag)
            if(array_key_exists($flag,$meta)&&$meta[$flag]!==false)throw new \UnexpectedValueException('INCOMPLETE_TRAFFIC');
        if(array_key_exists('samplingMetadatas',$meta)&&$object->metadata->samplingMetadatas!==[])
            throw new \UnexpectedValueException('INCOMPLETE_TRAFFIC');
        $totals=['paid'=>0,'ai_referral'=>0,'direct'=>0,'other'=>0,'unknown'=>0];
        $seen=[];
        foreach($object->rows??[] as $row){
            $dv=$row->dimensionValues??null;
            $mv=$row->metricValues??null;
            if(!is_array($dv)||count($dv)!==2||!is_array($mv)||count($mv)!==1||
               !is_string($mv[0]->value??null)||!preg_match('/^(0|[1-9][0-9]{0,10})$/D',$mv[0]->value))
                throw new \UnexpectedValueException('INVALID_TRAFFIC_ROW');
            $source=Input::text($dv[0]->value??null,500);
            $medium=Input::text($dv[1]->value??null,100);
            foreach([$source,$medium] as $label)if(in_array($label,["RESERVED_TOTAL","RESERVED_MINIMUM","RESERVED_MAXIMUM","RESERVED_COUNT"],true))
                throw new \UnexpectedValueException("AGGREGATE_IN_GROUPS");
            $key=json_encode([$source,$medium],JSON_THROW_ON_ERROR);
            if(isset($seen[$key]))throw new \UnexpectedValueException('DUPLICATE_TRAFFIC_GROUP');
            $seen[$key]=true;
            $totals[self::channel($source,$medium)??'unknown']+=(int)$mv[0]->value;
        }
        if($seen&&($meta['emptyReason']??'')!=='')throw new \UnexpectedValueException('CONFLICTING_EMPTY_REASON');
        if(property_exists($object,'totals')&&$object->totals!==[]){
            if(!is_array($object->totals)||count($object->totals)!==1)
                throw new \UnexpectedValueException('AMBIGUOUS_TOTAL');
            $total=$object->totals[0];
            $dimensions=$total->dimensionValues??null;
            $metrics=$total->metricValues??null;
            if(!is_array($dimensions)||count($dimensions)!==2||
                ($dimensions[0]->value??null)!=='RESERVED_TOTAL'||($dimensions[1]->value??null)!=='RESERVED_TOTAL'||
                !is_array($metrics)||count($metrics)!==1||($metrics[0]->value??null)!==(string)array_sum($totals))
                throw new \UnexpectedValueException('SESSION_TOTAL_MISMATCH');
        }
        return ['scope'=>'IMPORTED_GA4_GROUPS_ONLY','provider_verified'=>false,'groups'=>count($seen),
            'sessions'=>$seen?array_sum($totals):null,'channels'=>$seen?$totals:null];
    }
}
