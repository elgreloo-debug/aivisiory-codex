<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
require_once 'src/ServiceWorkbench/Store.php';
require_once 'tests/support/Signals33.php';
use AIVisiory\ServiceWorkbench\{Executor,ServiceInputProtocol};
function inspectPage(array $d):array{
 $input=ServiceInputProtocol::normalize('page_seo',$d);
 $r=Executor::run('page_seo',$input,7,'en',['url'=>$input['url']]);
 return array_column($r['checks'],null,'code');
}
$d=signals33()['signals_after'];
$d['page_capture']['secondary_keywords']=array_map(fn(int $i)=>str_repeat('ж',117).sprintf('%03d',$i),range(1,20));
$d['page_capture']['review_days']=3650;
$d['page_capture']['network']=array_fill(0,1000,['type'=>'css','bytes'=>1000,'status'=>200]);
$d['html']=str_replace('</body>','<p>'.$d['page_capture']['secondary_keywords'][19].'</p></body>',$d['html']);
$checks=inspectPage($d);
if($checks['B06']['evidence']['secondary_missing']!==implode(', ',range(1,19))
 ||$checks['C16']['evidence']['net_css_bytes']!==1000000||$checks['C20']['evidence']['net_requests']!==1000
 ||$checks['B11']['evidence']['review_interval_days']!==3650)throw new RuntimeException('limits');
echo "PASS 20 phrases of 120 characters, 3650 days, 1000 network entries and one-based missing positions\n";
foreach(['s-maxage=600'=>['NOT_MEASURED',null],'max-age=0'=>['OBSERVED',0],'private, max-age=-5'=>['NEEDS_REVIEW',null],
 'no-cache'=>['OBSERVED',null],'max-age=bad'=>['NEEDS_REVIEW',null],'Max-Age="120"'=>['OBSERVED',120]] as $policy=>[$state,$ttl]){
 $d['http_evidence']['headers']['cache-control']=$policy;
 $cache=inspectPage($d)['C13'];
 if($cache['status']!==$state||($cache['evidence']['cache_ttl_seconds']??null)!==$ttl)throw new RuntimeException($policy);
}
echo "PASS cache directives including no-cache, zero lifetime and shared cache scope\n";
foreach([301,403,404,429,503] as $status){
 $d['page_capture']['robots']['status']=$status;
 $g=inspectPage($d)['G01'];
 if($g['status']!=='NOT_MEASURED'||$g['evidence']['bot_unknown']!==4)throw new RuntimeException("robots $status");
}
echo "PASS no agent access inferred from a redirect, 403, 404, 429 or server failure\n";
