<?php
declare(strict_types=1);
require_once __DIR__.'/backlink_chain.php';
use AIVisiory\ServiceWorkbench\{Executor,ReportBudget};

function verifyBacklinkSchema(array $object,array $schema):void{
    foreach($schema['required']??[] as $key)verifyLink(array_key_exists($key,$object),"missing $key");
    if(($schema['additionalProperties']??true)===false)verifyLink(!array_diff_key($object,$schema['properties']),'unexpected key');
    foreach($schema['properties']??[] as $key=>$field){
        if(!array_key_exists($key,$object))continue;
        $value=$object[$key];
        if(isset($field['const']))verifyLink($field['const']===$value,"constant $key");
        if(isset($field['enum']))verifyLink(in_array($value,$field['enum'],true),"enum $key");
        if(isset($field['type'])){
            $type=is_array($value)?(array_is_list($value)?'array':'object'):strtolower(gettype($value));
            verifyLink(in_array($type,(array)$field['type'],true),"type $key");
        }
        if(isset($field['x-maxUtf8Bytes'])&&is_string($value))verifyLink(strlen($value)<=$field['x-maxUtf8Bytes'],"bytes $key");
        if(isset($field['properties'])&&is_array($value))verifyBacklinkSchema($value,$field);
        if(isset($field['maxItems']))verifyLink(count($value)<=$field['maxItems'],"count $key");
        if(isset($field['items']))foreach($value as $row)if(is_array($row))verifyBacklinkSchema($row,$field['items']);
    }
}
$config=json_decode(file_get_contents(__DIR__.'/../config/service_io_contracts_v511.json'),true,512,JSON_THROW_ON_ERROR);
$c=array_column($config,null,'service_id')['backlinks'];
verifyLink($c['runtime_executor_version']===Executor::version('backlinks'),'version');
$schema=$c['workspace_data_schema'];
verifyLink($schema['properties']['rows']['maxItems']===1000&&$schema['properties']['publications']['properties']['pages']['maxItems']===100,'row limits');
$cases=linkCases()+historyCases()+qualityCases()+patternCases()+publicationCases()+chainCases();
$cases['emptyInput']=[[]];
$cases['emptyRows']=[['rows'=>[]]+linkChain(0)];
unset($cases['emptyRows'][0]['publications'],$cases['emptyRows'][0]['link_history']);
foreach($cases as $name=>[$data]){
    foreach(['USER_SUPPLIED_DATA','USER_IMPORTED'] as $origin){
        if($origin==='USER_IMPORTED')$data['_input_origin']=$origin;
        if($name!=='emptyInput')verifyBacklinkSchema($data,$schema);
        $report=Executor::run('backlinks',$data,7);
        verifyBacklinkSchema($report,$c['service_result_envelope_schema']);
        verifyBacklinkSchema($report['detail'],$c['service_specific_detail_output_schema']['oneOf'][$name==='emptyInput'?0:1]);
        $expected=match($name){'emptyInput'=>'NEEDS_CONNECTION','emptyRows'=>'NEEDS_DATA',default=>'PARTIAL'};
        verifyLink($report['status']===$expected&&$report['source']===$origin&&$report['billing']['billable']===false,"$name provenance");
        verifyLink($c['bounded_processing']['saved_report_bytes']===ReportBudget::limit('backlinks',$report),'report budget');
        if($expected!=='PARTIAL')verifyLink(!$report['checks']&&!array_filter($report['metrics'],fn($x)=>$x!==null),'invented measurement');
    }
}
echo "PASS Backlinks contract ".count($cases)." inputs x 2 origins, envelope, states, billing, storage and nested fields\n";
