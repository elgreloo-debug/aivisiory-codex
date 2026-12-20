<?php
declare(strict_types=1);
namespace AIVisiory\DataLifecycle;
require_once __DIR__.'/AccountScope.php';
require_once __DIR__.'/Policy.php';

/** Read-only schema inventory. Classification never authorizes automatic deletion. */
final class RetentionInventory {
 public static function inspect(\PDO $db):array {
  if($db->inTransaction())throw new \LogicException('INVENTORY_REQUIRES_OWN_SNAPSHOT');$policy=Policy::load();$derived=[];foreach($policy['derived_children'] as $name)if(preg_match('/^[a-z_]+/',$name,$m))$derived[]=$m[0];
  $db->beginTransaction();
  try{
   Policy::readLock($db);$columns=$db->query("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME IN ('project_id','user_id','tenant_id') ORDER BY TABLE_NAME,COLUMN_NAME")->fetchAll(\PDO::FETCH_ASSOC);$scopes=[];foreach($columns as $c)$scopes[$c['TABLE_NAME']][]=$c['COLUMN_NAME'];
   $tables=$db->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE=\'BASE TABLE\' ORDER BY TABLE_NAME')->fetchAll(\PDO::FETCH_COLUMN);$rows=[];$unreviewed=[];
   foreach($tables as $table){$project=in_array($table,$policy['project_delete_order'],true)?'CONFIRMED_PROJECT_PURGE':(in_array($table,$policy['protected_project_tables'],true)?'PROTECTED':(in_array($table,$derived,true)?'DERIVED_CHILD':(in_array('project_id',$scopes[$table]??[],true)?'UNREVIEWED_PROJECT_TABLE':'NOT_PROJECT_SCOPED')));if($project==='UNREVIEWED_PROJECT_TABLE')$unreviewed[]=$table;
    $account=AccountScope::disposition($table);
    $rows[]=['table'=>$table,'scope_columns'=>$scopes[$table]??[],'project_policy'=>$project,'account_policy'=>$account,'automatic_duration_approved'=>null];
   }
   $unknown=AccountScope::unknown($db);
   $accountWrites=DeletionEdges::unknown($db,AccountScope::ERASE,false);
   $projectWrites=DeletionEdges::unknown($db,array_merge(['projects','user_notifications'],$policy['project_delete_order']),true);
   $db->commit();return ['unreviewed_project_writes'=>$projectWrites,'unreviewed_account_writes'=>$accountWrites,'unreviewed_account_fields'=>$unknown,'version'=>'retention-inventory-20261109','policy_version'=>$policy['version'],'read_only'=>true,'deletes_data'=>false,'authorizes_automatic_retention'=>false,'tables'=>$rows,'unreviewed_project_tables'=>$unreviewed,'note'=>'Schema classification only; no business/legal retention duration is inferred. Existing temporary-import expiry/preview is a separate operation; shared/financial/audit records require policy review.'];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
