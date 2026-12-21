<?php
declare(strict_types=1);
namespace AIVisiory\DataLifecycle;
require_once __DIR__.'/AccountScope.php';
require_once __DIR__.'/ReviewInventory.php';
require_once __DIR__.'/Policy.php';

/** Read-only schema inventory. Classification never authorizes automatic deletion. */
final class RetentionInventory {
 /** One shortest path per root. A structural link does not establish ownership. */
 private static function paths(\PDO $db):array {
  $edges=[];
  $sql="SELECT DISTINCT REFERENCED_TABLE_NAME, TABLE_NAME
        FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_SCHEMA=DATABASE()
        ORDER BY REFERENCED_TABLE_NAME,TABLE_NAME";
  foreach($db->query($sql)->fetchAll(\PDO::FETCH_NUM) as [$parent,$child]) {
   $edges[$parent][]=$child;
  }
  $paths=[];
  foreach(['users','projects','tenants'] as $root) {
   $paths[$root][$root]=[$root];
   $queue=[$root];
   for($i=0;isset($queue[$i]);++$i) {
    $parent=$queue[$i];
    foreach($edges[$parent]??[] as $child) {
     if(isset($paths[$child][$root])) continue;
     $paths[$child][$root]=[...$paths[$parent][$root],$child];
     $queue[]=$child;
    }
   }
  }
  return $paths;
 }

 public static function inspect(\PDO $db):array {
  if($db->inTransaction())throw new \LogicException('INVENTORY_REQUIRES_OWN_SNAPSHOT');$policy=Policy::load();$derived=[];foreach($policy['derived_children'] as $name)if(preg_match('/^[a-z_]+/',$name,$m))$derived[]=$m[0];
  $db->beginTransaction();
  try{
   Policy::readLock($db);$columns=$db->query("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME IN ('project_id','user_id','tenant_id') ORDER BY TABLE_NAME,COLUMN_NAME")->fetchAll(\PDO::FETCH_ASSOC);$scopes=[];foreach($columns as $c)$scopes[$c['TABLE_NAME']][]=$c['COLUMN_NAME'];
   $tables=$db->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE=\'BASE TABLE\' ORDER BY TABLE_NAME')->fetchAll(\PDO::FETCH_COLUMN);$rows=[];$unreviewed=[];
   // Flag possible payloads by schema only. Never scan customer values.
   $fields=[];
   $sql="SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA=DATABASE() AND DATA_TYPE IN
           ('json','char','varchar','tinytext','text','mediumtext','longtext',
            'binary','varbinary','tinyblob','blob','mediumblob','longblob')
         ORDER BY TABLE_NAME,ORDINAL_POSITION";
   foreach($db->query($sql)->fetchAll(\PDO::FETCH_NUM) as [$table,$field,$type]) {
    $fields[$table][$field]=$type;
   }
   $paths=self::paths($db);
   $coverage=ReviewInventory::coverage();
   $reviewed=AccountScope::reviewedTables();
   $extra=array_values(array_diff($tables,$reviewed));
   $missing=array_values(array_diff($reviewed,$tables));
   foreach($tables as $table){
    $linked=in_array('project_id',$scopes[$table]??[],true)
        || ($table!=='projects' && isset($paths[$table]['projects']));
    $project=in_array($table,$policy['project_delete_order'],true)?'CONFIRMED_PROJECT_PURGE':(in_array($table,$policy['protected_project_tables'],true)?'PROTECTED':(in_array($table,$derived,true)?'DERIVED_CHILD':($linked?'UNREVIEWED_PROJECT_TABLE':'NOT_PROJECT_SCOPED')));if($project==='UNREVIEWED_PROJECT_TABLE')$unreviewed[]=$table;
    $account=AccountScope::disposition($table);
    $rows[]=['table'=>$table,'review_scope'=>$coverage[$table]??null,'payload_review_fields'=>$fields[$table]??[],'foreign_key_paths'=>$paths[$table]??[],'scope_columns'=>$scopes[$table]??[],'project_policy'=>$project,'account_policy'=>$account,'automatic_duration_approved'=>null];
   }
   $unknown=AccountScope::unknown($db);
   $accountWrites=DeletionEdges::unknown($db,AccountScope::ERASE,false);
   $projectWrites=DeletionEdges::unknown($db,array_merge(['projects','user_notifications'],$policy['project_delete_order']),true);
   $projectFields=ErasureFields::project($db,$policy);
   $db->commit();return ['unreviewed_project_fields'=>$projectFields,'unclassified_review_scope'=>array_values(array_diff($tables,array_keys($coverage))),
     'missing_review_scope_tables'=>array_values(array_diff(array_keys($coverage),$tables)),
     'unreviewed_account_tables'=>$extra,'missing_reviewed_tables'=>$missing,
     'unreviewed_project_writes'=>$projectWrites,'unreviewed_account_writes'=>$accountWrites,'unreviewed_account_fields'=>$unknown,'version'=>'retention-inventory-20261109','policy_version'=>$policy['version'],'read_only'=>true,'deletes_data'=>false,'authorizes_automatic_retention'=>false,'tables'=>$rows,'unreviewed_project_tables'=>$unreviewed,'note'=>'Schema classification only; no business/legal retention duration is inferred. Existing temporary-import expiry/preview is a separate operation; shared/financial/audit records require policy review.'];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
