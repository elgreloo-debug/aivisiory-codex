<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Audit/DiagnosticReport.php';
use AIVisiory\Audit\HttpEvidence as H;
use AIVisiory\Audit\DiagnosticReport as D;
$n=0;$check=static function(bool $ok,string $s)use(&$n):void{if(!$ok)throw new RuntimeException($s);$n++;};
$base=['status'=>200,'observed_at'=>'2026-10-23T12:00:00Z','headers'=>[]];
foreach([
 ['x-robots-tag'=>['otherbot: noindex','noindex']],
 ['X-Robots-Tag'=>['googlebot: noindex']],
 ['x-robots-tag'=>['max-snippet: 20, noindex']],
] as $headers){$h=H::normalize(array_replace($base,['headers'=>$headers]));$r=H::checks($h,[]);$check($r[1]['status']==='ISSUE','restrictive global/Googlebot header');}
$r=H::checks(H::normalize(array_replace($base,['headers'=>['X-Robots-Tag'=>'otherbot: noindex']])),[]);$check($r[1]['status']==='NOT_MEASURED'&&$r[1]['evidence']['google_or_global_noindex']===null,'other crawler does not impose Google directive');
$r=H::checks(H::normalize(array_replace($base,['status'=>301,'headers'=>['Location'=>'https://example.org/next']])),[]);$check($r[0]['status']==='REVIEW'&&$r[3]['status']==='REVIEW','redirect not automatically an SEO failure');
foreach([
 ['status'=>200.0],['status'=>600],['observed_at'=>'2026-02-30T12:00:00Z'],['observed_at'=>'yesterday'],['project_id'=>8],
 ['headers'=>['Authorization'=>'secret']],['headers'=>['Cookie'=>'private']],['headers'=>['X-Robots-Tag'=>"noindex\r\nOther: value"]],
 ['ttfb_ms'=>-1],['ttfb_ms'=>INF],['ttfb_ms'=>'12'],['ttfb_ms'=>200,'response_ms'=>100]
] as $patch){try{H::normalize(array_replace($base,$patch));throw new RuntimeException('Invalid accepted');}catch(InvalidArgumentException $e){$check(true,'invalid capture rejected');}}
$html='<html lang="en"><head><title>Page</title><meta name="description" content="Text"><meta name="viewport" content="width=device-width"></head><body><h1>Page</h1></body></html>';
foreach([404,500] as $status){$r=D::build($html,'https://example.org',2,'ru',array_replace($base,['status'=>$status,'headers'=>['X-Robots-Tag'=>'noindex'],'ttfb_ms'=>123,'response_ms'=>234]));
 $check(count($r['checks'])===43,'HTTP checks included only with supplied capture');
 $check($r['http_metric_provenance']['ttfb_ms']['unit']==='milliseconds','timing units explicit');
 $check($r['http_metric_provenance']['status']['reliability']==='USER_SUPPLIED_NOT_INDEPENDENTLY_VERIFIED','capture never represented as live');
 $rec=array_values(array_filter($r['recommendations'],static fn($x)=>$x['evidence']['rule']==='HTTP_STATUS'))[0];
 $check($rec['data_source']==='USER_SUPPLIED_HTTP_CAPTURE'&&$rec['evidence']['observed_at']===$base['observed_at'],'source date preserved');
 $check($r['recommendations'][0]['priority']==='P0','header index restrictions priority');
}
$before=D::build($html,'https://example.org',2);$after=D::build($html,'https://example.org',2,'en',array_replace($base,['status'=>404]));$diff=D::compare($before,$after);
$check(in_array('HTTP_STATUS',$diff['newly_measured'],true)&&!in_array('HTTP_STATUS',$diff['new_issues'],true),'new source not called newly introduced defect');
$diff=D::compare($after,$before);$check(in_array('HTTP_STATUS',$diff['not_measured_now'],true)&&!in_array('HTTP_STATUS',$diff['resolved_issues'],true),'removed evidence not called a fix');
echo "PASS $n HTTP evidence assertions: scoped headers, 404/500, redirect review, source, dates, units, no secrets and invalid captures\n";
