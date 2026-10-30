<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Services/QueueHealth.php';require_once __DIR__.'/../src/Operations/AlertSpool.php';
try{$health=\AIVisiory\Services\QueueHealth::inspect(\AIVisiory\Infrastructure\Db::connect());$alert=\AIVisiory\Operations\AlertSpool::record(__DIR__.'/../.local/operations',$health);echo json_encode(['health'=>$health,'alert'=>$alert],JSON_THROW_ON_ERROR).PHP_EOL;exit($alert['requires_attention']?1:0);}catch(Throwable $e){fwrite(STDERR,"OPERATIONS_CHECK_UNAVAILABLE\n");exit(2);}
