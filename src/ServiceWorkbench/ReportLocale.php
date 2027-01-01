<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

require_once __DIR__.'/../Audit/RuleBook.php';
require_once __DIR__.'/RecommendationPolicy.php';
require_once __DIR__.'/DeclineRecommendations.php';
require_once __DIR__.'/ServicePageCopy.php';

require_once __DIR__.'/VerificationSummary.php';
require_once __DIR__.'/ComparisonPresentation.php';
require_once __DIR__.'/ReportComparison.php';
require_once __DIR__.'/MetricText.php';
use AIVisiory\Audit\RuleBook;

/** Translate only known deterministic wording. Never change the stored report, facts or source text. */
final class ReportLocale
{
    private const LANGS=['en','ru','uk'];
    private const FIELDS=['problem','recommended_fix','implementation_steps','verification_method','expected_outcome'];

    public static function recommendation(array $rec,string $lang,?array $check=null):array
    {
        $lang=ServicePageCopy::locale($lang);
        $code=$rec['evidence']['rule']??null;
        if(!is_string($code)||$code==='IMPORTED_AI_SUGGESTION')return $rec;
        $standard=[];$adapted=[];
        static $rules=[],$texts=[];
        foreach(self::LANGS as $locale){
            try{
                $rule=$rules[$locale][$code]??=RuleBook::rule($code,$locale);
                $candidate=$rec;
                $candidate['problem']=$rule['title'];
                $candidate['recommended_fix']=$rule['fix'];
                $candidate['implementation_steps']=$rule['steps'];
                $candidate['verification_method']=$rule['verification'];
                if(is_array($candidate['expected_outcome']??null))$candidate['expected_outcome']['text']=($texts[$locale]??=RuleBook::text($locale))['outcome_note'];
                $standard[$locale]=$candidate;
                if($check!==null && isset($check['severity'],$check['category'],$check['source'],$check['code'],$check['factors'])){
                    $candidate=RecommendationPolicy::apply($candidate,$check,$locale);
                    if(($rec['service']??null)==='decline_detection'&&$code==='SERVICE_OPPORTUNITY')
                        $candidate=DeclineRecommendations::apply($candidate,$check['evidence'],$locale);
                    $adapted[$locale]=$candidate;
                }
            }catch(\InvalidArgumentException|\TypeError){continue;}
        }
        $originalProblem=$rec['problem']??null;
        // Per-field exact equality protects original suggestions and historical method variants.
        foreach([$adapted,$standard] as $variants){
            if(!isset($variants[$lang]))continue;
            foreach(self::FIELDS as $field){
                if(!array_key_exists($field,$rec))continue;
                if($field==='expected_outcome'){
                    if(!is_array($rec[$field])||!isset($rec[$field]['text'],$variants[$lang][$field]['text']))continue;
                    foreach($variants as $variant)if(($variant[$field]['text']??null)===$rec[$field]['text']){
                        $rec[$field]['text']=$variants[$lang][$field]['text'];break;
                    }
                }else foreach($variants as $variant)if(array_key_exists($field,$variant)&&$variant[$field]===$rec[$field]){
                    $rec[$field]=$variants[$lang][$field];break;
                }
            }
        }
        if($check!==null&&($rec['service']??null)==='decline_detection'&&$code==='SERVICE_OPPORTUNITY'
            &&($rec['problem']??null)===$originalProblem&&($adapted[$lang]['problem']??null)!==$originalProblem){
            $translated=DeclineRecommendations::localizedProblem($rec,$check,$lang);
            if($translated!==null)$rec['problem']=$translated;
        }
        return $rec;
    }

    public static function patch(array $r,string $lang):array
    {
        $lang=ServicePageCopy::locale($lang);
        $checks=[];
        foreach($r['checks']??[] as $check)if(is_array($check)&&is_string($check['code']??null)){
            $signature=hash('sha256',serialize($check['evidence']??null));
            $checks[$check['code']][$signature]=$check;
        }
        $patch=[];
        if($values=MetricText::googleSummary($r,$lang))$patch['metric_values']=$values;
        // The freshly saved report must identify the series even when there are
        // no individual alerts or recommendations. Match the permanent HTML.
        if(($r['service']??null)==='decline_detection'&&is_array($r['detail']['content_context']??null)){
            try{
                $patch['decline_context_lines']=DeclineContentContext::lines($r['detail']['content_context'],$lang);
            }catch(\InvalidArgumentException){
                // Do not invent context for a historical, incomplete series.
            }
        }
        if($summary=VerificationSummary::build($r,$lang)){
            $patch['verification']=$summary;
            $comparison=$r['detail']['metric_comparison']??null;
            if(is_array($comparison)){
                $lines=['status'=>ComparisonPresentation::state($comparison['status']??'INCOMPARABLE',$lang)];
                foreach($comparison['changes']??[] as $i=>$row)if(is_array($row))$lines['changes'][$i]=ComparisonPresentation::measurement($row,$lang);
                foreach($comparison['not_measured']??[] as $i=>$row)if(is_array($row))$lines['missing'][$i]=ComparisonPresentation::missing($row,$lang);
                foreach($comparison['limitations']??[] as $i=>$limit)$lines['limits'][$i]=ComparisonPresentation::limitation((string)$limit,$lang);
                $patch['comparison_lines']=$lines;
            }
        }
        if(($r['service']??null)==='keyword_recommendations'){
            require_once __DIR__.'/HeadingPhrases.php';
            if(($r['detail']['method']??null)===HeadingPhrases::VERSION)$patch['heading_phrases']=HeadingPhrases::section($r['detail'],$lang);
        }
        $lab=$r['detail']['pagespeed_lab']??null;
        if(($r['service']??null)==='pagespeed'&&($lab['origin']??null)==='USER_IMPORTED'
            &&isset($lab['device'],$lab['version'],$lab['score_percent'])){
            require_once __DIR__.'/LighthouseImport.php';
            $summary=LighthouseImport::summary($lab,$lang);
            if(($lab['summary']??null)!==$summary)$patch['lab_summary']=$summary;
        }
        foreach($r['recommendations']??[] as $i=>$rec){
            if(!is_array($rec))continue;
            $code=$rec['evidence']['rule']??null;
            if(!is_string($code))continue;
            $observations=$rec['evidence']['observations']??null;
            $candidate=$checks[$code][hash('sha256',serialize($observations))]??null;
            $check=is_array($candidate)&&($candidate['evidence']??null)===$observations?$candidate:null;
            $localized=self::recommendation($rec,$lang,$check);
            foreach(self::FIELDS as $field)if(($localized[$field]??null)!==($rec[$field]??null))$patch['recommendations'][$i][$field]=$localized[$field];
        }
        static $limits=null;
        $limits??=json_decode((string)file_get_contents(__DIR__.'/../../config/service_report_limit_copy.json'),true,16,JSON_THROW_ON_ERROR);
        foreach($r['limits']??[] as $i=>$limit)foreach($limits as $row)if(in_array($limit,$row,true)){
            if($limit!==$row[$lang])$patch['limits'][$i]=$row[$lang];break;
        }
        return $patch;
    }

    public static function result(array $r,string $lang):array
    {
        $patch=self::patch($r,$lang);
        if(isset($patch['lab_summary']))$r['detail']['pagespeed_lab']['summary']=$patch['lab_summary'];
        foreach($patch['recommendations']??[] as $i=>$fields)$r['recommendations'][$i]=array_replace($r['recommendations'][$i],$fields);
        foreach($patch['limits']??[] as $i=>$value)$r['limits'][$i]=$value;
        return $r;
    }
}
