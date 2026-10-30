<?php
declare(strict_types=1);
require_once __DIR__.'/../src/LocalAnalysis/WorkspaceView.php';
use AIVisiory\LocalAnalysis\WorkspaceView;
set_error_handler(static function(int $severity,string $message):never {throw new ErrorException($message,0,$severity);});
$t=['empty'=>'Empty','report_prefix'=>'Report','date'=>'Date','version'=>'Version','limit'=>'Limited','summary'=>'Summary','issues'=>'Issues','actions'=>'Actions','clear'=>'Clear','priority'=>'Priority','evidence'=>'Evidence','metrics'=>'Metrics','yes'=>'Yes','no'=>'No'];
$base=['id'=>1,'url'=>'https://example.test','created_at'=>'2026-10-26','analyzer_version'=>'local','result'=>[]];
$cases=[[],['summary'=>null,'recommendations'=>null,'metrics'=>null],['summary'=>[],'recommendations'=>[['priority'=>'P1','action_code'=>'<script>x</script>','evidence'=>null],null],'metrics'=>[]]];
foreach($cases as $result){$html=WorkspaceView::report(array_replace($base,['result'=>$result]),$t,[],[],'ru');if(!str_contains($html,'Рекомендуемые следующие действия'))throw new RuntimeException('Missing action overview');if(str_contains($html,'<script>'))throw new RuntimeException('HTML injection');}
$old=['result'=>['summary'=>['findings'=>1],'recommendations'=>[['priority'=>'P1','action_code'=>'title','evidence'=>['title'=>'missing']]],'metrics'=>['title'=>'']]];
$html=WorkspaceView::report(array_replace($base,$old),$t,['title'=>'Fix title'],[],'en');
if(!str_contains($html,'Fix title')||!str_contains($html,'Evidence'))throw new RuntimeException('Valid saved report changed');
restore_error_handler();
echo "PASS workspace report resilience v306\n";
