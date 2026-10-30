<?php
declare(strict_types=1);
/** Run executable release-gate regressions; never equate missing extensions with PASS. */
$root=dirname(__DIR__);
$groups=[
 'service_pipeline'=>'test_service_pipeline_v422.php',
 'offline_page_to_report'=>'test_page_report_offline_chain_v376.php',
 'report_preview'=>'test_local_report_renderer_v333.php',
 'report_csv'=>'test_local_report_csv_v338.php',
 'report_contract'=>'test_page_report_contract_v375.php',
 'report_action_freshness'=>'test_action_report_freshness_v302.php',
 'report_factor_assembly'=>'test_factor_report_assembler_v316.php',
 'auth_contract'=>'auth_contract.php',
 'auth_platform'=>'platform_auth_v117.php',
 'csrf_session'=>'autonomous_csrf_session_v264.php',
 'project_link_security'=>'test_project_link_security_v397.php',
 'project_report_isolation'=>'test_project_scoped_duplicate_report_v392.php',
 'wallet_integrity'=>'wallet_integrity_v144.php',
 'wallet_integrity_hardening'=>'wallet_integrity_hardening_v145.php',
 'wallet_audit_strict'=>'wallet_audit_strict_v260.php',
 'wallet_adversarial'=>'test_wallet_adversarial_v418.php',
 'wallet_malformed_events'=>'test_wallet_event_shapes_v420.php',
 'wallet_boundaries'=>'test_heading_and_wallet_boundaries_v419.php',
 'finance_readability'=>'test_finance_readability_guard_v390.php',
 'finance_pricing'=>'test_finance_v37.php',
];
$results=[];
foreach($groups as $name=>$file){
 $command=escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/tests/'.$file).' 2>&1';
 $output=[];$code=0;exec($command,$output,$code);
 $results[$name]=['file'=>$file,'status'=>$code===0?'PASS':'FAIL','exit_code'=>$code,'output'=>implode("\n",array_slice($output,-8))];
}
$extensions=['dom'=>class_exists('DOMDocument'),'mbstring'=>function_exists('mb_strtolower'),'pdo_mysql'=>extension_loaded('pdo_mysql')];
$summary=['passed'=>count(array_filter($results,static fn($v)=>$v['status']==='PASS')),'failed'=>count(array_filter($results,static fn($v)=>$v['status']==='FAIL')),'total'=>count($results),'php_extensions'=>$extensions,'database_integration'=>'NOT_TESTED','browser_integration'=>'NOT_TESTED','external_api_integration'=>'NOT_TESTED','pdf_export_integration'=>'NOT_TESTED'];
$report=['summary'=>$summary,'groups'=>$results];
file_put_contents($root.'/verification/v423/release_gates.json',json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
echo json_encode($summary,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
foreach($results as $name=>$result)if($result['status']==='FAIL')echo "FAIL $name: {$result['output']}\n";
exit($summary['failed']?1:0);
