<?php
declare(strict_types=1);
namespace AIVisiory\Google;

use AIVisiory\Platform\ProviderResponseNormalizer;
use AIVisiory\ServiceWorkbench\{Analyses,Input};
require_once __DIR__.'/../Platform/ProviderResponseNormalizer.php';
require_once __DIR__.'/../ServiceWorkbench/Analyses.php';

/** Parse a saved response without credentials or network access. */
final class OfflinePageSpeed
{
    public static function read(int $http,string $body,string $target,string $strategy):array
    {
        $target=Input::url($target);
        if(!in_array($strategy,['mobile','desktop'],true))throw new \InvalidArgumentException('INVALID_STRATEGY');
        if(strlen($body)>16777216)throw new \InvalidArgumentException('RESPONSE_TOO_LARGE');
        $base=['scope'=>'IMPORTED_SAMPLE_ONLY','provider_verified'=>false,'device'=>$strategy,'target_sha256'=>hash('sha256',$target)];
        if($http!==200)return $base+['available'=>false,'http_status'=>$http,'score_percent'=>null];
        $response=ProviderResponseNormalizer::normalize('pagespeed',$http,$body);
        if(!$response['ok'])return $base+['available'=>false,'http_status'=>$http,'score_percent'=>null];
        $lab=$response['data']['lighthouseResult'];
        if(isset($lab['runtimeError']))throw new \UnexpectedValueException('LIGHTHOUSE_ERROR');
        if(($lab['configSettings']['formFactor']??null)!==$strategy
            ||Input::url($lab['requestedUrl']??null)!==$target||Input::url($lab['finalUrl']??null)!==$target)
            throw new \UnexpectedValueException('PAGESPEED_SCOPE_MISMATCH');
        $time=Input::text($lab['fetchTime']??null,40);
        $stamp=Input::stamp(preg_replace('/\.[0-9]{1,9}Z$/D','Z',$time));
        $score=Input::number($lab['categories']['performance']['score']??null,1);
        $workbench=['observed_at'=>$stamp,'kind'=>'lab','lighthouse_performance'=>$score];
        $report=Analyses::run('pagespeed',$workbench);
        $lcp=$lab['audits']['largest-contentful-paint']??null;
        $metrics=self::lcp($strategy,'lab','single',null);
        if($lcp!==null&&is_array($lcp)&&isset($lcp['numericValue'])){
            if(($lcp['numericUnit']??null)!=='millisecond'||isset($lcp['errorMessage']))
                throw new \UnexpectedValueException('INVALID_LCP_AUDIT');
            $metrics=self::lcp($strategy,'lab','single',$lcp['numericValue']);
        }elseif($lcp!==null&&!is_array($lcp))throw new \UnexpectedValueException('INVALID_LCP_AUDIT');
        return $base+['available'=>true,'http_status'=>$http,'workbench'=>$workbench,'lcp'=>$metrics,
            'score_percent'=>round($score*100,2),'band'=>$report['assessments']['lighthouse_performance']['band']];
    }

    /** A field percentile must come from a separately scoped field dataset. */
    public static function lcp(string $device,string $kind,string $statistic,mixed $value):array
    {
        if(!in_array($device,['mobile','desktop'],true)||!in_array([$kind,$statistic],[['lab','single'],['field','p75']],true))
            throw new \InvalidArgumentException('INVALID_LCP_SCOPE');
        $slots=['mobile_lab_ms'=>null,'desktop_lab_ms'=>null,'mobile_field_p75_ms'=>null,'desktop_field_p75_ms'=>null];
        if($value!==null)$slots[$device.($kind==='field'?'_field_p75_ms':'_lab_ms')]=Input::number($value,3600000);
        return $slots;
    }

    /** Durations in a supplied window only, not a complete Lighthouse TBT audit. */
    public static function blockingMs(array $durations):int|float|null
    {
        if(!array_is_list($durations)||count($durations)>10000)throw new \InvalidArgumentException('INVALID_TASKS');
        if(!$durations)return null;
        $total=0;
        foreach($durations as $ms)$total+=max(0,Input::number($ms,3600000)-50);
        return $total;
    }
}
