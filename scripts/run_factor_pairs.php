<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
require_once __DIR__.'/../tests/support/pairs/runner.php';
require_once __DIR__."/../tests/support/pairs/catalog.php";

function pairGit(string $dir,string ...$args):string {
    $p=proc_open(['git','-C',$dir,...$args],[['file','/dev/null','r'],['pipe','w'],STDERR],$pipes);
    if(!is_resource($p))throw new RuntimeException('git unavailable');
    $s=stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if(proc_close($p)!==0)throw new RuntimeException('git failed');
    return trim($s);
}

set_error_handler(static function($severity,$message,$file,$line){
    if(error_reporting()&$severity)throw new ErrorException($message,0,$severity,$file,$line);
    return false;
});
try{
    $root=dirname(__DIR__);
    $target=$root;
    $strict=false;
    foreach(array_slice($argv,1) as $option){
        if($option==='--strict')$strict=true;
        elseif(str_starts_with($option,'--candidate=')&&$target===$root){
            $dir=substr($option,12);
            if($dir===''||!is_dir($dir))throw new InvalidArgumentException('Expected trusted candidate directory');
            $target=realpath($dir);
            if(pairGit($target,'rev-parse','HEAD')!=='7cf15c92ebb536ac104d0c3743289a95bd860115'
                ||pairGit($target,'status','--porcelain')!=='')throw new RuntimeException('Expected clean batch10 worktree at 7cf15c9');
        }else throw new InvalidArgumentException('Usage: php scripts/run_factor_pairs.php [--strict] [--candidate=../candidate]');
    }
    $sha=pairGit($target,'rev-parse','HEAD');
    $dirty=pairGit($target,'status','--porcelain')!=='';
    // Never mix application classes from two revisions in one PHP process.
    require_once $target.'/src/ServiceWorkbench/Input.php';
    require_once $target.'/src/Seo/StoreExportPreflight.php';
    require_once $target."/src/Seo/CanonicalFactorCatalog.php";
    $wire=$target.'/src/Google/GoogleReportResponse.php';
    if(is_file($wire))require_once $wire;
    [$descriptions,$inputs,$rules]=pairCatalog();
    $visibility=$target.'/src/ServiceWorkbench/AIVisibilitySample.php';
    if(is_file($visibility))require_once $visibility;
    require_once $target.'/src/Platform/DataForSeoAdapter.php';
    $performance=$target.'/src/Google/OfflinePageSpeed.php';
    if(is_file($performance))require_once $performance;
    require_once $target.'/src/Services/LocalPageAnalyzer.php';
    require_once $target.'/src/Services/LocalContentGapEvaluator.php';
    foreach(['/src/Google/SessionTraffic.php','/src/ServiceWorkbench/OrderSnapshot.php','/src/Analytics/FunnelEvents.php','/src/Analytics/FunnelSample.php','/src/ServiceWorkbench/KeywordReview.php'] as $path)
        if(is_file($target.$path))require_once $target.$path;
    $ready=false;
    try{
        require_once $target.'/src/ServiceWorkbench/Store.php';
        require_once $target."/src/Growth/OpportunityEngine.php";
        require_once $target."/src/ServiceWorkbench/DatasetComparison.php";
        $ready=true;
    }catch(Throwable $e){
        fwrite(STDERR,"Workbench unavailable: ".$e::class."\n");
    }
    $report=runPairChecks($descriptions,$inputs,$rules,$ready);
    checkPairCatalog($report,\AIVisiory\Seo\CanonicalFactorCatalog::load($target."/config/factors.json"));
    $report['workbench_sha']=$sha;
    $report['workbench_dirty']=$dirty;
    $report['runner_sha']=pairGit($root,'rev-parse','HEAD');
    $report['runner_dirty']=pairGit($root,'status','--porcelain')!=='';
    $report['inputs_sha256']=hash_file('sha256',$root.'/tests/fixtures/local/factor_inputs.json');
    $report['php']=PHP_VERSION;
    $exit=pairExit($report,$strict);
    if(count($report['cases'])!==324||($report['catalog']['PASS']??0)!==324)$exit=1;
    if(!$ready)$exit=1;
    foreach(PAIR_COMPONENTS as $id=>$source)foreach(["A","B"] as $side){
        if(($report["cases"]["$id.$side"]["application"]["status"]??null)!=="PASS")$exit=1;
    }
    if($target===$root||is_file($wire)){
        foreach(['A','B'] as $side)if($report['cases']['O17.'.$side]['application']['status']!=='PASS')$exit=1;
    }
    if($target!==$root){
        foreach(PAIR_SERVICES as $id)foreach(["A","B"] as $side){
            if($report["cases"]["$id.$side"]["application"]["status"]!=="PASS")$exit=1;
        }
    }
    $report['exit']=$exit;
    echo json_encode($report,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION),"\n";
    exit($exit);
}catch(Throwable $e){
    fwrite(STDERR,$e->getMessage()."\n");
    exit(1);
}
