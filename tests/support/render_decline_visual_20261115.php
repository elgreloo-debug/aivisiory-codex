<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/ServiceWorkbench/Executor.php';require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,Pdf};
$root=__DIR__.'/../../verification/decline-pdf-visual-localized-2026-11-15';if(is_file($root.'/receipt.json'))throw new RuntimeException('SEALED_OUTPUT');
$d=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80],['date'=>'2026-01-03','value'=>64]],'content_context'=>['page_url'=>'https://example.com/articles/content-decline','metric'=>'clicks','unit'=>'count','timezone'=>'Europe/Kyiv','period'=>'day','complete'=>true,'source'=>'USER_DECLARED']];
foreach(['en','ru','uk'] as $lang){$path=$root.'/'.$lang.'.pdf';if(file_exists($path))throw new RuntimeException('NEW_OUTPUT_REQUIRED');$r=Executor::run('decline_detection',$d,7,$lang);file_put_contents($path,Pdf::render(['id'=>1,'created_at'=>'2026-11-15 00:00:00','result'=>$r],$lang));}
echo "Rendered synthetic visual samples EN/RU/UA;no DB or API\n";
