<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(77);
require_once __DIR__.'/AcceptanceBatch.php';
try {
    $input=$argv[3]??null;
    if ($argc>4 || !in_array($argv[1]??'', ['plan','patch'],true) || (($argv[1]==='patch')!==($input!==null)))
        throw new InvalidArgumentException('Usage: php scripts/recheck_acceptance.php plan [SHA] | patch SHA review.json');
    $file=$input===null?null:realpath($input);
    chdir(dirname(__DIR__));
    $batch=new AcceptanceBatch($argv[2]??'HEAD');
    if ($argv[1]==='plan') {
        $plan=$batch->plan();
        echo json_encode($plan,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT),"\n";
        fwrite(STDERR,count($plan['jobs'])." review groups, ".count($plan['blocked'])." blocked paths\n");
        exit($plan['blocked']?2:0);
    }
    if (!$file || !is_file($file)) throw new RuntimeException('Missing review');
    $review=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
    echo $batch->patch($review,static function(int $id):array {
        $out=AcceptanceBatch::command(['gh','api','--hostname','github.com',"repos/elgreloo-debug/aivisiory-codex/actions/runs/$id"]);
        return json_decode($out,true,512,JSON_THROW_ON_ERROR);
    });
} catch (Throwable $e) {
    fwrite(STDERR,"FAIL ".$e->getMessage()."\n");
    exit(1);
}
