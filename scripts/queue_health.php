<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Services/QueueHealth.php';
try{$health=\AIVisiory\Services\QueueHealth::inspect(\AIVisiory\Infrastructure\Db::connect());echo json_encode($health,JSON_THROW_ON_ERROR).PHP_EOL;exit($health['requires_attention']?1:0);}catch(Throwable $e){fwrite(STDERR,"QUEUE_HEALTH_UNAVAILABLE\n");exit(2);}
