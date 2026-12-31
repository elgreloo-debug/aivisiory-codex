<?php
declare(strict_types=1);
require_once __DIR__."/../src/MigrationInventory.php";
use AIVisiory\Infrastructure\MigrationInventory;
// Default static checks are read-only. --client-local uses a disposable database.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
// Explicitly opt in to tests which write disposable fixtures. No live API calls.
if(in_array('--client-local',$argv,true)){
    if(getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
       ||!preg_match('/^mysql:host=127\.0\.0\.1;(?:port=[0-9]{1,5};)?dbname=aivisiory_integration_test(?:;charset=utf8mb4)?;?$/D',(string)getenv('AIVISIORY_DSN'))){
        fwrite(STDERR,"DISPOSABLE_LOOPBACK_MYSQL_REQUIRED\n");exit(77);
    }
    require_once $root.'/src/Db.php';
    require_once $root.'/src/Finance/PayPalLiveCheckout.php';
    try{
        $db=AIVisiory\Infrastructure\Db::connect();
        if($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')throw new RuntimeException();
        $mysqlVersion=$db->getAttribute(PDO::ATTR_SERVER_VERSION);
        $db=null;
    }catch(Throwable){fwrite(STDERR,"TEST_DATABASE_UNAVAILABLE\n");exit(77);}
    $run=static function(array $args)use($root):string{
        $process=proc_open($args,[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes,$root);
        if(!is_resource($process))throw new RuntimeException();
        $out=stream_get_contents($pipes[1]);fclose($pipes[1]);
        if(proc_close($process)!==0||!is_string($out)||trim($out)===''||
           preg_match('/^(Warning|Deprecated|Notice|Fatal error|Parse error):/m',$out))throw new RuntimeException();
        return $out;
    };
    $cases=['migration_status'=>[PHP_BINARY,'scripts/migrate.php','--status'],
      'factor_controls'=>[PHP_BINARY,'scripts/client_factor_coverage.php'],
      'workbench_history'=>[PHP_BINARY,'tests/integration/workbench_factor_history.php'],
      'factor_history'=>[PHP_BINARY,'tests/integration/factor_persistence_v513.php','--json'],
      'services'=>[PHP_BINARY,'tests/integration/service_acceptance_v515.php','--json','--visual'],
      'account'=>['python3','tests/integration/account_http_v269.py'],
      'batch_release'=>[PHP_BINARY,'tests/integration/partial_worker.php'],
      'browser'=>['python3','tests/client_browser.py','--wallet-rehearsal']];
    foreach(['project_lifecycle_v523','client_pagespeed','client_store_evidence','client_provider_scope','client_audit','wallet_mysql_v142','wallet_reconciliation_mysql_v143','operation_budget','selected_page_scope'] as $test)
        $cases[$test]=[PHP_BINARY,'-d','zend.assertions=1','tests/integration/'.$test.'.php'];
    foreach(['heading_phrases','client_lighthouse_scope','factor_locale','client_virtual_matrix','client_provider_allowlist','service_prices','api_cost_reference','client_price_preview','client_paypal_live_checkout','client_paypal_live_webhook','client_paypal_http','client_paypal_web'] as $test)
        $cases[$test]=[PHP_BINARY,'-d','zend.assertions=1','tests/'.$test.'.php'];
    foreach(['client_batch','client_bundle','client_file_selection','client_insights','client_launch_ui','google_period','merchant_export','pagespeed_selection','service_page_copy_ui_20261228'] as $test)
        $cases[$test]=['node','tests/'.$test.'.cjs'];
    $cases['pdf_reading_order']=['python3','tests/decline_percent_presentation_20261122.py'];
    // Identify the tested files even when the deployment archive omits .git.
    $snapshot=static function()use($root):array{
        $hashes=[];
        foreach(['src','public','sql','tests','scripts','config','resources'] as $dir){
            foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir,FilesystemIterator::SKIP_DOTS)) as $file){
                if($file->isLink()||!$file->isFile()||!in_array($file->getExtension(),['php','js','cjs','py','css','sql','json','html','csv'],true))continue;
                $path=$file->getPathname();
                $digest=hash_file('sha256',$path);
                if($digest===false)throw new RuntimeException('Unreadable source');
                $hashes[substr($path,strlen($root)+1)]=$digest;
            }
        }
        ksort($hashes,SORT_STRING);
        return ['files'=>count($hashes),'sha256'=>hash('sha256',json_encode($hashes,JSON_THROW_ON_ERROR))];
    };
    $source=$snapshot();
    $results=[];$stats=[];
    foreach($cases as $name=>$command){
        if($name!=='migration_status'&&$results['migration_status']!=='PASS'){
            $results[$name]='NOT_RUN';continue;
        }
        try{
            $out=$run($command);
            if($name==='migration_status'){
                $files=glob($root.'/sql/[0-9][0-9][0-9]_*.sql')?:[];
                sort($files,SORT_STRING);
                $expected=array_map(static fn($path)=>'SKIP '.basename($path),$files);
                if(!MigrationInventory::matches($files)||explode("\n",trim($out))!==$expected)throw new RuntimeException();
                $stats['applied_migrations']=count($files);
            }
            if($name==='browser'){
                if(substr_count($out,'HTML batch and downloads')!==3||!str_contains($out,'PASS wallet 12 jobs')||
                   !str_contains($out,'PASS wallet 35 jobs'))throw new RuntimeException();
                if(!str_contains($out,'PASS charged PDFs 12')||!str_contains($out,'PASS charged PDFs 35'))throw new RuntimeException();
                $stats['demo_batch_sizes']=[12,35];
                $stats['demo_pdf_downloads']=47;
            }
            if($name==='workbench_history'){
                $reports=json_decode($out,true,128,JSON_THROW_ON_ERROR)['workbench'];
                if(!isset($referenceIds)||count($reports)!==160||array_diff($referenceIds,array_keys($reports)))throw new RuntimeException();
                $stats['workbench_factor_history']=count($reports);
            }
            if($name==='batch_release'&&!str_contains($out,'three releases'))throw new RuntimeException();
            if($name==='factor_controls'||$name==='factor_history'||$name==='services'||$name==='account'){
                $data=json_decode($out,true,128,JSON_THROW_ON_ERROR);
                if($name==='factor_controls'){
                    if($data['covered']!==349||$data['uncovered']!==[])throw new RuntimeException();
                    $stats['paired_factors']=$data['covered'];
                    $referenceIds=array_keys(array_filter($data['sources'],static fn($v)=>$v===['reference']));
                }elseif($name==='factor_history'){
                    if(count($data['factors'])!==349||!($data['checks']['status_only_349_no_carryover']??false))throw new RuntimeException();
                    $history=$data['application_history']??[];
                    if(!isset($referenceIds)||count($history)!==160||array_diff($referenceIds,array_keys($history)))throw new RuntimeException();
                    foreach($history as $pair){
                        if(array_keys($pair)!==['A','B','missing']||$pair['missing']!=='NOT_MEASURED')throw new RuntimeException();
                    }
                    $stats['adapter_import_history_controls']=count($history);
                    $stats['sample_measurements']=array_count_values(array_column($data['factors'],'measurement_status'));
                }elseif($name==='services'){
                    if(count($data['services'])!==35)throw new RuntimeException();
                    $pages=0;
                    foreach($data['services'] as $case){
                        if($case['wallet_rehearsal']!=='PASS_ROLLED_BACK'||count($case['rendered_pages'])!==3)throw new RuntimeException();
                        $pages+=array_sum($case['rendered_pages']);
                    }
                    $stats['rendered_pages']=$pages;
                    $stats['finding_controls']=array_count_values(array_column($data['services'],'finding_control'));
                }else{
                    if(($data['passed']??0)<1||count($data['cases'])!==$data['passed'])throw new RuntimeException();
                    $stats['account_checks']=$data['passed'];
                }
            }
            $results[$name]='PASS';
        }catch(Throwable){$results[$name]='FAIL';}
    }
    $prices=AIVisiory\Finance\PayPalLiveCheckout::priceBlocks($root.'/config/verified_fixed_prices.json');
    $results['stable_sources']=$source===$snapshot()?'PASS':'FAIL';
    $ok=array_unique(array_values($results))===['PASS'];
    echo json_encode(['scope'=>'CLIENT_LOCAL_ONLY','status'=>$ok?'PASS_LOCAL':'BLOCKED_LOCAL',
      'source'=>$source,'runtime'=>['php'=>PHP_VERSION,'mysql'=>$mysqlVersion],
      'checked_at_utc'=>gmdate('c'),'checks'=>$results,'statistics'=>$stats,
      'price_blocks'=>$prices,'commercial_status'=>'UNVERIFIED',
      'not_run'=>['live_provider_costs','live_oauth','paypal_sandbox_network','paypal_live','production_host','secret_rotation']],
      JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
    exit($ok?0:2);
}

