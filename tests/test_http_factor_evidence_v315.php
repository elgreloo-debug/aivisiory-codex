<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/HttpFactorEvidence.php';
use AIVisiory\Seo\HttpFactorEvidence;
function verify(bool $value,string $reason):void {if(!$value)throw new RuntimeException($reason);}
$base=['source'=>'HTTP_CAPTURE','responses'=>[['url'=>'https://EXAMPLE.org/','status'=>200,'headers'=>['X-Robots-Tag'=>['googlebot: noindex','nosnippet']]]]];
$r=HttpFactorEvidence::fromCapture($base)['factors'];
verify($r['A04']['status']==='NEEDS_REVIEW','ROBOTS_NOT_FLAGGED');
verify(count($r['A04']['evidence']['potential_restrictions'])===2,'ROBOTS_NOT_PARSED');
$base['responses'][0]['status']=302;
$r=HttpFactorEvidence::fromCapture($base)['factors'];
verify($r['A01']['status']==='NEEDS_REVIEW','TERMINAL_REDIRECT_SUCCESS');
verify($r['A08']['evidence']['incomplete_redirect']===true,'BROKEN_REDIRECT_MISSED');
$base['responses']=[['url'=>'https://EXAMPLE.org','status'=>301,'headers'=>['Location'=>'/']],['url'=>'https://example.org/','status'=>200,'headers'=>[]]];
$r=HttpFactorEvidence::fromCapture($base)['factors'];
verify($r['A09']['status']==='NEEDS_REVIEW','NORMALIZED_LOOP_MISSED');
$base['responses'][0]['status']=500;
$r=HttpFactorEvidence::fromCapture($base)['factors'];
verify($r['A26']['status']==='NEEDS_REVIEW','INTERMEDIATE_ERROR_MISSED');
echo "HTTP_FACTOR_EVIDENCE_V315 PASS\n";
