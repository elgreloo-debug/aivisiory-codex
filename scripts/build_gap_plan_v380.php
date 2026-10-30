<?php
declare(strict_types=1);
/** Evidence-led remediation queue; conservative: no certification from static code. */
$root=dirname(__DIR__);
$matrix=json_decode((string)file_get_contents($root.'/verification/v379/readiness_matrix.json'),true,512,JSON_THROW_ON_ERROR);
$runtime=json_decode((string)file_get_contents($root.'/verification/v380/runtime_gates.json'),true,512,JSON_THROW_ON_ERROR);
$suite=json_decode((string)file_get_contents($root.'/verification/v380/test_suite.json'),true,512,JSON_THROW_ON_ERROR);
$blocking=[];$skipped=[];$failed=[];
foreach($suite['results'] as $test){
 if($test['exit']===0)continue;
 if(in_array($test['exit'],[2,77],true)&&preg_match('/SKIP|BLOCKED/i',$test['output'])){$skipped[]=$test['test'];continue;}
 $reason=preg_match('/DOMDocument|PHP_DOM|DOM_EXTENSION/i',$test['output'])?'MISSING_DOM':(str_contains($test['output'],'mb_strtolower')?'MISSING_MBSTRING':'INVESTIGATE');
 $failed[]=['test'=>$test['test'],'reason'=>$reason];
}
foreach($runtime['gates'] as $id=>$gate)if(!$gate['ready'])$blocking[]=['gate'=>$id,'missing'=>$gate['missing']];
$services=[];
foreach($matrix['services'] as $row){$state=$row['offline_state'];$services[]=['id'=>$row['id'],'state'=>$state,'priority'=>in_array($state,['NEEDS_CONNECTION_OR_IMPLEMENTATION','PREPARATION_ONLY'],true)?'P1':'P1_VERIFY','verified_end_to_end'=>false,'blockers'=>['NO_SERVICE_SPECIFIC_END_TO_END_PROOF']];}
$factors=[];
foreach($matrix['factors'] as $row)$factors[]=['id'=>$row['id'],'name'=>$row['name'],'priority'=>$row['measurement_sources']?'P1_VERIFY':'P1_IMPLEMENT','state'=>$row['implementation_state'],'verified_end_to_end'=>false];
$result=['version'=>'v380','summary'=>['factors'=>count($factors),'services'=>count($services),'tests_executed'=>$suite['summary']['total'],'tests_exit_zero'=>$suite['summary']['exit_zero'],'tests_nonzero'=>$suite['summary']['nonzero'],'explicit_nonzero_skips'=>count($skipped),'runtime_failures'=>count($failed)],'environment_blockers'=>$blocking,'failed_tests'=>$failed,'explicit_skips'=>$skipped,'services'=>$services,'factors'=>$factors,'policy'=>'Never equate registry entries, static mappings or exit-zero skip messages with completed implementation.'];
if(count($factors)!==349||count($services)!==35)throw new RuntimeException('REGISTRY_DRIFT');
file_put_contents($root.'/verification/v380/gap_plan.json',json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
echo json_encode($result['summary'],JSON_THROW_ON_ERROR)."\n";
