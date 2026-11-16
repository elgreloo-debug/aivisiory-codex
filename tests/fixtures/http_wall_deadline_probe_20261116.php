<?php
declare(strict_types=1);
if(getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_HTTP_DEADLINE_DRILL')!=='YES'){http_response_code(404);exit;}
require_once '/var/www/html/src/Http/HttpWallDeadline.php';
if(($_GET['mode']??'')==='invalid_policy')putenv('AIVISIORY_HTTP_DEADLINE_SECONDS=invalid');
if(($_GET['mode']??'')==='invalid_zero')putenv('AIVISIORY_HTTP_DEADLINE_SECONDS=0');
if(($_GET['mode']??'')==='invalid_large')putenv('AIVISIORY_HTTP_DEADLINE_SECONDS=301');
AIVisiory\Http\HttpWallDeadline::beginForRequest();
require_once '/var/www/html/src/Db.php';
$mode=$_GET['mode']??'ready';if(!in_array($mode,['ready','cpu','progress','sql','edge','near','corrupt'],true)){http_response_code(400);exit;}
$meta=['pid'=>getmypid(),'connection'=>null,'mode'=>$mode];
$file='/run/aivisiory-http-deadlines/own-'.$mode.'.json';
$write=static function()use(&$meta,$file):void{file_put_contents($file,json_encode($meta));chmod($file,0600);};$write();
header('Content-Type: application/json');header('Cache-Control: no-store');
if(in_array($mode,['cpu','corrupt'],true)){$until=hrtime(true)+10000000000;while(hrtime(true)<$until)hash('sha256','own-cpu-work');}
if($mode==='sql'){$db=AIVisiory\Infrastructure\Db::connect();$meta['connection']=(int)$db->query('SELECT CONNECTION_ID()')->fetchColumn();$write();$db->query('SELECT SLEEP(12)')->fetchColumn();}
if($mode==='progress'){echo '{"progress":"';while(true){echo 'x';flush();usleep(50000);}}
if($mode==='edge')usleep(2000000);
if($mode==='near')usleep(1400000);
echo json_encode(['state'=>'READY','limit_seconds'=>(int)getenv('AIVISIORY_HTTP_DEADLINE_SECONDS'),'pid'=>getmypid(),'mode'=>$mode]);
