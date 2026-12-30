<?php
declare(strict_types=1);
use AIVisiory\Infrastructure\Db;
use AIVisiory\Platform\DataForSeoConnection;
use AIVisiory\Dashboard\ProjectRepository;
use AIVisiory\Research\GoogleSerp;

if (PHP_SAPI!=='cli') exit(77);
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Research/GoogleSerp.php';
require_once __DIR__.'/../src/Platform/DataForSeoConnection.php';
try {
    if (!in_array($argc,[7,8],true) || !in_array($argv[1],['quote','collect'],true)) throw new InvalidArgumentException();
    [, $mode,$tenant,$user,$project,$host,$phrase]=$argv;
    foreach ([$tenant,$user,$project] as $v) {
        if (!preg_match('/^[1-9][0-9]{0,9}$/D',$v)) throw new InvalidArgumentException();
    }
    [$tenant,$user,$project]=array_map('intval',[$tenant,$user,$project]);
    $db=Db::connect();
    if ((ProjectRepository::activeProject($db,$tenant,$user,$project)['hostname']??null)!==$host) throw new RuntimeException();
    $market=$argv[7]??'US/en';
    $scope=GoogleSerp::approvalScope($tenant,$user,$project,$host,$phrase,$market);
    if ($mode==='quote') {
        $price=DataForSeoConnection::quote();
        echo $scope," USD ",$price,"\n",hash('sha256',$scope),"\n";
        exit;
    }
    $r=DataForSeoConnection::collectSerp($db,$tenant,$user,$project,$host,$phrase,$market);
    echo 'Saved ',count($r['report']['organic']),' organic results, USD ',$r['cost'],"\n";
} catch (Throwable $e) {
    fwrite(STDERR,"Request blocked or unresolved. Check scope, approval and receipt before any further action.\n");
    exit(1);
}
