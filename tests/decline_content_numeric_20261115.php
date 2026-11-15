<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\Executor as E;
$n=0;$c=['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
foreach(['en','ru','uk','ua'] as $lang){foreach([9007199254740992,9007199254740992.0,1e20] as $value){try{E::run('decline_detection',['history'=>[['date'=>'2026-01-01','value'=>$value],['date'=>'2026-01-02','value'=>0]],'content_context'=>$c],7,$lang);throw new LogicException('unsafe count accepted');}catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_NUMERIC_METRIC')throw $e;$n++;}}
$r=E::run('decline_detection',['history'=>[['date'=>'2026-01-01','value'=>9007199254740991],['date'=>'2026-01-02','value'=>0]],'content_context'=>$c],7,$lang);if($r['metrics']['alerts']!==1)throw new RuntimeException('safe maximum rejected');$n++;
}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Content count safe-integer maximum includes float/exponent forms;legacy descriptive floats unchanged']).PHP_EOL;
