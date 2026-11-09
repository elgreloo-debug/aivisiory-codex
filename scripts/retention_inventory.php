<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/DataLifecycle/RetentionInventory.php';
try{if($argc!==1)throw new InvalidArgumentException('INVALID_ARGUMENTS');echo json_encode(AIVisiory\DataLifecycle\RetentionInventory::inspect(AIVisiory\Infrastructure\Db::connect()),JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT).PHP_EOL;}catch(Throwable){fwrite(STDERR,"RETENTION_INVENTORY_FAILED\n");exit(1);}
