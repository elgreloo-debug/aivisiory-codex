<?php
declare(strict_types=1);
// Mounted into the own test Apache only; never a deployed application endpoint.
if(PHP_SAPI!=='apache2handler'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_WEB_DB_READ_DRILL')!=='YES'){http_response_code(404);exit;}
require_once '/var/www/html/src/Db.php';
header('Content-Type: application/json');header('Cache-Control: no-store');
$started=hrtime(true);$mode=$_GET['mode']??'ready';$db=null;
try{
 $db=AIVisiory\Infrastructure\Db::connect();
 if($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')throw new RuntimeException('DISPOSABLE_SCHEMA_REQUIRED');
 if($mode==='stall')$db->query('SELECT SLEEP(14)')->fetchColumn();
 else $db->query('SELECT 1')->fetchColumn();
 echo json_encode(['state'=>'READY','read_timeout'=>(int)ini_get('mysqlnd.net_read_timeout')]);
}catch(Throwable $e){http_response_code(503);echo json_encode(['state'=>'DB_READ_UNAVAILABLE','seconds'=>round((hrtime(true)-$started)/1e9,3),'read_timeout'=>(int)ini_get('mysqlnd.net_read_timeout')]);}
