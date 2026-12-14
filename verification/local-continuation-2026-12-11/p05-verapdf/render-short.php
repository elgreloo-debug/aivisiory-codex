<?php
require 'src/ServiceWorkbench/Executor.php';
require 'src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,Pdf};
foreach (['en','ru','ua'] as $lang) foreach (['advice','observations','zero'] as $profile) {
    $data=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>$profile==='zero'?100:80]],
        'content_context'=>['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED']];
    if ($profile==='observations') $data['_source_context']=['sampled'=>true];
    $saved=['id'=>101,'created_at'=>'2026-01-03 00:00:00','result'=>Executor::run('decline_detection',$data,7,$lang)];
    file_put_contents("$argv[1]/$lang-$profile.pdf",Pdf::render($saved,$lang));
}
