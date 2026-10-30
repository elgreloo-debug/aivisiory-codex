<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\{OfflineServiceGateway,LocalPageAnalyzer,LocalDataProcessors,LocalAdditionalProcessors,LocalOperationalProcessors};
$gateway=new OfflineServiceGateway(__DIR__.'/../config/services.json');
$ids=$gateway->ids();$groups=['html'=>LocalPageAnalyzer::SUPPORTED,'data'=>LocalDataProcessors::SUPPORTED,'additional'=>LocalAdditionalProcessors::SUPPORTED,'operations'=>LocalOperationalProcessors::SUPPORTED];
$claimed=[];$overlaps=[];
foreach($groups as $group=>$services){foreach($services as $id){if(isset($claimed[$id]))$overlaps[]=$id;$claimed[$id]=$group;}}
$unknown=array_values(array_diff(array_keys($claimed),$ids));
$unimplemented=array_values(array_diff($ids,array_keys($claimed)));
$report=['version'=>'v244','scope'=>'OFFLINE_CODE_COVERAGE_NOT_PRODUCTION_READINESS','registered_services'=>count($ids),'local_handlers'=>count($claimed),'local_handler_groups'=>array_map('count',$groups),'unimplemented_service_ids'=>$unimplemented,'duplicate_handlers'=>$overlaps,'unknown_handlers'=>$unknown,'php_dom_available'=>class_exists('DOMDocument')&&class_exists('DOMXPath'),'pdo_mysql_available'=>extension_loaded('pdo_mysql'),'live_api_tests'=>'NOT_RUN','database_tests'=>'NOT_RUN','browser_e2e'=>'NOT_RUN','offline_ready'=>false];
if($overlaps||$unknown||count($ids)!==35){fwrite(STDERR,"FAIL invalid service handler registry\n");exit(1);}
file_put_contents(__DIR__.'/../OFFLINE_READINESS_v244.json',json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
echo 'PASS registry coverage: '.count($ids).' services, '.count($claimed).' local handlers, '.count($unimplemented).' unavailable'.PHP_EOL;
echo 'DOM '.($report['php_dom_available']?'AVAILABLE':'UNAVAILABLE').'; offline ready NOT CONFIRMED'.PHP_EOL;