$checks = [];
$add = static function(string $name, bool $ok, string $detail = '') use (&$checks): void {
    $checks[] = ['check'=>$name, 'pass'=>$ok, 'detail'=>$detail];
};
$add('php_version', PHP_VERSION_ID >= 80100, PHP_VERSION);
foreach (['pdo','pdo_mysql','curl','openssl','json','mbstring'] as $ext) {
    $add('extension_'.$ext, extension_loaded($ext));
}
$services = json_decode((string)file_get_contents($root.'/config/services.json'), true);
$add('services_json', json_last_error()===JSON_ERROR_NONE && is_array($services));
$add('services_35', is_array($services) && count($services)===35, is_array($services)?(string)count($services):'invalid');
foreach (['routes.json','service_readiness_v100.json','ai_model_registry.example.json'] as $name) {
    $value = json_decode((string)file_get_contents($root.'/config/'.$name), true);
    $add('json_'.$name, json_last_error()===JSON_ERROR_NONE && is_array($value));
}
$migrations = glob($root.'/sql/[0-9][0-9][0-9]_*.sql') ?: [];
sort($migrations, SORT_STRING);
$numbers = array_map(static fn(string $path):int => (int)substr(basename($path), 0, 3), $migrations);
$add('migration_inventory_reviewed', MigrationInventory::matches($migrations), implode(',', $numbers));
$add('registry_migration', is_file($root.'/sql/015_ai_registry_review.sql'));
$add('model_review_store', is_file($root.'/src/AI/ModelRegistryReviewStore.php'));
$add('db_configured', (string)getenv('AIVISIORY_DSN')!=='' && str_starts_with((string)getenv('AIVISIORY_DSN'),'mysql:'));
$add('platform_admin_isolated', is_file($root.'/src/Platform/PlatformAuth.php') && is_file($root.'/sql/016_platform_administrators.sql'), 'Separate platform admin scaffold exists; live DB/2FA/browser checks still required');
// Static preflight cannot measure runtime outcomes. Keep these distinct from failures.
foreach(['live_mysql_integration','provider_live_integration','wallet_paypal_e2e','browser_e2e'] as $name){
    $checks[]=['check'=>$name,'pass'=>null,'status'=>'NOT_RUN',
        'detail'=>'Static preflight only. Use --client-local for isolated checks. Live acceptance is separate.'];
}
$passed = count(array_filter($checks, static fn(array $c):bool=>$c['pass']===true));
$result = ['status'=>$passed===count($checks)?'READY':'NOT_READY','passed'=>$passed,'total'=>count($checks),'checks'=>$checks,'side_effects'=>false];
if (in_array('--json', $argv, true)) {
    echo json_encode($result, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)."\n";
} else {
    foreach ($checks as $check) echo ($check['status']??($check['pass']?'PASS':'BLOCK')).' '.$check['check'].($check['detail']!==''?' — '.$check['detail']:'')."\n";
    echo "LAUNCH STATUS: {$result['status']} ($passed/".count($checks).")\n";
}
exit($result['status']==='READY'?0:2);
