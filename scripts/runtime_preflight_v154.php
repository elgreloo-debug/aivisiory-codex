<?php
declare(strict_types=1);
/** PHP CLI and XAMPP readiness diagnostics. Never prints secrets. */
$required=['dom'=>class_exists('DOMDocument'),'mbstring'=>extension_loaded('mbstring'),'curl'=>extension_loaded('curl'),'pdo_mysql'=>extension_loaded('pdo_mysql'),'openssl'=>extension_loaded('openssl'),'json'=>extension_loaded('json'),'libxml'=>extension_loaded('libxml')];
$checks=['php_version'=>PHP_VERSION,'php_supported'=>PHP_VERSION_ID>=80200,'extensions'=>$required,'mysql_integration_configured'=>(string)getenv('AIV_TEST_MYSQL_DSN')!=='','live_api_tests_performed'=>false];
$checks['ready_for_offline_html_tests']=$required['dom']&&$required['mbstring'];
$checks['ready_for_provider_transport_tests']=$required['curl']&&$required['openssl'];
$checks['ready_for_mysql_integration_tests']=$required['pdo_mysql']&&$checks['mysql_integration_configured'];
$checks['ready_for_full_integration']=$checks['php_supported']&&!in_array(false,$required,true)&&$checks['mysql_integration_configured'];
if(PHP_SAPI==='cli')echo json_encode($checks,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
exit($checks['ready_for_offline_html_tests']?0:77);
