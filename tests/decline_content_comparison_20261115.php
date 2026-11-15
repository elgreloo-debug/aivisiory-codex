<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/ReportComparison.php';
use AIVisiory\ServiceWorkbench\{Executor as E,ReportComparison as C};
$n=0;function cmpc(bool $b):void{global $n;if(!$b)throw new RuntimeException('comparison '.$n);$n++;}
$d=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>50]],'content_context'=>['page_url'=>'https://example.com/a','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED']];
foreach(['en','ru','uk','ua'] as $lang){$a=E::run('decline_detection',$d,7,$lang);$same=C::compare($a,$a);cmpc(!in_array('content_context',$same['mismatched_fields'],true));
 foreach(['page_url'=>'https://example.com/b','metric'=>'impressions','timezone'=>'Europe/Kyiv'] as $key=>$v){$next=$d;$next['content_context'][$key]=$v;$b=E::run('decline_detection',$next,7,$lang);$r=C::compare($a,$b);cmpc($r['status']==='INCOMPARABLE');cmpc(in_array('content_context',$r['mismatched_fields'],true));cmpc($r['changes']===[]);}
 $b=$a;$b['detail']['content_context']=array_reverse($b['detail']['content_context'],true);cmpc(C::compare($a,$b)===$same);
 foreach([null,['metric'=>'clicks']] as $bad){$b=$a;$b['detail']['content_context']=$bad;$r=C::compare($a,$b);cmpc($r['status']==='INCOMPARABLE'&&$r['reason']==='INVALID_SOURCE_CONTEXT');}
}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Different content,metric,timezone incomparable;missing/malformed context fail closed;JSON key order immaterial']).PHP_EOL;
