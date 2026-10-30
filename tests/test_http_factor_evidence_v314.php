<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/HttpFactorEvidence.php';
use AIVisiory\Seo\HttpFactorEvidence;
$base=['source'=>'HTTP_CAPTURE','responses'=>[
 ['url'=>'https://example.org/old','status'=>301,'headers'=>['Location'=>'/new']],
 ['url'=>'https://example.org/new','status'=>200,'headers'=>['X-Robots-Tag'=>'noindex'],'duration_ms'=>145,'ttfb_ms'=>80]
]];
$r=HttpFactorEvidence::fromCapture($base);
assert(count($r['factors'])===7);
if(count($r['factors'])!==7||$r['factors']['A08']['evidence']['redirect_hops']!==1||$r['factors']['C04']['status']!=='OBSERVED')throw new RuntimeException('CAPTURE_FAILURE');
$bad=$base;$bad['responses'][1]['status']=900;
try {HttpFactorEvidence::fromCapture($bad);throw new RuntimeException('EXPECTED_REJECTION');}catch(InvalidArgumentException $e){}
$bad=$base;unset($bad['responses'][1]['ttfb_ms']);
if(HttpFactorEvidence::fromCapture($bad)['factors']['C04']['status']!=='NOT_MEASURED')throw new RuntimeException('MISSING_TIMING_FAILURE');
echo "HTTP_FACTOR_EVIDENCE_V314 PASS\n";
