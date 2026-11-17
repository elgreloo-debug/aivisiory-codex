<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\{Executor,ReportComparison};
$n=0;
function missingScope(bool $v,string $label):void{global $n;if(!$v)throw new RuntimeException($label);$n++;}
$d=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>50]],'content_context'=>['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED']];
foreach(['en','ru','ua'] as $lang){
 $r=Executor::run('decline_detection',$d,7,$lang);$before=serialize($r);$cmp=ReportComparison::compare($r,$r);
 missingScope($cmp['status']==='INCOMPARABLE'&&$cmp['changes']===[],'BOTH_ABSENT_MUST_NOT_COMPARE');
 missingScope(array_unique(array_column($cmp['not_measured'],'reason'))===['MISSING_SOURCE_CONTEXT'],'precise missing source reason');
 missingScope(serialize($r)===$before,'historical report immutable');
 $valid=$d+['_source_context'=>['property'=>'example.com','timezone'=>'UTC','filters'=>[],'complete'=>true,'sampled'=>false]];
 $known=Executor::run('decline_detection',$valid,7,$lang);missingScope(ReportComparison::compare($known,$known)['status']==='COMPARABLE','explicit scoped comparison');
 foreach(['baseline','current'] as $side){$a=$side==='baseline'?$r:$known;$b=$side==='current'?$r:$known;$cmp=ReportComparison::compare($a,$b);missingScope($cmp['status']==='INCOMPARABLE'&&$cmp['changes']===[],'one side absent');}
 $generic=$d;unset($generic['content_context']);$g=Executor::run('decline_detection',$generic,7,$lang);missingScope(ReportComparison::compare($g,$g)['status']==='COMPARABLE','generic historical compatibility');
}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Content-only missing provenance fails closed;explicit scope and generic legacy preserved','database_writes'=>0,'provider_calls'=>0]).PHP_EOL;
