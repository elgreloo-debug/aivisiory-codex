<?php
declare(strict_types=1);
use AIVisiory\Seo\{SafePageFetcher,HttpFactorEvidence};
require_once __DIR__.'/../src/Seo/SafePageFetcher.php';
require_once __DIR__.'/../src/Seo/HttpFactorEvidence.php';
function captureTimes(array $metrics):array{
    $url='https://example.org/page';
    $hop=['url'=>$url,'status'=>200];
    $response=$hop+['headers'=>['content-type'=>['text/html']],'body'=>'<p>Test</p>']+$metrics;
    $page=SafePageFetcher::fromCapture(['state'=>'COMPLETE','response'=>$response,'hops'=>[$hop]],$url);
    $f=HttpFactorEvidence::fromCapture($page['http_capture'])['factors'];
    return [$f['C04']['status'],$f['C22']['status']];
}
foreach([[[],['NOT_MEASURED','NOT_MEASURED']],[['ttfb_ms'=>0],['OBSERVED','NOT_MEASURED']],
    [['response_ms'=>100],['NOT_MEASURED','OBSERVED']],[['response_ms'=>100,'ttfb_ms'=>40],['OBSERVED','OBSERVED']]] as [$values,$expected]){
    if(captureTimes($values)!==$expected)throw new LogicException('Timing evidence mismatch');
}
foreach(['unknown',false,-1,INF,NAN,3600001] as $bad){
    try{captureTimes(['response_ms'=>$bad]);throw new LogicException('Invalid timing accepted');}
    catch(RuntimeException $e){if($e->getMessage()!=='INVALID_CAPTURE_TIMING')throw $e;}
}
echo "PASS absent, partial, measured and invalid HTTP timing\n";
