<?php
declare(strict_types=1);
// CLI-only migration tool. Never connect to a database for --plan.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/SqlMigrationSplitter.php';
require_once __DIR__.'/../src/MigrationIntegrity.php';
use AIVisiory\Infrastructure\Db;

$args = array_slice($argv, 1);
$help = in_array('--help', $args, true);
$plan = in_array('--plan', $args, true);
$status = in_array('--status', $args, true);
$apply = in_array('--apply', $args, true);
$baseline = in_array('--baseline-integrity', $args, true);
$targets = array_values(array_filter($args, static fn(string $a): bool => str_starts_with($a, '--to=')));
$unknown = array_values(array_filter($args, static fn(string $a): bool => !in_array($a, ['--help','--plan','--status','--apply','--baseline-integrity'], true) && !str_starts_with($a,'--to=')));
if ($help) { echo "Usage: php scripts/migrate.php --plan | --status | --apply [--to=018] [--baseline-integrity]\n"; exit(0); }
if (count($targets)>1 || $unknown || (int)$plan+(int)$status+(int)$apply!==1 || ($targets && !$apply) || ($baseline && !$apply)) {
    fwrite(STDERR, "Choose exactly one of --plan, --status, --apply; optional --to=NNN with --apply.\n"); exit(2);
}
$target = null;
if ($targets) { $target=substr($targets[0],5); if (!preg_match('/^[0-9]{3}$/D', $target)) { fwrite(STDERR,"Invalid --to version.\n"); exit(2); } }
$files = glob(__DIR__.'/../sql/[0-9][0-9][0-9]_*.sql') ?: [];
sort($files, SORT_STRING);
$seen=[];$sourceHashes=[];
foreach ($files as $file) {
    $name=basename($file); $version=substr($name,0,3);
    if (isset($seen[$version])) { fwrite(STDERR,"Duplicate migration version $version.\n"); exit(3); }
    $seen[$version]=true;
    if (!is_readable($file) || filesize($file)===0) { fwrite(STDERR,"Unreadable/empty migration: $name.\n"); exit(3); }
    $sourceHashes[$name]=hash_file('sha256',$file);
}
if ($target!==null && !isset($seen[$target])) { fwrite(STDERR,"Unknown migration target.\n"); exit(2); }
if ($plan) {
    foreach ($files as $file) echo 'PLAN '.basename($file).' sha256='.hash_file('sha256',$file)."\n";
    echo 'No database connection; no changes made.'."\n";
    exit(0);
}
$db=null;$migrationLock=null;$exitCode=0;
try {
    $db=Db::connect();
    // Validate supported MySQL-compatible server before any schema write.
    $serverVersion=(string)$db->query('SELECT VERSION()')->fetchColumn();
    if (!\AIVisiory\Infrastructure\MySqlServerPolicy::accepts($serverVersion, (string)$db->query('SELECT @@version_comment')->fetchColumn())) {
        throw new RuntimeException('MYSQL_SERVER_VERSION_UNSUPPORTED');
    }
    $candidate='aivisiory:migrate:'.substr(hash('sha256',(string)$db->query('SELECT DATABASE()')->fetchColumn()),0,40);
    $lock=$db->prepare('SELECT GET_LOCK(?,0)');$lock->execute([$candidate]);
    if((int)$lock->fetchColumn()!==1)throw new RuntimeException('MIGRATION_BUSY');
    $migrationLock=$candidate;
    if ($apply) {
        $db->exec('CREATE TABLE IF NOT EXISTS schema_migrations (filename VARCHAR(190) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }
    $existing=[];
    try { $existing=$db->query('SELECT filename FROM schema_migrations ORDER BY filename')->fetchAll(PDO::FETCH_COLUMN); }
    catch (PDOException $e) { if ($status) { fwrite(STDERR,"Migration history unavailable; run --apply on a disposable database first.\n"); exit(3); } throw $e; }
    $integrity=\AIVisiory\Infrastructure\MigrationIntegrity::inspect($db,$files);
    \AIVisiory\Infrastructure\MigrationIntegrity::assertUnchanged($integrity);
    if($integrity['missing']&&!$baseline)throw new RuntimeException('MIGRATION_INTEGRITY_BASELINE_REQUIRED');
    $newNames=[];
    $applied=array_fill_keys($existing,true);
    foreach ($existing as $name) if (!in_array($name,array_map('basename',$files),true)) { fwrite(STDERR,"Unknown applied migration in database; aborting: $name\n"); exit(3); }
    foreach ($files as $file) {
        $name=basename($file);
        if ($target!==null && strcmp(substr($name,0,3),$target)>0) break;
        if (isset($applied[$name])) { echo "SKIP $name\n"; continue; }
        if ($status) { echo "PENDING $name\n"; continue; }
        // MySQL DDL implicitly commits. If execution fails, inspect and repair partial DDL before retrying.
        if(hash_file('sha256',$file)!==$sourceHashes[$name])throw new RuntimeException('MIGRATION_SOURCE_CHANGED');
        $sql=file_get_contents($file);
        if ($sql===false) throw new RuntimeException('CANNOT_READ_MIGRATION');
        $statements=\AIVisiory\Infrastructure\SqlMigrationSplitter::statements($sql);
        // Execute each statement separately: native PDO prepares must not depend on multi-statements.
        // DDL auto-commits; a failed statement is intentionally not marked applied.
        foreach ($statements as $statement) $db->exec($statement);
        if(hash_file('sha256',$file)!==$sourceHashes[$name])throw new RuntimeException('MIGRATION_SOURCE_CHANGED');
        $mark=$db->prepare('INSERT INTO schema_migrations(filename) VALUES (?)');
        $mark->execute([$name]);
        $newNames[]=$name;
        echo "APPLIED $name\n";
    }
    if($apply){
        foreach($files as $file)if(hash_file('sha256',$file)!==$sourceHashes[basename($file)])throw new RuntimeException('MIGRATION_SOURCE_CHANGED');
        $integrity=\AIVisiory\Infrastructure\MigrationIntegrity::recordMissing($db,$files,$newNames,$baseline);
        echo $integrity['initialized']?"INTEGRITY_VERIFIED\n":"INTEGRITY_PENDING_MIGRATION_052\n";
    }
} catch (Throwable $e) {
    // Do not print DSN, credentials, or raw PDO error details in CLI logs.
    $safe=['MIGRATION_BUSY','MIGRATION_CONTENT_MISMATCH','MIGRATION_INTEGRITY_BASELINE_REQUIRED','MIGRATION_SOURCE_CHANGED'];
    if(in_array($e->getMessage(),$safe,true))fwrite(STDERR,$e->getMessage()."\n");
    fwrite(STDERR,"Migration failed; inspect DB state and logs before retrying (".get_class($e).").\n");
    $exitCode=1;
} finally {
    if($db instanceof PDO&&$migrationLock!==null){try{$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$migrationLock]);}catch(Throwable $ignored){}}
}
exit($exitCode);
