<?php
declare(strict_types=1);
// Apache auto_prepend_file on the isolated loopback fixture only.
if(getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
 ||($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1')exit;
define('AIVISIORY_TEST_WATCHDOG_CLI',getenv('PHP_BIN'));
register_shutdown_function(static function():void{
 $name=basename($_SERVER['SCRIPT_FILENAME']);
 if(!in_array($name,['batch_imports.php','large_datasets.php'],true))return;
 error_log(implode(' ',['IMPORT_BUDGET',$name,http_response_code(),ini_get('memory_limit'),
  getenv('AIVISIORY_HTTP_DEADLINE_ENABLED'),getenv('AIVISIORY_HTTP_DEADLINE_SECONDS'),memory_get_peak_usage(true)]));
});
