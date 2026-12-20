<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/Store.php';
use AIVisiory\Security\Security;
final class MonitorWorker {
 public static function tick(\PDO $db):array {
  if($db->inTransaction())throw new \LogicException('TRANSACTION_CONFLICT');$candidate=$db->query('SELECT m.id,m.tenant_id,m.project_id,m.user_id
   FROM service_monitor_rules m JOIN projects p ON p.id=m.project_id AND p.tenant_id=m.tenant_id
   WHERE p.archived_at IS NULL AND m.is_active=1 AND m.next_due_at<=UTC_TIMESTAMP()
   ORDER BY m.next_due_at,m.id LIMIT 1')->fetch(\PDO::FETCH_ASSOC);if(!$candidate)return ['state'=>'IDLE'];$db->beginTransaction();
  try{try{Security::lockProjectAccess($db,(int)$candidate['tenant_id'],(int)$candidate['user_id'],(int)$candidate['project_id']);}catch(\RuntimeException $e){if($e->getMessage()!=='FORBIDDEN')throw $e;$db->prepare('UPDATE service_monitor_rules SET is_active=0 WHERE id=?')->execute([$candidate['id']]);$db->commit();return ['state'=>'ACCESS_REVOKED'];}
   // The project may have been archived between candidate selection and locking.
   $q=$db->prepare('SELECT 1 FROM projects WHERE id=? AND tenant_id=? AND archived_at IS NULL FOR UPDATE');
   $q->execute([$candidate['project_id'],$candidate['tenant_id']]);
   if(!$q->fetchColumn()){$db->commit();return ['state'=>'CLAIM_LOST'];}
   $q=$db->prepare('SELECT * FROM service_monitor_rules WHERE id=? AND is_active=1 AND next_due_at<=UTC_TIMESTAMP() FOR UPDATE');$q->execute([$candidate['id']]);$rule=$q->fetch(\PDO::FETCH_ASSOC);if(!$rule){$db->commit();return ['state'=>'CLAIM_LOST'];}
   $q=$db->prepare('SELECT id,report_json FROM service_runs WHERE tenant_id=? AND project_id=? AND user_id=? AND service_id=? ORDER BY id DESC LIMIT 1');$q->execute([$rule['tenant_id'],$rule['project_id'],$rule['user_id'],$rule['source_service']]);$record=$q->fetch(\PDO::FETCH_ASSOC);$new=$record&&(int)$record['id']!==(int)$rule['last_source_run_id'];$count=0;$unmeasured=[];
   if($new){$r=json_decode($record['report_json'],true,64,JSON_THROW_ON_ERROR);$readings=[];foreach($r['metrics'] as $key=>$v)if((is_int($v)||is_float($v))&&$v>=0)$readings[$key]=$v;$rules=json_decode($rule['rules_json'],true,16,JSON_THROW_ON_ERROR);$evaluated=Analyses::run('monitoring',['observed_at'=>$r['observed_at'],'readings'=>$readings?:['__no_measurement__'=>0],'rules'=>$rules]);$unmeasured=$evaluated['not_measured_rules'];
    foreach($evaluated['alerts'] as $alert){$evidence=$alert+['monitor_id'=>(int)$rule['id'],'source_run_id'=>(int)$record['id'],'source'=>$r['source'],'periods'=>array_map(static fn($m)=>$m['period'],$r['metric_provenance'])];$hash=hash('sha256',json_encode([$rule['id'],$record['id'],$alert['rule_id']],JSON_THROW_ON_ERROR),true);$q=$db->prepare('INSERT INTO service_alerts(tenant_id,project_id,run_id,event_sha256,evidence_json) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id');$q->execute([$rule['tenant_id'],$rule['project_id'],$record['id'],$hash,json_encode($evidence,JSON_THROW_ON_ERROR)]);$count+=(int)($q->rowCount()===1);}
   }
   $seconds=Input::integer((int)$rule['interval_seconds'],60,86400);$q=$db->prepare('UPDATE service_monitor_rules SET next_due_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL '.$seconds.' SECOND),last_source_run_id=? WHERE id=?');$q->execute([$record['id']??null,$rule['id']]);$db->commit();return ['state'=>$new?'EVALUATED':'NO_NEW_SOURCE','monitor_id'=>(int)$rule['id'],'new_alerts'=>$count,'not_measured_rules'=>$unmeasured,'delivery'=>'LOCAL_ONLY_NOT_DELIVERED'];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
