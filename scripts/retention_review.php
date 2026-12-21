<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$mode=$argv[1]??'';
if($argc>2||($argc===2&&!in_array($mode,['--record','--schema','--staging'],true))){fwrite(STDERR,"Usage: php scripts/retention_review.php [--record | --schema | --staging]\n");exit(2);}
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/DataLifecycle/ReviewSchedule.php';
require_once __DIR__.'/../src/DataLifecycle/RetentionInventory.php';
try{
    if($mode==='--staging'){
        require_once __DIR__.'/../src/DataLifecycle/ImportStagingReview.php';
        $dir=getenv('AIVISIORY_RAW_SOURCE_DIR');
        $report=AIVisiory\DataLifecycle\ImportStagingReview::inspect(
            $dir===false||$dir===''?sys_get_temp_dir().'/aivisiory-source-imports':$dir
        );
        echo json_encode($report,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),"\n";
        exit($report['review_required']?3:0);
    }
    $db=AIVisiory\Infrastructure\Db::connect();
    $db->exec("SET SESSION time_zone = '+00:00'");
    $result=match($mode){
        '--record'=>AIVisiory\DataLifecycle\ReviewSchedule::record($db,(string)getenv('AIVISIORY_REVIEW_DIR')),
        '--schema'=>AIVisiory\DataLifecycle\RetentionInventory::inspect($db),
        default=>AIVisiory\DataLifecycle\ReviewInventory::count($db),
    };
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),"\n";
}catch(DomainException $e){
    if($e->getMessage()==='SCHEMA_NOT_REVIEWED'){
        fwrite(STDERR,"SCHEMA_NOT_REVIEWED: inspect --schema and scripts/review_payload_fields.php\n");
        exit(3);
    }
    fwrite(STDERR,"REVIEW_INVENTORY_UNAVAILABLE\n");
    exit(1);
}catch(Throwable $e){fwrite(STDERR,"REVIEW_INVENTORY_UNAVAILABLE\n");exit(1);}
