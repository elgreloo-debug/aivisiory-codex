<?php
declare(strict_types=1);
/** Read-only, fail-closed launch gate. No network, database writes, or paid APIs. */
$root=dirname(__DIR__);
$checks=[];
$add=static function(string $id,bool $ok,string $detail,bool $required=true)use(&$checks):void{$checks[]=['id'=>$id,'status'=>$ok?'PASS':'BLOCKED','required'=>$required,'detail'=>$detail];};
$required=['dom'=>class_exists('DOMDocument'),'mbstring'=>extension_loaded('mbstring'),'curl'=>function_exists('curl_init'),'pdo_mysql'=>extension_loaded('pdo_mysql')];
foreach($required as $name=>$ok)$add('php_extension_'.$name,$ok,$ok?'Available':'Required PHP extension missing');
$registry=$root.'/config/services.json';$services=is_file($registry)?json_decode((string)file_get_contents($registry),true):null;
$ids=is_array($services)?array_column($services,'id'):[];
$add('service_registry',count($ids)===35&&count(array_unique($ids))===35,'Expected 35 unique services; found '.count($ids));
$nonready=is_array($services)?array_values(array_filter($services,static fn($s)=>!is_array($s)||($s['status']??'')!=='ready')):[];
$add('services_verified_ready',is_array($services)&&count($nonready)===0,count($nonready).' services not marked ready; registry status alone is not sufficient for production approval');
$add('mysql_e2e_evidence',false,'No verified MySQL end-to-end run recorded for this build');
$add('provider_live_evidence',false,'No verified sandbox/live Groq, Claude, DataForSEO, Google and PayPal end-to-end evidence');
$add('browser_e2e_evidence',false,'No verified mobile/desktop browser journey evidence');
$add('security_review_evidence',false,'Production penetration/security and secrets/config review not signed off');
$add('finance_reconciliation_evidence',false,'Wallet and PayPal idempotency/reconciliation not verified end-to-end');
$add('legal_operations_evidence',false,'Legal, support, backups, incident recovery and monitoring sign-off pending');
$blocked=array_values(array_filter($checks,static fn($c)=>$c['required']&&$c['status']!=='PASS'));
$out=['schema'=>'launch-readiness-v168','generated_at'=>gmdate('c'),'decision'=>count($blocked)===0?'READY_FOR_REVIEW':'NOT_READY','blocked_count'=>count($blocked),'checks'=>$checks,'note'=>'Offline gate; no claim of completed integration tests.'];
$flags=array_slice($argv,1);if(in_array('--json',$flags,true))echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";else{echo 'Launch decision: '.$out['decision'].'; blocked: '.count($blocked)."\n";foreach($checks as $c)echo $c['status'].' '.$c['id'].' — '.$c['detail']."\n";}
exit(count($blocked)===0?0:2);
