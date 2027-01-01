<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(77);
require_once __DIR__.'/AcceptanceBatch.php';
try {
    if ($argc>3 || ($argc===3 && $argv[2]!=='--github'))
        throw new InvalidArgumentException('Usage: php scripts/recheck_workflows.php [SHA [--github]]');
    chdir(dirname(__DIR__));
    $batch=new AcceptanceBatch($argv[1]??'HEAD');
    $lookup=static function(string $sha):array {
        $path="repos/elgreloo-debug/aivisiory-codex/actions/runs?head_sha=$sha&per_page=100";
        $out=AcceptanceBatch::command(['gh','api','--hostname','github.com',$path]);
        return json_decode($out,true,512,JSON_THROW_ON_ERROR);
    };
    $plan=$batch->workflowPlan($argc===3?$lookup:null);
    echo json_encode($plan,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),"\n";
    exit($plan['blocked'] || $plan['unmapped']?2:0);
} catch (Throwable $e) {
    fwrite(STDERR,"FAIL ".$e->getMessage()."\n");
    exit(1);
}
