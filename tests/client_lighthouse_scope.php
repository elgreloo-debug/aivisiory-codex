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

require_once __DIR__.'/../src/Seo/FactorPresentation.php';
use AIVisiory\Seo\FactorPresentation;
use AIVisiory\Seo\LabFactorEvidence;

$observed=static function(array $r):array{
    $checks=array_filter($r['checks'],static fn($x)=>$x['source']==='USER_IMPORTED_DATA'&&$x['status']==='OBSERVED');
    return array_column($checks,null,'code');
};
$checks=$observed($baseline);
if(array_keys($checks)!==['C01','C03','C05','C06','C17','C21'])throw new LogicException('Incomplete lab factors');
foreach(['C01'=>['lcp_ms',5953.488],'C03'=>['cls',0],'C05'=>['fcp_ms',3357.188],'C17'=>['lcp_ms',5953.488],'C21'=>['tbt_ms',5934.7]] as $code=>[$name,$value]){
    $e=$checks[$code]['evidence'];
    if($e[$name]!==$value||$e['statistic']!=='single'||$e['device']!=='mobile'||$e['kind']!=='lab'
        ||$e['target_sha256']!==hash('sha256',$url)||$e['observed_at']!==$data['observed_at']
        ||array_key_exists('p75',$e)||isset($e['assessment']))throw new LogicException('Lab evidence '.$code);
    foreach(['ru','en','uk']as $lang){
        $view=FactorPresentation::check($checks[$code],$lang);
        $text=LabFactorEvidence::labels($lang);
        if($view['limitation']!==$text['limit']||!str_contains($view['recommendation'],$text[$code]))
            throw new LogicException('Missing lab localization '.$code);
    }
}
if(array_keys($observed($run($data)))!==['C06'])throw new LogicException('Bare score cannot supply a lab metric');
foreach([['mobile',[],['C06']],['desktop',['LCP'=>0],['C01','C06']],['mobile',['TBT'=>0],['C06','C21']],
    ['mobile',['CLS'=>0],['C03','C06']],['mobile',['FCP'=>0],['C05','C06']]] as [$device,$values,$expected]){
    $candidate=$data+['lighthouse'=>['url'=>$url,'device'=>$device,'version'=>'12.8.2','throttling'=>'simulate','metrics'=>$values]];
    if(array_keys($observed($run($candidate)))!==$expected)throw new LogicException('Missing metric became zero');
}
foreach(['desktop'=>0,'mobile'=>933.61] as $device=>$ms){
    $timed=$candidate;
    $timed['lighthouse']['device']=$device;
    $timed['lighthouse']['metrics']=['response_ms'=>$ms];
    $found=$observed($run($timed));
    if(array_keys($found)!==['C06','C22']||$found['C22']['evidence']['response_ms']!=$ms)
        throw new LogicException('Document response scope');
    foreach(['ru','uk','en'] as $lang){
        $view=FactorPresentation::check($found['C22'],$lang);
        if(!str_starts_with($view['recommendation'],LabFactorEvidence::labels($lang)['response'].' · '.$ms))
            throw new LogicException('Response label '.$lang);
    }
}
echo "PASS document response C22 with zero and separate from TTFB\n";
echo "PASS single-run C01 C03 C05 C17 C21, no inferred INP, TTFB or desktop field p75\n";
