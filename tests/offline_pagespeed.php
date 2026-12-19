<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/OfflinePageSpeed.php';
use AIVisiory\Google\OfflinePageSpeed as PSI;

$url='https://shop.test/p';
$lab=['configSettings'=>['formFactor'=>'desktop'],'requestedUrl'=>$url,'finalUrl'=>$url,
    'fetchTime'=>'2026-01-01T12:00:00.123Z','categories'=>['performance'=>['score'=>0]],
    'audits'=>['largest-contentful-paint'=>['numericUnit'=>'millisecond','numericValue'=>2100]]];
$encode=static fn(array $lab)=>json_encode(['lighthouseResult'=>$lab],JSON_THROW_ON_ERROR);
$report=PSI::read(200,$encode($lab),$url,'desktop');
if(!$report['available']||$report['score_percent']!==0.0||$report['band']!=='poor'||
   $report['lcp']['desktop_lab_ms']!==2100||$report['lcp']['desktop_field_p75_ms']!==null||
   $report['workbench']['observed_at']!=='2026-01-01T12:00:00Z'||$report['target_sha256']!==hash('sha256',$url))
    throw new RuntimeException('Lab scope');
foreach([429,503,206,403] as $http){
    $r=PSI::read($http,$encode($lab),$url,'desktop');
    if($r['available']||$r['score_percent']!==null||isset($r['workbench']))throw new RuntimeException("HTTP $http");
}
foreach([
    ['requestedUrl'=>$url.'2'],['finalUrl'=>$url.'?v=2'],['runtimeError'=>['code'=>'FAILED']],
    ['configSettings'=>['formFactor'=>'mobile']],['fetchTime'=>'2026-02-29T00:00:00Z'],
    ['categories'=>['performance'=>['score'=>null]]],['categories'=>['performance'=>['score'=>1.2]]],
    ['categories'=>['performance'=>['score'=>'0.9']]],
    ['audits'=>['largest-contentful-paint'=>['numericValue'=>7,'numericUnit'=>'second']]],
    ['audits'=>['largest-contentful-paint'=>['numericValue'=>-1,'numericUnit'=>'millisecond']]],
] as $bad){
    try{PSI::read(200,$encode($bad+$lab),$url,'desktop');throw new RuntimeException('Accepted invalid input');}
    catch(InvalidArgumentException|UnexpectedValueException $e){}
}
if(PSI::blockingMs([])!==null||PSI::blockingMs([50,40])!==0||PSI::blockingMs([50.5,100])!==50.5)
    throw new RuntimeException('Window blocking');
try{PSI::lcp('desktop','lab','p75',7);throw new RuntimeException('Mixed lab/field');}
catch(InvalidArgumentException $e){}
echo "PASS PageSpeed scope, HTTP errors, invalid measurements, zero, blocking and field separation\n";
