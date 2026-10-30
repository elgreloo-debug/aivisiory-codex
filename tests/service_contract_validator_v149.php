<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Platform/ServiceContractValidator.php';
use AIVisiory\Platform\ServiceContractValidator;
$contracts=json_decode(file_get_contents(__DIR__.'/../config/service_execution_contracts_v42.json'),true,512,JSON_THROW_ON_ERROR);
$services=json_decode(file_get_contents(__DIR__.'/../config/services.json'),true,512,JSON_THROW_ON_ERROR);
assert(count($contracts)===35 && count($services)===35);
$ids=array_column($services,'id');$checks=0;
foreach($contracts as $contract){
 $id=$contract['id'];if(!in_array($id,$ids,true))throw new RuntimeException('Orphan '.$id);
 $response=$contract['response'];$fixture=[];
 foreach(array_merge($response['common_required'],$response['required']) as $field)$fixture[$field]='test';
 $fixture['service_id']=$id;$fixture['status']=$response['statuses'][0];$fixture['evidence_type']=$response['evidence_types'][0];$fixture['cost_usd']=0;$fixture['customer_charge_usd']=0;
 if(ServiceContractValidator::validate($contract,$fixture)!==[])throw new RuntimeException('Valid fixture rejected: '.$id);
 $wrong=$fixture;$wrong['service_id']='wrong';
 if(!in_array('SERVICE_ID_MISMATCH',ServiceContractValidator::validate($contract,$wrong),true))throw new RuntimeException('Cross-service leak: '.$id);
 $wrong=$fixture;$wrong['status']='FAKE_VERIFIED';
 if(!in_array('INVALID_STATUS',ServiceContractValidator::validate($contract,$wrong),true))throw new RuntimeException('Status bypass: '.$id);
 $wrong=$fixture;$wrong['cost_usd']=-1;
 if(!in_array('INVALID_AMOUNT:cost_usd',ServiceContractValidator::validate($contract,$wrong),true))throw new RuntimeException('Negative amount: '.$id);
 $wrong=$fixture;unset($wrong[$response['required'][0]]);
 if(!in_array('MISSING:'.$response['required'][0],ServiceContractValidator::validate($contract,$wrong),true))throw new RuntimeException('Missing output: '.$id);
 $checks+=5;
}
echo json_encode(['status'=>'PASS','contracts'=>count($contracts),'checks'=>$checks,'live_api_calls'=>0,'customer_charges'=>0],JSON_PRETTY_PRINT),PHP_EOL;
