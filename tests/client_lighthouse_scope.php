<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,SavedMetricComparison};
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/ReportLocale.php';
require_once __DIR__.'/../src/ServiceWorkbench/SavedMetricComparison.php';

$url='https://example.org/tea';
$data=['kind'=>'lab','observed_at'=>'2025-01-02T00:00:00Z','lighthouse_performance'=>0.34,
 'lighthouse'=>['url'=>$url,'device'=>'mobile','throttling'=>'simulate','version'=>'12.8.2',
 'metrics'=>['LCP'=>5953.488,'FCP'=>3357.188,'TBT'=>5934.7,'CLS'=>0]]];
$run=static fn(array $d)=>Executor::run('pagespeed',$d,1,'ru',['url'=>$url]);
$baseline=$run($data);
$lab=$baseline['detail']['pagespeed_lab'];
if($baseline['url']!==$url||$baseline['scope']!=='SELECTED_SUPPLIED_PAGE'||$lab['lab_metrics']['cls']!==0
 ||$lab['lcp']['mobile_lab_ms']!==5953.488||$lab['lcp']['mobile_field_p75_ms']!==null
 ||!str_contains($lab['summary'],'телефон')||array_keys($baseline['metrics'])!==['lighthouse_performance'])
 throw new RuntimeException('Invalid lab scope');
foreach(['en'=>'Imported lab run','uk'=>'Імпортований лабораторний вимір','ru'=>'Импортированный лабораторный замер'] as $lang=>$label){
 $view=AIVisiory\ServiceWorkbench\ReportLocale::result($baseline,$lang);
 if(!str_contains($view['detail']['pagespeed_lab']['summary'],$label)||$view['metrics']!==$baseline['metrics'])
  throw new RuntimeException('Incorrect report language');
}
foreach([['url'=>$url.'2'],['device'=>'unknown'],['metrics'=>['CLS'=>-1]],['metrics'=>['INP'=>100]],['throttling'=>'custom'],['token'=>'private']] as $patch){
 $bad=$data;$bad['lighthouse']=$patch+$data['lighthouse'];
 try{$run($bad);throw new RuntimeException('Invalid input accepted');}catch(InvalidArgumentException){}
}
$next=$data;$next['lighthouse_performance']=0.55;$next['observed_at']='2025-01-03T00:00:00Z';
foreach([[],['device'=>'desktop'],['version'=>'13.0.0'],['throttling'=>'provided']] as $patch){
 $next['lighthouse']=$patch+$data['lighthouse'];
 $comparison=SavedMetricComparison::compare($baseline,$run($next));
 if($comparison['status']!==($patch?'INCOMPARABLE':'COMPARABLE'))throw new RuntimeException('Wrong comparison '.($comparison['reason']??''));
}
unset($data['lighthouse']);
if($run($data)['url']!==null)throw new RuntimeException('Unbound score assigned to page');
echo "PASS URL, device, version, throttling, zero CLS, separate lab measurements and legacy input\n";
