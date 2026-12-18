<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if($argc!==1){fwrite(STDERR,"Usage: php scripts/retention_review.php\n");exit(2);}
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/DataLifecycle/ReviewInventory.php';
try{
    $db=AIVisiory\Infrastructure\Db::connect();
    $db->exec("SET SESSION time_zone = '+00:00'");
    echo json_encode(AIVisiory\DataLifecycle\ReviewInventory::count($db),JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),"\n";
}catch(Throwable $e){fwrite(STDERR,"REVIEW_INVENTORY_UNAVAILABLE\n");exit(1);}
