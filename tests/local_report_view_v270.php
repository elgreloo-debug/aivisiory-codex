<?php
declare(strict_types=1);
require_once __DIR__.'/../src/LocalAnalysis/WorkspaceView.php';require_once __DIR__.'/../src/Services/LocalPageBundle.php';
use AIVisiory\LocalAnalysis\WorkspaceView as View;use AIVisiory\LocalAnalysis\WorkspaceText as Text;use AIVisiory\Services\LocalPageBundle;
if(!class_exists('DOMDocument')){echo "SKIP: DOM required\n";exit(77);}
$result=LocalPageBundle::run(['url'=>'https://example.org/','html'=>'<html><head><title>&lt;img src=x onerror=alert(1)&gt;</title></head><body><h1>Hello</h1></body></html>']);
$report=['id'=>7,'url'=>'https://example.org/?x="<script>','created_at'=>'2026-10-23 12:00:00','analyzer_version'=>'test','result'=>$result];
$keys=array_keys(Text::get('en'));
foreach(['en','ru','uk'] as $locale){
 $t=Text::get($locale);if(array_keys($t)!==$keys)throw new RuntimeException('Missing translations');
 $html=View::report($report,$t,Text::actions($locale),Text::metrics($locale));
 if(str_contains($html,'<img')||str_contains($html,'<script>')||!str_contains($html,'&lt;img'))throw new RuntimeException('Unsafe report text');
 if(!str_contains($html,$t['actions'])||!str_contains($html,$t['metrics'])||!str_contains($html,$t['limit']))throw new RuntimeException('Results and recommendations must stay together');
 $pages=View::pagination(['page'=>50000,'pages'=>100000,'total'=>2000000],'reports',$t);
 if(substr_count($pages,'data-page=')>6||!str_contains($pages,$t['more']))throw new RuntimeException('Unbounded or missing pagination');
 $rows=View::rows([['id'=>1,'url'=>'"<img src=x>']],'urls',$t,1,$locale);if(str_contains($rows,'<img'))throw new RuntimeException('Unsafe URL selector');
}
echo "PASS local report view: result/action co-location, provenance labels, XSS and bounded numeric pagination\n";
