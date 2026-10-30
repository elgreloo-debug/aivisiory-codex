<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\{OfflineServiceGateway,LocalPageAnalyzer,LocalDataProcessors,LocalAdditionalProcessors,LocalOperationalProcessors};
$g=new OfflineServiceGateway(__DIR__.'/../config/services.json');
$all=$g->ids();$handlers=array_merge(LocalPageAnalyzer::SUPPORTED,LocalDataProcessors::SUPPORTED,LocalAdditionalProcessors::SUPPORTED,LocalOperationalProcessors::SUPPORTED);
if(count($all)!==35||count($handlers)!==count(array_unique($handlers))||array_diff($handlers,$all))throw new RuntimeException('Invalid registry coverage');
$fixture=['source'=>'MOCK_FIXTURE','output_contract'=>'incorrect','output'=>['demo'=>true]];
foreach($all as $id){
 try{$g->executeLocal($id,[]);throw new RuntimeException('Missing input accepted: '.$id);}catch(InvalidArgumentException $e){if(!str_starts_with($e->getMessage(),'MISSING_INPUT:'))throw $e;}
}
foreach(array_diff($all,$handlers) as $id){
 $registry=json_decode(file_get_contents(__DIR__.'/../config/services.json'),true,512,JSON_THROW_ON_ERROR);
 $service=null;foreach($registry as $s){if($s['id']===$id){$service=$s;break;}}
 $input=[];foreach($service['inputs'] as $field)$input[$field]='fixture-placeholder';
 try{$g->executeLocal($id,$input);throw new RuntimeException('Unimplemented handler accepted: '.$id);}catch(InvalidArgumentException $e){if($e->getMessage()!=='LOCAL_PROCESSOR_UNAVAILABLE')throw $e;}
}
echo 'PASS '.(count($all)+count(array_diff($all,$handlers))+3).' offline coverage assertions; no unimplemented service claims local execution'.PHP_EOL;
