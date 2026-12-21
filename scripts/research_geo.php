<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Research/History.php';
try{
    $db=AIVisiory\Infrastructure\Db::connect();
    for($i=0;$i<50;$i++){
        $state=AIVisiory\Research\History::tick($db);
        echo $state,PHP_EOL;
        if($state==='IDLE')break;
    }
}catch(Throwable){fwrite(STDERR,"GEO_CHECK_FAILED\n");exit(1);}
