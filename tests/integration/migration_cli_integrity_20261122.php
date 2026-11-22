<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||getenv('AIVISIORY_MIGRATION_CLI_ISOLATED')!=='YES')throw new RuntimeException('ISOLATED_DB_REQUIRED');
$db=\AIVisiory\Infrastructure\Db::connect();
if($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_migration_cli_ci')throw new RuntimeException('WRONG_DB');
if((int)$db->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn()!==0)throw new RuntimeException('EMPTY_DB_REQUIRED');
$root=dirname(__DIR__,2);$dir=sys_get_temp_dir().'/migration-cli-'.bin2hex(random_bytes(8));
mkdir($dir);mkdir($dir.'/scripts');mkdir($dir.'/sql');
copy($root.'/scripts/migrate.php',$dir.'/scripts/migrate.php');symlink($root.'/src',$dir.'/src');
$alpha="CREATE TABLE marker_alpha(id INT PRIMARY KEY); INSERT INTO marker_alpha VALUES(1);\n";
file_put_contents($dir.'/sql/001_alpha.sql',$alpha);
file_put_contents($dir.'/sql/002_beta.sql',"CREATE TABLE marker_beta(id INT PRIMARY KEY);\n");
copy($root.'/sql/052_migration_integrity.sql',$dir.'/sql/052_migration_integrity.sql');
$n=0;
$check=static function(bool $ok,string $label)use(&$n):void{if(!$ok)throw new RuntimeException($label);$n++;};
$run=static function(array $args,array $override=[])use($dir):array{
 $p=proc_open(array_merge([PHP_BINARY,$dir.'/scripts/migrate.php'],$args),[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,array_merge(getenv(),$override));
 if(!is_resource($p))throw new RuntimeException('CHILD_FAILED');
 fclose($pipes[0]);$out=stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);return [proc_close($p),$out];
};
$lockName='aivisiory:migrate:'.substr(hash('sha256','aivisiory_migration_cli_ci'),0,40);
try{
 [$code,$out]=$run(['--plan'],['AIVISIORY_DSN'=>'invalid:']);$check($code===0&&str_contains($out,'No database connection'),'PLAN_WITHOUT_DB');
 [$code,$out]=$run(['--apply']);$check($code===0&&str_contains($out,'INTEGRITY_VERIFIED'),'FRESH_APPLY');
 $rows=$db->query('SELECT filename,sha256,origin FROM schema_migration_integrity ORDER BY filename')->fetchAll();
 $check(count($rows)===3&&count(array_filter($rows,static fn(array $r):bool=>$r['origin']==='APPLIED_WITH_HASH'))===3,'NEW_HASH_ORIGINS');
 foreach($rows as $row)$check(hash_file('sha256',$dir.'/sql/'.$row['filename'])===$row['sha256'],'EXACT_SOURCE_HASH');
 [$code]=$run(['--apply']);$check($code===0&&(int)$db->query('SELECT COUNT(*) FROM marker_alpha')->fetchColumn()===1,'REPLAY');
 [$code]=$run(['--status']);$check($code===0&&$db->query('SELECT filename,sha256,origin FROM schema_migration_integrity ORDER BY filename')->fetchAll()===$rows,'READONLY_STATUS');
 file_put_contents($dir.'/sql/001_alpha.sql',$alpha."-- tampered fixture\n");
 foreach([['--status'],['--apply'],['--apply','--baseline-integrity']] as $args){[$code,$out]=$run($args);$check($code!==0&&str_contains($out,'MIGRATION_CONTENT_MISMATCH'),'TAMPERING_REFUSED');}
 file_put_contents($dir.'/sql/001_alpha.sql',$alpha);
 $db->exec("DELETE FROM schema_migration_integrity WHERE filename='001_alpha.sql'");
 [$code,$out]=$run(['--apply']);$check($code!==0&&str_contains($out,'MIGRATION_INTEGRITY_BASELINE_REQUIRED'),'LEGACY_REQUIRES_CONSENT');
 [$code]=$run(['--apply','--baseline-integrity']);$check($code===0&&$db->query("SELECT origin FROM schema_migration_integrity WHERE filename='001_alpha.sql'")->fetchColumn()==='LEGACY_BASELINE','EXPLICIT_BASELINE');
 $q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lockName]);$check((int)$q->fetchColumn()===1,'PARENT_LOCK');
 [$code,$out]=$run(['--apply']);$check($code!==0&&str_contains($out,'MIGRATION_BUSY'),'CROSS_CONNECTION_EXCLUSION');
 $q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lockName]);
 [$code]=$run(['--apply']);$check($code===0,'LOCK_RELEASED');
 echo json_encode(['status'=>'PASS','assertions'=>$n,'scope'=>'real CLI, isolated MySQL fixture migrations'])."\n";
}finally{
 $q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lockName]);
 // Only tables created by this test in the initially empty, explicitly named CI database.
 foreach(['marker_alpha','marker_beta','schema_migration_integrity','schema_migrations'] as $table)$db->exec('DROP TABLE IF EXISTS '.$table);
 foreach(glob($dir.'/sql/*')?:[] as $file)unlink($file);
 unlink($dir.'/scripts/migrate.php');unlink($dir.'/src');rmdir($dir.'/sql');rmdir($dir.'/scripts');rmdir($dir);
}
