<?php
declare(strict_types=1);
/** Local, non-invasive readiness gate: no credentials, network, database or payments. */
$root=dirname(__DIR__);
require_once $root.'/src/Seo/PageReportPipeline.php';
$requirements=[
 'html_dom'=>class_exists('DOMDocument'),
 'unicode_mbstring'=>function_exists('mb_strlen'),
 'pdo_mysql'=>in_array('mysql',PDO::getAvailableDrivers(),true),
 'json'=>extension_loaded('json'),
 'openssl'=>extension_loaded('openssl'),
];
$checks=[
 'page_analyzer_html'=>['html_dom','unicode_mbstring'],
 'mysql_migrations_jobs_billing'=>['pdo_mysql'],
 'offline_registry_and_factor_contracts'=>['json'],
 'oauth_token_crypto'=>['openssl'],
];
$gates=[];
foreach($checks as $name=>$deps){$missing=array_values(array_filter($deps,fn($key)=>!$requirements[$key]));$gates[$name]=['ready'=>!$missing,'missing'=>$missing];}
$result=['version'=>'v380','php_version'=>PHP_VERSION,'requirements'=>$requirements,'gates'=>$gates,'claims'=>['real_html_tested'=>false,'mysql_integration_tested'=>false,'browser_tested'=>false,'live_api_tested'=>false], 'notes'=>'A passed extension gate is not proof of end-to-end correctness.'];
$dest=$argv[1]??$root.'/verification/v380/runtime_gates.json';
file_put_contents($dest,json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
echo json_encode($gates,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
