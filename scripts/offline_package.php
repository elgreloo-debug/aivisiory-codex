<?php
declare(strict_types=1);
// Runs independent test profiles sequentially. No CI dispatch or acceptance record writes.
if (PHP_SAPI!=='cli') exit(77);
require_once __DIR__.'/AcceptanceBatch.php';
umask(0077);
$mode=$argv[1]??'core';
$target=isset($argv[2])?realpath($argv[2]):false;
if(!in_array($mode,['core','imports','all','release-local'],true)||$argc>3||(!in_array($mode,['all','release-local'],true)&&$argc>2)){
    fwrite(STDERR,"Usage: php scripts/offline_package.php core | imports | all /trusted/batch10/worktree | release-local [/trusted/batch10/worktree]\n");
    exit(64);
}
chdir(dirname(__DIR__));
foreach(array_keys(getenv()) as $key)if(str_starts_with($key,'AIVISIORY_')||in_array($key,['GH_TOKEN','GITHUB_TOKEN'],true))putenv($key);
function revisionAt(string $dir):string{
    if(AcceptanceBatch::command(['git','-C',$dir,'status','--porcelain'])!=='')throw new RuntimeException('Clean worktree required');
    return trim(AcceptanceBatch::command(['git','-C',$dir,'rev-parse','HEAD']));
}
$sha=revisionAt('.');
$dir=sys_get_temp_dir().'/offline-'.bin2hex(random_bytes(8));
if(!mkdir($dir,0700))exit(1);
echo "LOCAL ONLY $sha logs $dir\n";
$jobs=[];
$imports=['tests/ga4_session_traffic.php','tests/ai_visibility_sample.php','tests/serp_fixture_scope.php','tests/provider_shapes.php',
 'tests/provider_response_normalizer_v155.php','tests/offline_pagespeed.php','tests/native_response_guard.php',
 'tests/native_manifest_precision_20261123.php','tests/order_snapshot.php','tests/funnel_analytics_local.php',
 'tests/funnel_sample.php','tests/keyword_review.php','tests/sample_commands.php','tests/factor_pairs.php'];
$core=['tests/acceptance_regression.php','tests/pdf_release_check.php','tests/review_definitions.php','tests/comparison_contract.php','tests/schema_value_boundaries.php',
 'tests/check_offline_plan.php','tests/recheck_acceptance.php','tests/locale_inventory.php','tests/local_language.php',
 'verification/easy-20261219/mail.php','tests/eight33.php','tests/store_exports_local.php',
 'tests/comparison_windows.php','tests/pilot_window_boundary.php',
 'tests/backlink_chain.php','tests/test_blog.php','tests/blog_seo_20261112.php','tests/blog_workbook.php',
 'scripts/blog_readiness.php','scripts/verify_launch_report.php'];
foreach($mode==='imports'?$imports:array_merge($imports,$core) as $path){
    $args=$path==='scripts/blog_readiness.php'?['--strict']:[];
    $jobs[basename($path,'.php')]=['timeout','240s',PHP_BINARY,$path,...$args];
}
$candidate=null;
if($mode==='release-local'){
    $jobs=['acceptance-before'=>['python3','-B','scripts/acceptance_kpi.py']]+$jobs;
    foreach(['service-pages','rules','wallet','services','native','canonical','history','ui','pdf','research-db','research-browser',
        'report-pages-chromium','report-pages-firefox','report-pages-webkit','report-pages-iphone',
        'chromium','firefox','webkit'] as $profile)$jobs[$profile]=[PHP_BINARY,'scripts/local_ci.php',$profile];
}
if(in_array($mode,['all','release-local'],true)){
    foreach(['recovery','drafts','journey-chromium','journey-firefox','journey-webkit','iphone-webkit',
        'coverage-chromium','coverage-firefox','coverage-webkit'] as $profile)$jobs[$profile]=[PHP_BINARY,'scripts/local_ci.php',$profile];
    if($target){
        try{$candidate=revisionAt($target);}catch(Throwable $e){fwrite(STDERR,"Missing clean candidate\n");}
    }
    foreach(['chromium','firefox','webkit'] as $engine){
        $jobs["preview-$engine"]=['timeout','180s','env',"UI_ENGINE=$engine",'node','tests/integration/workbook_layout.cjs'];
        // The ten-factor worktree is a separate candidate; do not silently substitute HEAD.
        if($mode==='all'||$argc>2)$jobs["batch10-$engine"]=$candidate?[PHP_BINARY,'scripts/local_ci.php',"batch10-$engine",$target]:null;
    }
}
if($mode==='release-local')$jobs['acceptance-after']=['python3','-B','scripts/acceptance_kpi.py'];
$results=[];$failed=0;
foreach($jobs as $name=>$cmd){
    $file="$dir/$name.log";$exit=null;
    try{
        if($cmd){
            $process=proc_open($cmd,[['file','/dev/null','r'],['file',$file,'a'],['redirect',1]],$pipes);
            if(is_resource($process))$exit=proc_close($process);
        }
    }catch(Throwable $e){fwrite(STDERR,"Failed to launch $name\n");}
    $state=$exit===0?'PASS':($cmd?'FAILED':'BLOCKED');
    if($exit!==0)$failed++;
    $results[$name]=['status'=>$state,'exit'=>$exit,'log_sha256'=>is_file($file)?hash_file('sha256',$file):null];
    echo "$state $name\n";
}
try{$stable=revisionAt('.')===$sha && (!$candidate || revisionAt($target)===$candidate);}catch(Throwable $e){$stable=false;}
$summary=['scope'=>'LOCAL_ONLY','mode'=>$mode,'sha'=>$sha,'candidate'=>$candidate,'unchanged'=>$stable,'php'=>PHP_VERSION,
    'accepted'=>false,'ci_verified'=>false,'jobs'=>$results];
$out=json_encode($summary,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
if(file_put_contents("$dir/summary.json",$out)!==strlen($out))exit(1);
exit($failed||!$stable?1:0);
