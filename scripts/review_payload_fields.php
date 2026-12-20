<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if($argc!==1){fwrite(STDERR,"Usage: php scripts/review_payload_fields.php\n");exit(2);}
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/DataLifecycle/PayloadFieldReview.php';
try{
    $report=AIVisiory\DataLifecycle\PayloadFieldReview::inspect(AIVisiory\Infrastructure\Db::connect());
    echo json_encode($report,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),"\n";
    exit($report['schema_review_required']?3:0);
}catch(Throwable $e){fwrite(STDERR,"FIELD_REVIEW_UNAVAILABLE\n");exit(1);}
