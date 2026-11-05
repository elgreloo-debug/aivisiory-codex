<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/ServiceWorkbench/ReportComparison.php';
use AIVisiory\ServiceWorkbench\ReportComparison as C;
$base=['project_id'=>7,'service'=>'metadata','scope'=>'SELECTED_SUPPLIED_PAGE','source'=>'USER_SUPPLIED_HTML','version'=>'audit','url'=>'https://example.org/','metrics'=>['x'=>1],'metric_provenance'=>['x'=>['value'=>1,'unit'=>'count','source'=>'USER_SUPPLIED_HTML','currency'=>null,'reliability'=>'USER_SUPPLIED_NOT_INDEPENDENTLY_VERIFIED','sample_scope'=>['alpha'=>['a'],'beta'=>['b']],'period'=>['kind'=>'SUPPLIED_DATE_RANGE','start'=>'2026-11-01','end'=>'2026-11-07']]]];
$results=[];
$a=$base;$b=$base;$a['metric_provenance']['x']['value']=999;$b['metric_provenance']['x']['value']=999;$b['metrics']['x']=2;$r=C::compare($a,$b);$results['provenance_value_disagrees']=['confirmed'=>$r['status']==='COMPARABLE','observed'=>$r['status'],'metric_values'=>[1,2],'declared_provenance_values'=>[999,999]];
$a=$base;$b=$base;unset($a['metric_provenance']['x']['unit'],$a['metric_provenance']['x']['source'],$b['metric_provenance']['x']['unit'],$b['metric_provenance']['x']['source']);$warnings=[];set_error_handler(static function($level,$message)use(&$warnings){$warnings[]=$message;return true;});try{$r=C::compare($a,$b);}finally{restore_error_handler();}$results['missing_unit_and_source']=['confirmed'=>$r['status']==='COMPARABLE','observed'=>$r['status'],'warnings'=>$warnings];
$a=$base;$b=$base;$b['metric_provenance']['x']['sample_scope']=['beta'=>['b'],'alpha'=>['a']];$r=C::compare($a,$b);$results['json_object_key_order']=['confirmed'=>$r['status']==='INCOMPARABLE','observed'=>$r['status'],'not_measured'=>$r['not_measured']];
echo json_encode($results,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
