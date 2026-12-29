<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$gateway=new OfflineServiceGateway(__DIR__.'/../config/services.json');
$states=$gateway->readiness();
if(count($states)!==35)throw new RuntimeException('READINESS_COUNT');
$counts=array_count_values(array_column($states,'state'));
if(($counts['LOCAL_EVIDENCE_PROCESSOR']??0)!==3 || ($counts['BOUND_FIXTURE_ONLY']??0)!==4 || ($counts['NEEDS_CONNECTION_OR_IMPLEMENTATION']??0)!==1 || ($counts['LOCAL_PROCESSOR']??0)!==22)throw new RuntimeException('READINESS_CLASSIFICATION:'.json_encode($counts));
foreach($states as $id=>$row){
 if($row['billable']!==false||$row['live_verified']!==false)throw new RuntimeException('FALSE_READY:'.$id);
}
$source=file_get_contents(__DIR__.'/../public/api/local_analyze.php');
if(!str_contains($source,'$gateway->executeVerified($service,$input)')||str_contains($source,'$gateway->executeLocal($service,$input)'))throw new RuntimeException('API_UNSAFE_GATEWAY');
echo 'PASS readiness boundary v331 '.json_encode($counts).PHP_EOL;
$inputs=json_decode(file_get_contents(__DIR__.'/fixtures/service_inputs_v276.json'),true,32,JSON_THROW_ON_ERROR)['inputs'];
if(($counts['USER_IMPORT_ONLY']??0)!==3)throw new RuntimeException('IMPORT_COUNT');
foreach(['gsc','gsc_queries','ga4'] as $service){
 if($states[$service]['state']!=='USER_IMPORT_ONLY')throw new RuntimeException('IMPORT_STATE');
 $data=$inputs[$service];
 $result=$gateway->executeVerified($service,$data);
 $metrics=$result['metrics'];
 if($service==='ga4'){
  if($metrics['sessions']!==100||$metrics['revenue_cents']!==12000||$metrics['conversion_rate']!==0.02)throw new RuntimeException('GA4_TOTALS');
 }elseif($metrics['clicks']!==3||$metrics['impressions']!==150||$metrics['ctr']!==0.02||abs($metrics['position']-28/3)>1e-10)throw new RuntimeException('GSC_TOTALS');
 if($result['status']!=='LOCAL_ANALYSIS_NOT_LIVE'||$result['billing_eligible']!==false||
    $result['result_metadata']['external_request_made']!==false||$result['result_metadata']['classification']!=='USER_SUPPLIED_INPUT')
  throw new RuntimeException('IMPORT_PROVENANCE');
 $empty=$gateway->executeVerified($service,['rows'=>[]]+$data);
 if($empty['status']!=='NEEDS_DATA'||array_filter($empty['metrics'],static fn($v)=>$v!==null))throw new RuntimeException('EMPTY_IMPORT');
 $row=$data['rows'][0];
 foreach([[$data,[]],[$data+['oauth'=>'unsupported'],null],[['rows'=>[$row,$row]]+$data,null],
   [['rows'=>[$row+['unexpected'=>1]]]+$data,null],[['rows'=>null]+$data,null],
   [['rows'=>array_fill(0,1001,$row)]+$data,null]] as [$bad,$fixture]){
  try{$gateway->executeVerified($service,$bad,$fixture);}catch(InvalidArgumentException){continue;}
  throw new RuntimeException('BAD_IMPORT_ACCEPTED_'.$service);
 }
}
echo "PASS imported Google metrics, missing data, provenance and 18 invalid requests\n";
