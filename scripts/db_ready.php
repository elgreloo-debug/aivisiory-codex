<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';
try{AIVisiory\Infrastructure\Db::connect()->query('SELECT 1')->fetchColumn();echo "DB_READY\n";exit(0);}
catch(Throwable $e){fwrite(STDERR,"DB_NOT_READY\n");exit(1);}
