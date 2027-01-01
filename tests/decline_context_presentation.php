<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,ReportLocale,View};
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';

$context=['page_url'=>'https://example.test/article?a=1&b=2','metric'=>'clicks','unit'=>'count',
          'timezone'=>'Europe/Kyiv','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
$data=['content_context'=>$context,'_source_context'=>['sampled'=>false]];
foreach([100,90,80,70,60] as $day=>$value)$data['history'][]=['date'=>'2026-01-0'.($day+1),'value'=>$value];
$report=Executor::run('decline_detection',$data,7,'en');
if(!isset($report['detail']['sustained_decline'])||$report['detail']['alerts']!==[]||
    $report['recommendations']!==[])throw new RuntimeException('Expected P05 without individual alerts');
$original=serialize($report);
foreach(['en'=>'Metric: Clicks','ru'=>'Метрика: Клики','uk'=>'Метрика: Кліки','ua'=>'Метрика: Кліки'] as $lang=>$metric){
    $lines=ReportLocale::patch($report,$lang)['decline_context_lines']??[];
    if(count($lines)!==6||$lines[1]!==$metric||!str_ends_with($lines[3],'Europe/Kyiv'))
        throw new RuntimeException('Missing context for '.$lang);
    $html=View::render(['id'=>1,'created_at'=>'2026-01-06 00:00:00','result'=>$report],$lang);
    foreach($lines as $line){
        $expected='<p>'.htmlspecialchars($line,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>';
        if(substr_count($html,$expected)!==1)throw new RuntimeException('Saved and live context differ for '.$lang);
    }
}
if(serialize($report)!==$original)throw new RuntimeException('Presentation modified the saved report');
foreach([['service'=>'decline_detection','detail'=>[]],
         ['service'=>'decline_detection','detail'=>['content_context'=>[]]],
         ['service'=>'growth_opportunities','detail'=>['content_context'=>$context]]] as $other){
    if(isset(ReportLocale::patch($other,'en')['decline_context_lines']))throw new RuntimeException('Spurious content context');
}
echo "PASS P05 with no individual alerts, all six localized lines match saved HTML, generic mode unaffected\n";
