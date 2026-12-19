<?php
declare(strict_types=1);
require_once __DIR__."/../src/MigrationInventory.php";
use AIVisiory\Infrastructure\MigrationInventory;
// CLI-only, read-only. No provider calls, database mutations, or secret output.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
$checks = [];
$add = static function(string $name, bool $ok, string $detail = '') use (&$checks): void {
    $checks[] = ['check'=>$name, 'pass'=>$ok, 'detail'=>$detail];
};
$add('php_version', PHP_VERSION_ID >= 80100, PHP_VERSION);
foreach (['pdo','pdo_mysql','curl','openssl','json','mbstring'] as $ext) {
    $add('extension_'.$ext, extension_loaded($ext));
}
$services = json_decode((string)file_get_contents($root.'/config/services.json'), true);
$add('services_json', json_last_error()===JSON_ERROR_NONE && is_array($services));
$add('services_35', is_array($services) && count($services)===35, is_array($services)?(string)count($services):'invalid');
foreach (['routes.json','service_readiness_v100.json','ai_model_registry.example.json'] as $name) {
    $value = json_decode((string)file_get_contents($root.'/config/'.$name), true);
    $add('json_'.$name, json_last_error()===JSON_ERROR_NONE && is_array($value));
}
$migrations = glob($root.'/sql/[0-9][0-9][0-9]_*.sql') ?: [];
sort($migrations, SORT_STRING);
$numbers = array_map(static fn(string $path):int => (int)substr(basename($path), 0, 3), $migrations);
$add('migration_inventory_reviewed', MigrationInventory::matches($migrations), implode(',', $numbers));
$add('registry_migration', is_file($root.'/sql/015_ai_registry_review.sql'));
$add('model_review_store', is_file($root.'/src/AI/ModelRegistryReviewStore.php'));
$add('db_configured', (string)getenv('AIVISIORY_DSN')!=='' && str_starts_with((string)getenv('AIVISIORY_DSN'),'mysql:'));
$add('platform_admin_isolated', is_file($root.'/src/Platform/PlatformAuth.php') && is_file($root.'/sql/016_platform_administrators.sql'), 'Separate platform admin scaffold exists; live DB/2FA/browser checks still required');
$add('live_mysql_integration', false, 'Requires isolated MySQL database and migrations');
$add('provider_live_integration', false, 'Requires controlled live API tests and verified pricing');
$add('wallet_paypal_e2e', false, 'Requires sandbox payment/reconciliation and concurrency tests');
$add('browser_e2e', false, 'Requires Apache/browser/mobile and auth security tests');
$passed = count(array_filter($checks, static fn(array $c):bool=>$c['pass']));
$result = ['status'=>$passed===count($checks)?'READY':'NOT_READY','passed'=>$passed,'total'=>count($checks),'checks'=>$checks,'side_effects'=>false];
if (in_array('--json', $argv, true)) {
    echo json_encode($result, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)."\n";
} else {
    foreach ($checks as $check) echo ($check['pass']?'PASS':'BLOCK').' '.$check['check'].($check['detail']!==''?' — '.$check['detail']:'')."\n";
    echo "LAUNCH STATUS: {$result['status']} ($passed/".count($checks).")\n";
}
exit($result['status']==='READY'?0:2);
