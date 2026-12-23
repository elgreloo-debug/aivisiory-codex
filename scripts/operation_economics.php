<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli')exit(77);
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Finance/CommercialReport.php';
require_once __DIR__.'/../src/Finance/FixedJobQuoteRegistry.php';
use AIVisiory\Finance\{CommercialReport,FixedJobQuoteRegistry};

try {
    if ($argc===2&&$argv[1]==='--catalog') {
        $result=[];
        $services=json_decode(file_get_contents(__DIR__.'/../config/services.json'),true,64,JSON_THROW_ON_ERROR);
        foreach($services as $s){
            $id=$s['id'];
            try {
                $result[$id]=FixedJobQuoteRegistry::commercial($id,__DIR__.'/../config/verified_fixed_prices.json');
            } catch (\DomainException $e) {
                $result[$id]=['blocked'=>$e->getMessage()];
            }
        }
    } else {
        if($argc!==2&&($argc!==3||$argv[2]!=='--costs-stdin'))throw new \InvalidArgumentException();
        $costs=[];
        if($argc===3){
            $input=json_decode(stream_get_contents(STDIN,65537),true,8,JSON_THROW_ON_ERROR);
            if(($input['month']??null)!==$argv[1]||!is_array($input['cost_micro_usd']??null))throw new \InvalidArgumentException();
            $costs=$input['cost_micro_usd'];
        }
        $db=\AIVisiory\Infrastructure\Db::connect();
        $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $db->beginTransaction();
        $result=CommercialReport::month($db,$argv[1],$costs);
        $db->commit();
    }
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
} catch(\Throwable) {
    fwrite(STDERR,"Report unavailable. Expected --catalog or YYYY-MM [--costs-stdin]. Check data and database access.\n");
    exit(1);
}
