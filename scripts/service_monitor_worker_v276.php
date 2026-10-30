<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/ServiceWorkbench/MonitorWorker.php';
try{echo json_encode(\AIVisiory\ServiceWorkbench\MonitorWorker::tick(\AIVisiory\Infrastructure\Db::connect()),JSON_THROW_ON_ERROR).PHP_EOL;}catch(Throwable $e){fwrite(STDERR,"Monitor worker failed; inspect configuration and database state.\n");exit(1);}
