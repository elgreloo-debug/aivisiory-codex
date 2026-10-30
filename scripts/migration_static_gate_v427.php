<?php
declare(strict_types=1);
/** Offline migration preflight: parses the exact files used by scripts/migrate.php. No DB connection. */
require_once __DIR__.'/../src/SqlMigrationSplitter.php';
use AIVisiory\Infrastructure\SqlMigrationSplitter;
$root=dirname(__DIR__);
$files=glob($root.'/sql/[0-9][0-9][0-9]_*.sql') ?: [];
sort($files,SORT_STRING);
$issues=[];$versions=[];$tables=[];$statements=0;$references=[];$manifest=[];
foreach($files as $file){
    $name=basename($file);$version=substr($name,0,3);
    if(isset($versions[$version])) $issues[]="duplicate migration version $version";
    $versions[$version]=$name;
    $sql=file_get_contents($file);
    if($sql===false || trim($sql)===''){$issues[]="empty or unreadable $name";continue;}
    try{$parts=SqlMigrationSplitter::statements($sql);}catch(Throwable $e){$issues[]="$name: ".$e->getMessage();continue;}
    $statements+=count($parts);
    foreach($parts as $part){
        if(preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z_][a-zA-Z_0-9]*)`?/i',$part,$m)){
            $table=strtolower($m[1]);
            if(isset($tables[$table])) $issues[]="duplicate CREATE TABLE $table in $name (previously {$tables[$table]})";
            $tables[$table]=$name;
        }
        if(preg_match_all('/\bREFERENCES\s+`?([a-zA-Z_][a-zA-Z_0-9]*)`?/i',$part,$matches)){
            foreach($matches[1] as $table){$references[]=['from'=>$name,'table'=>strtolower($table)];}
        }
    }
    $manifest[]=['name'=>$name,'sha256'=>hash_file('sha256',$file),'statements'=>count($parts)];
}
foreach($references as $ref){
    if(!isset($tables[$ref['table']])) $issues[]="{$ref['from']}: missing referenced table {$ref['table']} in migration CREATE TABLE inventory";
    elseif(strcmp($tables[$ref['table']],$ref['from'])>0) $issues[]="{$ref['from']}: references {$ref['table']} created later in {$tables[$ref['table']]}";
}
$report=['status'=>$issues?'FAIL':'PASS','migration_count'=>count($files),'sql_statement_count'=>$statements,'created_tables'=>count($tables),'foreign_key_references'=>count($references),'version_gaps'=>array_values(array_diff(range(1,max(array_map('intval',array_keys($versions)))),array_map('intval',array_keys($versions)))),'issues'=>$issues,'migrations'=>$manifest,'database_execution'=>'NOT_TESTED'];
$path=$argv[1]??null;
$json=json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
if($path!==null)file_put_contents($path,$json."\n");
echo json_encode(array_diff_key($report,['migrations'=>true]),JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
exit($issues?1:0);
