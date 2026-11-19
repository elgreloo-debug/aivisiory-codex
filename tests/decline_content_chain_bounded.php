<?php
declare(strict_types=1);
/** Bounded, dependency-free P05 presentation chain. PDF text extraction is not certified here. */
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
$context=['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'Europe/Kyiv','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
$input=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>50]],'content_context'=>$context];
$checks=0;
foreach(['en','ru','uk','ua'] as $lang) {
    $result=Executor::run('decline_detection',$input,7,$lang);
    if(($result['detail']['alerts'][0]['content_context']??null)!==$context)throw new RuntimeException('Missing alert context '.$lang);
    $checks++;
    if(!str_contains($result['recommendations'][0]['problem']??'',$context['page_url']))throw new RuntimeException('Missing recommendation URL '.$lang);
    $checks++;
    if(($result['recommendations'][0]['evidence']['observations']['content_context']??null)!==$context)throw new RuntimeException('Missing recommendation evidence '.$lang);
    $checks++;
    $saved=['id'=>1,'created_at'=>'2026-11-19 00:00:00','result'=>$result];
    $html=View::render($saved,$lang);
    if(!str_contains($html,$context['page_url'])||!str_contains($html,$context['timezone']))throw new RuntimeException('Missing HTML context '.$lang);
    $checks++;
    $pdf=Pdf::render($saved,$lang);
    if(!str_starts_with($pdf,'%PDF-')||strlen($pdf)<=1000)throw new RuntimeException('Invalid PDF envelope '.$lang);
    $checks++;
    $repeated=Executor::run('decline_detection',$input,7,$lang);
    if($repeated['detail']!==$result['detail'])throw new RuntimeException('Non-deterministic observations '.$lang);
    $checks++;
}
echo "decline_content_chain_bounded: $checks/24 PASS; PDF semantic text and database persistence NOT_TESTED\n";
