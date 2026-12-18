<?php
declare(strict_types=1);
// Only behind a private HTTPS terminator on the same host. Never trust forwarded headers.
if(PHP_SAPI!=='cli-server'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
    ||getenv('AIVISIORY_DSN')!=='mysql:host=127.0.0.1;port=3306;dbname=aivisiory_integration_test;charset=utf8mb4'
    ||($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1'
    ||($_SERVER['SERVER_ADDR']??'127.0.0.1')!=='127.0.0.1'){
    http_response_code(403);
    exit;
}
$_SERVER['HTTPS']='on';
require __DIR__.'/../../scripts/dev_router.php';
