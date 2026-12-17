<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageReportPipeline.php';
require_once __DIR__.'/../src/Seo/PageReportIntegrity.php';
use AIVisiory\Seo\{PageReportPipeline,PageReportIntegrity};

$url='https://example.invalid/a';
$html='<html lang="en"><body><h1>Test</h1></body></html>';
$analyze=static fn(int $code,?array $hops)=>PageReportPipeline::analyze(
 $html,$url,$code,$hops===null?null:['source'=>'HTTP_CAPTURE','requested_url'=>$url,'responses'=>$hops]
);
$reject=static function(callable $run,string $reason):void {
 try{$run();}catch(InvalidArgumentException|DomainException $e){
  if($e->getMessage()===$reason)return;
  throw $e;
 }
 throw new RuntimeException('Expected rejection '.$reason);
};
foreach([100,199,200,204,299,300,301,304,404,500,599] as $code){
 $report=$analyze($code,[['url'=>$url,'status'=>$code]]);
 PageReportIntegrity::validate($report);
 $item=$report['canonical_factor_report']['factors']['A01'];
 $ok=in_array($code,[200,204,299],true);
 if($item['status']!==($ok?'OBSERVED':'NEEDS_REVIEW')||$item['evidence']['final_status']!==$code
    ||$item['evidence']['terminal_success']!==$ok)throw new RuntimeException('A01 '.$code);
}
$plain=$analyze(200,null);
PageReportIntegrity::validate($plain);
if($plain['canonical_factor_report']['factors']['A01']['status']!=='NOT_MEASURED')throw new RuntimeException('Invented A01');
$plain['canonical_factor_report']['factors']['A01']=$item;
$reject(fn()=>PageReportIntegrity::validate($plain),'UNSUPPORTED_A01_MEASUREMENT');
$redirect=$analyze(200,[['url'=>$url,'status'=>302,'headers'=>['Location'=>'/b']],
                        ['url'=>'https://example.invalid/b','status'=>200]]);
PageReportIntegrity::validate($redirect);
if($redirect['canonical_factor_report']['factors']['A01']['evidence']['response_count']!==2)throw new RuntimeException('Redirect');
foreach([['response_count',0],['response_count',21],['response_count','2'],['final_status',404],['terminal_success',false]] as [$field,$value]){
 $bad=$redirect;
 $bad['canonical_factor_report']['factors']['A01']['evidence'][$field]=$value;
 $reject(fn()=>PageReportIntegrity::validate($bad),'INCONSISTENT_A01_MEASUREMENT');
}
$bad=$redirect;
unset($bad['canonical_factor_report']);
$reject(fn()=>PageReportIntegrity::validate($bad),'INCONSISTENT_HTTP_EVIDENCE');
$reject(fn()=>$analyze(200,[]),'INVALID_RESPONSE_CHAIN');
$reject(fn()=>$analyze(200,[['url'=>$url,'status'=>404]]),'HTTP_CAPTURE_STATUS_MISMATCH');
$reject(fn()=>$analyze(200,[['url'=>$url.'x','status'=>200]]),'HTTP_CAPTURE_REQUEST_MISMATCH');
foreach([99,600] as $invalid)$reject(fn()=>$analyze($invalid,[['url'=>$url,'status'=>$invalid]]),'INVALID_HTTP_STATUS');
foreach(['source'=>'HTML_ONLY','status'=>'NOT_MEASURED','factor_id'=>'B01'] as $field=>$value){
 $bad=$redirect;
 $bad['canonical_factor_report']['factors']['A01'][$field]=$value;
 $reject(fn()=>PageReportIntegrity::validate($bad),$field==='factor_id'?'INCONSISTENT_HTTP_EVIDENCE':'INCONSISTENT_A01_MEASUREMENT');
}
$bad=$redirect;
$bad['checks'][array_search('http_status',array_column($bad['checks'],'id'),true)]['evidence']='HTTP 404';
$reject(fn()=>PageReportIntegrity::validate($bad),'INCONSISTENT_HTTP_EVIDENCE');
PageReportIntegrity::validate(\AIVisiory\Seo\PageAnalyzer::analyze($html,$url));
require_once __DIR__.'/../src/Seo/A01Presentation.php';
$dated=static fn($at)=>PageReportPipeline::analyze($html,$url,200,[
 'source'=>'HTTP_CAPTURE','observed_at'=>$at,'responses'=>[['url'=>$url,'status'=>200]]
]);
foreach(['2025-02-29T02:00:00Z','2024-01-01','2999-01-01T00:00:00Z',null,0] as $invalid){
 $reject(fn()=>$dated($invalid),'INVALID_CAPTURE_TIME');
}
$observed=$dated('2024-02-29T12:00:00Z');
$observed['checked_at']='2024-02-28T12:00:00+00:00';
$reject(fn()=>PageReportIntegrity::validate($observed),'INVALID_CAPTURE_TIME');
$undated=\AIVisiory\Seo\A01Presentation::read($redirect,true,'en');
if(!in_array('Unknown capture time',$undated['lines'],true))throw new RuntimeException('INVENTED_OBSERVATION_TIME');
$unbound=$analyze(200,null);
$unbound['data_provenance']['http_observed_at']='2024-02-29T12:00:00Z';
$reject(fn()=>PageReportIntegrity::validate($unbound),'INVALID_CAPTURE_TIME');
echo "PASS A01 page reports, redirect, missing capture, boundaries and inconsistent evidence\n";
