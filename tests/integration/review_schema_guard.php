<?php
declare(strict_types=1);
use AIVisiory\DataLifecycle\{RetentionInventory,ReviewSchedule,PayloadFieldReview};
use AIVisiory\Infrastructure\Db;
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/DataLifecycle/ReviewSchedule.php';
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$db=Db::connect();
if ($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test') exit(77);
function schemaCheck(bool $condition,string $label):void {
    if (!$condition) throw new RuntimeException($label);
}
$tag=bin2hex(random_bytes(8));
$dir=sys_get_temp_dir().'/review-schema-'.$tag;
$table='probe_'.$tag;
$inspect=fn()=>RetentionInventory::inspect($db);
$record=fn()=>ReviewSchedule::record($db,$dir);
$reject=static function()use($record,$dir){
    try { $record();throw new RuntimeException('unreviewed schema accepted'); }
    catch (DomainException $e) { schemaCheck($e->getMessage()==='SCHEMA_NOT_REVIEWED','wrong rejection'); }
    $env=getenv();
    $env['AIVISIORY_REVIEW_DIR']=$dir;
    $child=proc_open([PHP_BINARY,'scripts/retention_review.php','--record'],[1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
    $out=stream_get_contents($pipes[1]);
    $err=stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    schemaCheck(proc_close($child)===3&&$out===''&&str_starts_with($err,'SCHEMA_NOT_REVIEWED:'),'CLI did not fail closed');
};
mkdir($dir,0700);
try {
    $base=$inspect();
    $scopes=array_column($base['tables'],'review_scope','table');
    schemaCheck(count(array_column($scopes,'age_category'))===36&&count(array_column($scopes,'outside_counts'))===47,'age coverage');
    schemaCheck($scopes['client_pagespeed_keys']===['outside_counts'=>'ACCESS_AND_ACCOUNT']
        &&$scopes['page_keywords']===['outside_counts'=>'WORKSPACE_STATE'],'provider credentials and keywords');
    schemaCheck($scopes['wallet_accounts']===['outside_counts'=>'BALANCE_AND_PRICING']
        &&$scopes['wallet_ledger']===['age_category'=>'financial_records']
        &&$scopes['data_legal_holds']===['outside_counts'=>'LEGAL_HOLD'],'financial and legal scope');
    $by=array_column($base['tables'],'account_policy','table');
    schemaCheck(count($by)===83&&!in_array('RETENTION_REVIEW_REQUIRED',$by,true),'incomplete map');
    foreach(['wallet_ledger'=>'FINANCIAL_RECORDS','data_legal_holds'=>'LEGAL_HOLD_CONTROL',
             'project_urls'=>'SHARED_WORKSPACE_CONTENT','service_import_chunks'=>'FOLLOW_PARENT_IMPORT',
             'service_alerts'=>'PRIVATE_PROJECT_REPORTS','operator_project_access'=>'OPERATOR_ACCESS_INDEPENDENT'] as $name=>$type)
        schemaCheck($by[$name]===$type,$name);
    $db->exec("CREATE TABLE `$table` (marker INT) ENGINE=InnoDB");
    try {
        schemaCheck($inspect()['unclassified_review_scope']===[$table],'unknown age classification');
        schemaCheck($inspect()['unreviewed_account_tables']===[$table],'numeric-only table missed');
        $reject();
        schemaCheck(count(scandir($dir))===2,'unexpected receipt');
    } finally { $db->exec("DROP TABLE `$table`"); }
    $first=$record();
    $path=$dir.'/review-'.substr($first['as_of_utc'],0,10).'.json';
    $bytes=file_get_contents($path);
    // Use only synthetic columns on a disposable database. Never touch existing values.
    foreach (['recipient_user_id'=>'BIGINT','probe_'.$tag=>'JSON'] as $column=>$type) {
        $db->exec("ALTER TABLE account_action_limits ADD COLUMN `$column` $type NULL");
        try {
            $schema=$inspect();
            if ($type==='JSON') schemaCheck(PayloadFieldReview::fromInventory($schema)['schema_review_required'],'new payload');
            else schemaCheck($schema['unreviewed_account_fields']===['account_action_limits.'.$column],'indirect scope widened');
            $reject();
            schemaCheck(file_get_contents($path)===$bytes,'receipt changed');
        } finally { $db->exec("ALTER TABLE account_action_limits DROP COLUMN `$column`"); }
    }
    $again=$record();
    schemaCheck(!$again['created']&&$again['sha256']===$first['sha256']&&$inspect()===$base,'replay failed');
    echo "PASS 83 table dispositions, numeric table, indirect reference, JSON, CLI rejection and receipt replay\n";
} finally {
    foreach(glob($dir.'/review-*.json') as $file)unlink($file);
    rmdir($dir);
}
